<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use Throwable;

/**
 * AiController — EduBot AI Learning Assistant & CBT Quiz Generator
 *
 * Mendukung endpoint MVC (/ai/*) maupun query-style (?page=ai&action=*):
 * - Siswa: Smart Vocational Study Assistant (?page=ai&action=ask)
 * - Guru/Admin: AI CBT Quiz Question Generator (?page=ai&action=generate-quiz)
 * - Simpan butir soal hasil AI ke tabel quiz_questions (?page=ai&action=save-questions)
 */
class AiController extends Controller
{
    /**
     * Halaman utama EduBot AI.
     */
    public function index(): void
    {
        $user     = App::auth()->user();
        $role     = (string) ($user['role'] ?? Auth::ROLE_SISWA);
        $canGen   = in_array($role, [Auth::ROLE_ADMIN, Auth::ROLE_GURU, Auth::ROLE_WALI_KELAS], true);
        $quizzes  = [];
        $subjects = [];

        if ($canGen) {
            $db = Database::getInstance();
            $quizzes = $db->fetchAll(
                'SELECT q.id, q.title, s.name AS subject_name, s.code AS subject_code
                 FROM quizzes q
                 INNER JOIN subjects s ON s.id = q.subject_id
                 ORDER BY q.id DESC'
            );
            $subjects = $db->fetchAll(
                'SELECT id, name, code FROM subjects ORDER BY name ASC'
            );
        }

        $this->view('ai/index', [
            'title'         => 'EduBot AI Assistant - MathTIK Edu LMS',
            'user'          => $user,
            'canGenerate'   => $canGen,
            'quizzes'       => $quizzes,
            'subjects'      => $subjects,
            'csrfToken'     => App::session()->csrfToken(),
            'aiProvider'    => (string) app_config('ai.provider', 'gemini'),
            'hasApiKey'     => $this->resolveAiConfig()['api_key'] !== '',
        ]);
    }

    /**
     * AJAX POST: ?page=ai&action=ask atau POST /ai/ask
     * Payload JSON: { prompt: string, topic: string }
     */
    public function ask(): void
    {
        $payload = $this->readJsonPayload();
        $prompt  = trim((string) ($payload['prompt'] ?? ''));
        $topic   = trim((string) ($payload['topic'] ?? 'Umum Vokasi'));

        if ($prompt === '') {
            $this->json(['status' => 'error', 'message' => 'Pertanyaan (prompt) tidak boleh kosong.'], 422);
            return;
        }

        if (mb_strlen($prompt) > 2000) {
            $this->json(['status' => 'error', 'message' => 'Panjang pertanyaan maksimal 2000 karakter.'], 422);
            return;
        }

        $systemInstruction = "Kamu adalah EduBot, mentor vokasi SMK/SMA yang ramah, sabar, dan interaktif pada platform MathTIK Edu LMS. "
            . "Fokus topik saat ini: {$topic}. "
            . "Jelaskan konsep coding (PHP, JavaScript, SQL), jaringan komputer (Mikrotik, Subnetting), matematika, atau materi kejuruan secara terstruktur dalam Bahasa Indonesia, "
            . "lengkapi dengan contoh kode atau langkah konfigurasi praktis dalam markdown code block (```php, ```sql, ```javascript, ```bash).";

        $aiConfig = $this->resolveAiConfig();
        $source   = 'fallback';
        $reply    = null;

        if ($aiConfig['api_key'] !== '' && function_exists('curl_init')) {
            $reply = $this->callExternalLlm($aiConfig, $systemInstruction, $prompt, false);
            if ($reply !== null && trim($reply) !== '') {
                $source = $aiConfig['provider'];
            }
        }

        if ($reply === null || trim($reply) === '') {
            $reply  = $this->generateSmartVocationalFallback($prompt, $topic);
            $source = 'edubot-smart-fallback';
        }

        $this->json([
            'status' => 'ok',
            'source' => $source,
            'topic'  => $topic,
            'reply'  => $reply,
        ]);
    }

    /**
     * AJAX POST: ?page=ai&action=generate-quiz atau POST /ai/generate-quiz
     * Khusus Guru, Wali Kelas, dan Admin.
     */
    public function generateQuiz(): void
    {
        if (!App::auth()->hasRole([Auth::ROLE_ADMIN, Auth::ROLE_GURU, Auth::ROLE_WALI_KELAS])) {
            $this->json(['status' => 'error', 'message' => 'Hanya Guru/Admin yang dapat menggunakan Quiz Generator.'], 403);
            return;
        }

        $payload     = $this->readJsonPayload();
        $subjectName = trim((string) ($payload['subject_name'] ?? 'Pemrograman Web'));
        $topic       = trim((string) ($payload['topic'] ?? ''));
        $count       = (int) ($payload['count'] ?? 5);
        $count       = max(1, min(10, $count));

        if ($topic === '') {
            $this->json(['status' => 'error', 'message' => 'Topik materi soal wajib diisi.'], 422);
            return;
        }

        $systemInstruction = 'Kamu adalah pembuat soal ujian CBT SMK/SMA profesional. Kembalikan HANYA JSON valid berupa array objek tanpa markdown fence.';
        $userPrompt = "Buat tepat {$count} butir soal pilihan ganda untuk mata pelajaran \"{$subjectName}\" topik \"{$topic}\" tingkat SMA/SMK. "
            . 'Setiap elemen array harus memiliki key persis: '
            . '"question_text", "option_a", "option_b", "option_c", "option_d", "correct_option" (hanya "A", "B", "C", atau "D"), "explanation", dan "points" (integer 10).';

        $aiConfig  = $this->resolveAiConfig();
        $questions = null;
        $source    = 'edubot-smart-fallback';

        if ($aiConfig['api_key'] !== '' && function_exists('curl_init')) {
            $raw = $this->callExternalLlm($aiConfig, $systemInstruction, $userPrompt, true);
            if ($raw !== null) {
                $parsed = $this->parseGeneratedQuestionsJson($raw);
                if ($parsed !== []) {
                    $questions = array_slice($parsed, 0, $count);
                    $source    = $aiConfig['provider'];
                }
            }
        }

        if ($questions === null || $questions === []) {
            $questions = $this->generateFallbackQuizQuestions($subjectName, $topic, $count);
        }

        $this->json([
            'status'       => 'ok',
            'source'       => $source,
            'subject_name' => $subjectName,
            'topic'        => $topic,
            'questions'    => $questions,
        ]);
    }

    /**
     * AJAX POST: ?page=ai&action=save-questions atau POST /ai/save-questions
     * Menyimpan butir soal terpilih dari AI ke tabel quiz_questions.
     */
    public function saveQuestions(): void
    {
        if (!App::auth()->hasRole([Auth::ROLE_ADMIN, Auth::ROLE_GURU, Auth::ROLE_WALI_KELAS])) {
            $this->json(['status' => 'error', 'message' => 'Akses ditolak.'], 403);
            return;
        }

        $payload      = $this->readJsonPayload();
        $quizId       = (int) ($payload['quiz_id'] ?? 0);
        $newQuizTitle = trim((string) ($payload['new_quiz_title'] ?? ''));
        $subjectId    = (int) ($payload['subject_id'] ?? 0);
        $questions    = is_array($payload['questions'] ?? null) ? $payload['questions'] : [];

        if ($questions === []) {
            $this->json(['status' => 'error', 'message' => 'Tidak ada soal yang dipilih untuk disimpan.'], 422);
            return;
        }

        $db = Database::getInstance();

        try {
            $result = $db->transaction(function (Database $tx) use ($quizId, $newQuizTitle, $subjectId, $questions): array {
                $targetQuizId = $quizId;

                if ($targetQuizId <= 0) {
                    if ($subjectId <= 0) {
                        $subjectId = (int) $tx->fetchColumn('SELECT id FROM subjects ORDER BY id ASC LIMIT 1');
                    }
                    if ($subjectId <= 0) {
                        throw new \RuntimeException('Belum ada mata pelajaran pada database.');
                    }

                    $title = $newQuizTitle !== '' ? $newQuizTitle : 'Kuis AI - ' . date('d M Y H:i');
                    $targetQuizId = (int) $tx->insert(
                        'INSERT INTO quizzes (subject_id, title, duration_minutes, passing_score, is_active)
                         VALUES (:subject_id, :title, 30, 75.00, 1)',
                        ['subject_id' => $subjectId, 'title' => $title]
                    );
                } else {
                    $exists = (int) $tx->fetchColumn('SELECT COUNT(*) FROM quizzes WHERE id = :id', ['id' => $targetQuizId]);
                    if ($exists === 0) {
                        throw new \RuntimeException('Kuis tujuan tidak ditemukan.');
                    }
                }

                $insertedCount = 0;
                foreach ($questions as $q) {
                    if (!is_array($q)) {
                        continue;
                    }
                    $qText = trim((string) ($q['question_text'] ?? ''));
                    $optA  = trim((string) ($q['option_a'] ?? ''));
                    $optB  = trim((string) ($q['option_b'] ?? ''));
                    $optC  = trim((string) ($q['option_c'] ?? ''));
                    $optD  = trim((string) ($q['option_d'] ?? ''));
                    $ans   = strtoupper(trim((string) ($q['correct_option'] ?? 'A')));
                    $pts   = (float) ($q['points'] ?? 10);

                    if ($qText === '' || $optA === '' || $optB === '' || $optC === '' || $optD === '') {
                        continue;
                    }
                    if (!in_array($ans, ['A', 'B', 'C', 'D'], true)) {
                        $ans = 'A';
                    }

                    $tx->insert(
                        'INSERT INTO quiz_questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, points)
                         VALUES (:quiz_id, :question_text, :option_a, :option_b, :option_c, :option_d, :correct_option, :points)',
                        [
                            'quiz_id'        => $targetQuizId,
                            'question_text'  => $qText,
                            'option_a'       => $optA,
                            'option_b'       => $optB,
                            'option_c'       => $optC,
                            'option_d'       => $optD,
                            'correct_option' => $ans,
                            'points'         => max(1, $pts),
                        ]
                    );
                    $insertedCount++;
                }

                if ($insertedCount === 0) {
                    throw new \RuntimeException('Format butir soal tidak valid.');
                }

                return [
                    'quiz_id'        => $targetQuizId,
                    'inserted_count' => $insertedCount,
                ];
            });

            $this->json([
                'status'         => 'ok',
                'quiz_id'        => $result['quiz_id'],
                'inserted_count' => $result['inserted_count'],
                'quiz_url'       => base_url('/quiz/' . $result['quiz_id']),
                'message'        => "{$result['inserted_count']} soal berhasil ditambahkan ke bank soal CBT!",
            ]);
        } catch (Throwable $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 400);
        }
    }

    // ------------------------------------------------------------------------
    // INTEGRASI API EKSTERNAL (GEMINI / OPENAI / DEEPSEEK VIA cURL)
    // ------------------------------------------------------------------------

    /**
     * @return array{provider: string, api_key: string, model: string}
     */
    private function resolveAiConfig(): array
    {
        $provider = strtolower((string) app_config('ai.provider', 'gemini'));
        $apiKey   = trim((string) app_config('ai.api_key', ''));
        $model    = trim((string) app_config('ai.model', 'gemini-2.5-flash'));

        // Cek override dari tabel system_settings bila tersedia
        try {
            $rows = Database::getInstance()->fetchAll(
                "SELECT setting_key, setting_value
                 FROM system_settings
                 WHERE setting_key IN ('ai_provider', 'ai_api_key', 'ai_model')"
            );
            foreach ($rows as $row) {
                if ($row['setting_key'] === 'ai_provider' && !empty($row['setting_value'])) {
                    $provider = strtolower((string) $row['setting_value']);
                } elseif ($row['setting_key'] === 'ai_api_key' && !empty($row['setting_value'])) {
                    $apiKey = trim((string) $row['setting_value']);
                } elseif ($row['setting_key'] === 'ai_model' && !empty($row['setting_value'])) {
                    $model = trim((string) $row['setting_value']);
                }
            }
        } catch (Throwable $e) {
            // Abaikan bila tabel belum tersedia
        }

        return [
            'provider' => $provider,
            'api_key'  => $apiKey,
            'model'    => $model,
        ];
    }

    /**
     * @param array{provider: string, api_key: string, model: string} $cfg
     */
    private function callExternalLlm(array $cfg, string $systemInstruction, string $userPrompt, bool $expectJson): ?string
    {
        $provider = $cfg['provider'];
        $apiKey   = $cfg['api_key'];
        $model    = $cfg['model'];

        if ($provider === 'gemini') {
            $url = sprintf(
                'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
                rawurlencode($model !== '' ? $model : 'gemini-2.5-flash'),
                rawurlencode($apiKey)
            );
            $body = [
                'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
                'contents'          => [['role' => 'user', 'parts' => [['text' => $userPrompt]]]],
                'generationConfig'  => $expectJson ? ['responseMimeType' => 'application/json'] : ['temperature' => 0.7],
            ];
            $resp = $this->httpPostJson($url, $body, []);
            return $resp['candidates'][0]['content']['parts'][0]['text'] ?? null;
        }

        // OpenAI & DeepSeek menggunakan format Chat Completions kompatibel
        $url = $provider === 'deepseek'
            ? 'https://api.deepseek.com/chat/completions'
            : 'https://api.openai.com/v1/chat/completions';

        $defaultModel = $provider === 'deepseek' ? 'deepseek-chat' : 'gpt-4o-mini';
        $body = [
            'model'       => $model !== '' ? $model : $defaultModel,
            'temperature' => $expectJson ? 0.3 : 0.7,
            'messages'    => [
                ['role' => 'system', 'content' => $systemInstruction],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];
        $headers = ['Authorization: Bearer ' . $apiKey];
        $resp    = $this->httpPostJson($url, $body, $headers);
        return $resp['choices'][0]['message']['content'] ?? null;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<int, string> $extraHeaders
     * @return array<string, mixed>|null
     */
    private function httpPostJson(string $url, array $body, array $extraHeaders): ?array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);

        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $code < 200 || $code >= 300) {
            return null;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    // ------------------------------------------------------------------------
    // SMART CONTEXT-DRIVEN FALLBACK (BERJALAN TANPA API KEY EKSTERNAL)
    // ------------------------------------------------------------------------

    private function generateSmartVocationalFallback(string $prompt, string $topic): string
    {
        $q = strtolower($prompt . ' ' . $topic);

        // Deteksi subnetting IPv4 otomatis jika ada notasi CIDR (mis. 192.168.10.0/26)
        if (preg_match('/(\d{1,3}(?:\.\d{1,3}){3})\s*\/\s*(\d{1,2})/', $prompt, $m)) {
            $cidr = (int) $m[2];
            if ($cidr >= 8 && $cidr <= 30 && filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $this->buildSubnettingCalculationResponse($m[1], $cidr);
            }
        }

        if (strpos($q, 'mikrotik') !== false || strpos($q, 'nat') !== false || strpos($q, 'firewall') !== false) {
            return "Halo! Berikut panduan praktis konfigurasi **Mikrotik RouterOS** sesuai pertanyaanmu:\n\n"
                . "1. **Atur IP Address** pada interface WAN & LAN.\n"
                . "2. **Aktifkan Masquerade (NAT)** agar klien LAN bisa mengakses internet:\n\n"
                . "```routeros\n"
                . "/ip address add address=192.168.10.1/24 interface=ether2-lan\n"
                . "/ip firewall nat add chain=srcnat out-interface=ether1-wan action=masquerade\n"
                . "/ip dns set servers=8.8.8.8,1.1.1.1 allow-remote-requests=yes\n"
                . "```\n\n"
                . "Tips ujian praktik TKJ: selalu verifikasi dengan `/ip route print` dan `ping 8.8.8.8` dari terminal Mikrotik. Ingin lanjut membahas DHCP Server atau Hotspot?";
        }

        if (strpos($q, 'subnet') !== false || strpos($q, 'cidr') !== false || strpos($q, 'jaringan') !== false) {
            return "Konsep **Subnetting IPv4** membagi jaringan besar menjadi beberapa subnet kecil agar efisien dan aman.\n\n"
                . "Rumus cepat yang wajib diingat:\n"
                . "- **Jumlah Host Valid**: `2^(32 - prefix) - 2`\n"
                . "- **Block Size**: `256 - oktet_subnet_mask`\n\n"
                . "Contoh perhitungan untuk `/26` (mask `255.255.255.192`):\n"
                . "```text\n"
                . "Prefix       : /26 (64 total IP, 62 host usable)\n"
                . "Subnet 1     : 192.168.1.0   - 192.168.1.63  (Host: .1 s/d .62)\n"
                . "Subnet 2     : 192.168.1.64  - 192.168.1.127 (Host: .65 s/d .126)\n"
                . "```\n\n"
                . "Coba kirimkan satu alamat IP beserta prefix (misal `192.168.20.15/27`), nanti EduBot hitungkan langkah demi langkah!";
        }

        if (strpos($q, 'sql') !== false || strpos($q, 'join') !== false || strpos($q, 'database') !== false || strpos($q, 'pdo') !== false) {
            return "Bagus sekali bertanya tentang **SQL & Database**! Di PHP modern, selalu gunakan **PDO Prepared Statements** untuk mencegah SQL Injection.\n\n"
                . "Contoh query `INNER JOIN` sekaligus binding parameter aman di PHP:\n"
                . "```php\n"
                . "\$stmt = \$pdo->prepare(\n"
                . "    'SELECT u.full_name, c.name AS class_name\n"
                . "     FROM users u\n"
                . "     INNER JOIN class_members cm ON cm.user_id = u.id\n"
                . "     INNER JOIN classes c ON c.id = cm.class_id\n"
                . "     WHERE u.role = :role'\n"
                . ");\n"
                . "\$stmt->execute(['role' => 'siswa']);\n"
                . "\$students = \$stmt->fetchAll(PDO::FETCH_ASSOC);\n"
                . "```\n\n"
                . "Dengan `:role`, input user diperlakukan sebagai data murni, bukan perintah SQL. Ada query tertentu yang sedang kamu debug?";
        }

        if (strpos($q, 'javascript') !== false || strpos($q, 'fetch') !== false || strpos($q, 'dom') !== false || strpos($q, 'js') !== false) {
            return "Berikut contoh pola **Vanilla JavaScript Modern** menggunakan `async/await` dan `fetch()` tanpa jQuery:\n\n"
                . "```javascript\n"
                . "async function loadMateri(url) {\n"
                . "    try {\n"
                . "        const response = await fetch(url, {\n"
                . "            headers: { 'Accept': 'application/json' }\n"
                . "        });\n"
                . "        if (!response.ok) throw new Error('HTTP ' + response.status);\n"
                . "        const data = await response.json();\n"
                . "        console.log('Berhasil:', data);\n"
                . "    } catch (err) {\n"
                . "        console.error('Terjadi kendala:', err.message);\n"
                . "    }\n"
                . "}\n"
                . "```\n\n"
                . "Pastikan selalu memeriksa `response.ok` karena `fetch` tidak otomatis melempar error pada status HTTP 404/500.";
        }

        if (strpos($q, 'php') !== false || strpos($q, 'api') !== false || strpos($q, 'mvc') !== false || strpos($q, 'oop') !== false) {
            return "Dalam arsitektur **PHP Native MVC**, pemisahan Controller, Model, dan View membuat kode ringan namun tetap terstruktur rapi.\n\n"
                . "Contoh endpoint JSON Controller yang bersih dan aman:\n"
                . "```php\n"
                . "<?php\n"
                . "header('Content-Type: application/json; charset=utf-8');\n"
                . "\$payload = json_decode(file_get_contents('php://input'), true) ?? [];\n"
                . "\$nama    = htmlspecialchars(\$payload['nama'] ?? 'Siswa', ENT_QUOTES, 'UTF-8');\n"
                . "\n"
                . "echo json_encode([\n"
                . "    'status'  => 'ok',\n"
                . "    'message' => \"Halo {\$nama}, endpoint REST API siap digunakan!\",\n"
                . "]);\n"
                . "```\n\n"
                . "Bagian mana yang ingin kita bedah lebih dalam: routing, validasi input, atau koneksi database?";
        }

        return "Hai! Saya **EduBot**, asisten belajar kejuruan Anda (Topik: **{$topic}**).\n\n"
            . "Saya memahami pertanyaan Anda mengenai: *\"" . $prompt . "\"*.\n\n"
            . "Agar penjelasannya lebih tepat sasaran, berikut contoh struktur langkah belajar yang bisa langsung dipraktikkan:\n"
            . "```php\n"
            . "// Contoh pola pemecahan masalah terstruktur\n"
            . "\$topik = '" . str_replace("'", "\\'", $topic) . "';\n"
            . "\$langkah = ['1. Pahami konsep inti', '2. Uji contoh minimal', '3. Evaluasi hasil & edge-case'];\n"
            . "foreach (\$langkah as \$step) {\n"
            . "    echo \$step . PHP_EOL;\n"
            . "}\n"
            . "```\n\n"
            . "Anda bisa menyebutkan bahasa/perangkat spesifik (misalnya **PHP**, **JavaScript**, **SQL**, **Mikrotik**, atau **IP/Subnetting seperti `192.168.1.0/26`**) agar saya berikan contoh teknis yang lebih detail!";
    }

    private function buildSubnettingCalculationResponse(string $ip, int $cidr): string
    {
        $ipLong      = ip2long($ip);
        $maskLong    = $cidr === 0 ? 0 : (~0 << (32 - $cidr)) & 0xFFFFFFFF;
        $netLong     = $ipLong & $maskLong;
        $bcastLong   = $netLong | (~$maskLong & 0xFFFFFFFF);
        $totalIp     = 2 ** (32 - $cidr);
        $usableHosts = $cidr >= 31 ? 0 : ($totalIp - 2);
        $firstHost   = $cidr >= 31 ? '-' : long2ip($netLong + 1);
        $lastHost    = $cidr >= 31 ? '-' : long2ip($bcastLong - 1);

        return "Berikut hasil perhitungan **Subnetting IPv4** untuk `{$ip}/{$cidr}`:\n\n"
            . "```text\n"
            . "IP Input          : {$ip}/{$cidr}\n"
            . "Subnet Mask       : " . long2ip($maskLong) . "\n"
            . "Network Address   : " . long2ip($netLong) . "\n"
            . "Broadcast Address : " . long2ip($bcastLong) . "\n"
            . "Range Host Valid  : {$firstHost} - {$lastHost}\n"
            . "Jumlah Host Valid : {$usableHosts} host (dari {$totalIp} total IP)\n"
            . "```\n\n"
            . "Tips cepat: Network Address selalu bernilai genap (kelipatan block size) dan tidak boleh dipasang ke perangkat klien.";
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseGeneratedQuestionsJson(string $raw): array
    {
        $cleaned = trim($raw);
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s*```$/', '', $cleaned) ?? $cleaned;

        $decoded = json_decode($cleaned, true);
        if (!is_array($decoded)) {
            return [];
        }

        if (isset($decoded['questions']) && is_array($decoded['questions'])) {
            $decoded = $decoded['questions'];
        }

        $out = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $ans = strtoupper(trim((string) ($item['correct_option'] ?? 'A')));
            if (!in_array($ans, ['A', 'B', 'C', 'D'], true)) {
                $ans = 'A';
            }

            $qText = trim((string) ($item['question_text'] ?? ''));
            if ($qText === '') {
                continue;
            }

            $out[] = [
                'question_text'  => $qText,
                'option_a'       => trim((string) ($item['option_a'] ?? 'Opsi A')),
                'option_b'       => trim((string) ($item['option_b'] ?? 'Opsi B')),
                'option_c'       => trim((string) ($item['option_c'] ?? 'Opsi C')),
                'option_d'       => trim((string) ($item['option_d'] ?? 'Opsi D')),
                'correct_option' => $ans,
                'explanation'    => trim((string) ($item['explanation'] ?? 'Sesuai konsep dasar materi.')),
                'points'         => max(1, (int) ($item['points'] ?? 10)),
            ];
        }

        return $out;
    }

    /**
     * Generator butir soal kontekstual offline agar fitur guru tetap berjalan mulus tanpa API key.
     *
     * @return array<int, array<string, mixed>>
     */
    private function generateFallbackQuizQuestions(string $subjectName, string $topic, int $count): array
    {
        $qLower = strtolower($subjectName . ' ' . $topic);

        if (strpos($qLower, 'rest') !== false || strpos($qLower, 'api') !== false) {
            $bank = [
                [
                    'question_text'  => "Pada arsitektur {$topic}, metode HTTP manakah yang paling tepat digunakan untuk mengambil data tanpa mengubah state server?",
                    'option_a'       => 'POST',
                    'option_b'       => 'GET',
                    'option_c'       => 'DELETE',
                    'option_d'       => 'PATCH',
                    'correct_option' => 'B',
                    'explanation'    => 'Metode GET bersifat safe dan idempotent untuk membaca resource.',
                    'points'         => 10,
                ],
                [
                    'question_text'  => "Kode status HTTP apakah yang menandakan resource baru berhasil dibuat melalui {$topic}?",
                    'option_a'       => '200 OK',
                    'option_b'       => '201 Created',
                    'option_c'       => '400 Bad Request',
                    'option_d'       => '404 Not Found',
                    'correct_option' => 'B',
                    'explanation'    => '201 Created digunakan setelah permintaan POST berhasil membuat entitas baru.',
                    'points'         => 10,
                ],
                [
                    'question_text'  => "Header HTTP apa yang digunakan klien untuk memberi tahu server bahwa body request {$topic} berformat JSON?",
                    'option_a'       => 'Content-Type: application/json',
                    'option_b'       => 'Cache-Control: no-store',
                    'option_c'       => 'Location: /api',
                    'option_d'       => 'Set-Cookie: json=1',
                    'correct_option' => 'A',
                    'explanation'    => 'Content-Type menjelaskan tipe media payload yang dikirim ke server.',
                    'points'         => 10,
                ],
                [
                    'question_text'  => 'Mengapa RESTful API bersifat stateless?',
                    'option_a'       => 'Server menyimpan seluruh riwayat DOM browser',
                    'option_b'       => 'Setiap request membawa informasi lengkap yang dibutuhkan tanpa bergantung state sesi sebelumnya',
                    'option_c'       => 'API hanya boleh diakses lewat protokol FTP',
                    'option_d'       => 'Database tidak memerlukan primary key',
                    'correct_option' => 'B',
                    'explanation'    => 'Stateless memudahkan skalabilitas karena setiap request berdiri sendiri.',
                    'points'         => 10,
                ],
                [
                    'question_text'  => 'Pada PHP, fungsi standar untuk mengubah array asosiatif menjadi string JSON respons API adalah...',
                    'option_a'       => 'json_decode()',
                    'option_b'       => 'serialize()',
                    'option_c'       => 'json_encode()',
                    'option_d'       => 'var_dump()',
                    'correct_option' => 'C',
                    'explanation'    => 'json_encode() mengonversi struktur data PHP ke representasi JSON.',
                    'points'         => 10,
                ],
            ];
        } elseif (strpos($qLower, 'jaringan') !== false || strpos($qLower, 'mikrotik') !== false || strpos($qLower, 'subnet') !== false) {
            $bank = [
                [
                    'question_text'  => "Dalam konteks {$topic}, berapa jumlah alamat IP host yang valid pada subnet prefix /26?",
                    'option_a'       => '30 host',
                    'option_b'       => '62 host',
                    'option_c'       => '64 host',
                    'option_d'       => '126 host',
                    'correct_option' => 'B',
                    'explanation'    => 'Prefix /26 memiliki 6 bit host: 2^6 - 2 = 62 host valid.',
                    'points'         => 10,
                ],
                [
                    'question_text'  => 'Action firewall NAT pada Mikrotik agar IP lokal dapat mengakses internet dengan IP publik dinamis adalah...',
                    'option_a'       => 'accept',
                    'option_b'       => 'drop',
                    'option_c'       => 'masquerade',
                    'option_d'       => 'passthrough',
                    'correct_option' => 'C',
                    'explanation'    => 'Action masquerade pada chain srcnat menerjemahkan IP privat ke IP interface WAN.',
                    'points'         => 10,
                ],
                [
                    'question_text'  => 'Alamat IP terakhir dalam sebuah subnet yang tidak boleh diberikan ke host karena berfungsi untuk pengiriman ke semua node adalah...',
                    'option_a'       => 'Network Address',
                    'option_b'       => 'Gateway Address',
                    'option_c'       => 'Broadcast Address',
                    'option_d'       => 'Loopback Address',
                    'correct_option' => 'C',
                    'explanation'    => 'Broadcast Address berada di ujung atas rentang subnet.',
                    'points'         => 10,
                ],
            ];
        } else {
            $bank = [];
        }

        $questions = [];
        for ($i = 0; $i < $count; $i++) {
            if (isset($bank[$i])) {
                $questions[] = $bank[$i];
                continue;
            }
            $num = $i + 1;
            $questions[] = [
                'question_text'  => "[{$subjectName}] Evaluasi konsep #{$num} mengenai {$topic}: Manakah praktik terbaik yang paling tepat diterapkan?",
                'option_a'       => "Mengabaikan validasi input saat menerapkan {$topic}",
                'option_b'       => "Menerapkan standar keamanan, struktur modular, dan pengujian pada {$topic}",
                'option_c'       => "Menggunakan konfigurasi acak tanpa dokumentasi {$topic}",
                'option_d'       => "Menonaktifkan pencatatan error pada implementasi {$topic}",
                'correct_option' => 'B',
                'explanation'    => "Penerapan standar keamanan, modularitas, dan pengujian adalah praktik terbaik pada {$topic}.",
                'points'         => 10,
            ];
        }

        return $questions;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonPayload(): array
    {
        $raw     = file_get_contents('php://input');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : $_POST;
    }
}
