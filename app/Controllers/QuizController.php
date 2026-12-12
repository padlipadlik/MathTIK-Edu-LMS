<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Gamification;
use Throwable;

/**
 * QuizController - Sistem Ujian Online (Computer-Based Test / CBT)
 *
 * Menangani inisiasi/resume attempt, validasi waktu berbasis server,
 * autosave jawaban sementara, auto-grading, reward XP, dan halaman hasil.
 */
class QuizController extends Controller
{
    /** Toleransi keterlambatan jaringan saat auto-submit di 00:00:00 (detik). */
    private const SUBMIT_GRACE_SECONDS = 15;

    /** XP reward standar ketika siswa lulus passing grade pertama kali. */
    private const PASS_XP_REWARD = 100;

    /**
     * Memulai atau melanjutkan sesi CBT untuk siswa.
     * GET /quiz/{id}
     */
    public function take(string $id): void
    {
        $quizId    = (int) $id;
        $user      = App::auth()->user();
        $studentId = (int) ($user['id'] ?? 0);
        $db        = Database::getInstance();

        $quiz = $db->fetch(
            'SELECT q.id, q.subject_id, q.title, q.duration_minutes, q.passing_score, q.is_active,
                    s.name AS subject_name, s.code AS subject_code
             FROM quizzes q
             INNER JOIN subjects s ON s.id = q.subject_id
             WHERE q.id = :id
             LIMIT 1',
            ['id' => $quizId]
        );

        if ($quiz === null || (int) $quiz['is_active'] !== 1) {
            http_response_code(404);
            $this->view('quiz/result', [
                'title'   => 'Kuis Tidak Tersedia',
                'error'   => 'Ujian CBT tidak ditemukan atau sedang tidak aktif.',
                'attempt' => null,
                'quiz'    => null,
            ]);
            return;
        }

        // Ambil butir soal TANPA kunci jawaban (correct_option tidak dikirim ke client)
        $questions = $db->fetchAll(
            'SELECT id, question_text, option_a, option_b, option_c, option_d, points
             FROM quiz_questions
             WHERE quiz_id = :quiz_id
             ORDER BY id ASC',
            ['quiz_id' => $quizId]
        );

        if ($questions === []) {
            App::session()->flash('error', 'Kuis ini belum memiliki butir soal.');
            $this->redirect('/');
        }

        // Cek apakah sudah ada attempt aktif yang belum selesai (tahan reload browser)
        $attempt = $db->fetch(
            'SELECT id, quiz_id, student_id, started_at, finished_at
             FROM quiz_attempts
             WHERE quiz_id = :quiz_id AND student_id = :student_id AND finished_at IS NULL
             ORDER BY id DESC
             LIMIT 1',
            ['quiz_id' => $quizId, 'student_id' => $studentId]
        );

        if ($attempt === null) {
            $attemptId = (int) $db->insert(
                'INSERT INTO quiz_attempts (quiz_id, student_id, score, total_correct, started_at)
                 VALUES (:quiz_id, :student_id, 0.00, 0, NOW())',
                ['quiz_id' => $quizId, 'student_id' => $studentId]
            );
            $attempt = $db->fetch(
                'SELECT id, quiz_id, student_id, started_at, finished_at
                 FROM quiz_attempts WHERE id = :id LIMIT 1',
                ['id' => $attemptId]
            );
        }

        $remainingSeconds = $this->calculateRemainingSeconds(
            (string) $attempt['started_at'],
            (int) $quiz['duration_minutes']
        );

        // Jika waktu sudah habis saat reload, langsung finalisasi dari draft yang tersimpan
        if ($remainingSeconds <= 0) {
            $draft = $this->getDraftFromSession((int) $attempt['id']);
            $finalized = $this->finalizeAttempt(
                (int) $attempt['id'],
                $studentId,
                $quiz,
                $draft['answers'] ?? []
            );
            $this->redirect('/quiz/result/' . (int) $finalized['attempt_id']);
        }

        $draft = $this->getDraftFromSession((int) $attempt['id']);

        $this->view('quiz/take', [
            'title'            => $quiz['title'] . ' - CBT MathTIK',
            'user'             => $user,
            'quiz'             => $quiz,
            'attempt'          => $attempt,
            'questions'        => $questions,
            'remainingSeconds' => $remainingSeconds,
            'serverTimestamp'  => time(),
            'savedDraft'       => $draft,
            'csrfToken'        => App::session()->csrfToken(),
        ], null);
    }

    /**
     * Menyimpan jawaban sementara ke session agar aman jika browser reload / mati lampu.
     * POST /quiz/{id}/autosave
     */
    public function autosave(string $id): void
    {
        $studentId = (int) (App::auth()->id() ?? 0);
        $payload   = $this->readRequestPayload();
        $attemptId = (int) ($payload['attempt_id'] ?? 0);

        if ($attemptId <= 0) {
            $this->json(['status' => 'error', 'message' => 'Attempt tidak valid.'], 422);
            return;
        }

        $db = Database::getInstance();
        $attempt = $db->fetch(
            'SELECT id, quiz_id, student_id, started_at, finished_at
             FROM quiz_attempts
             WHERE id = :id AND quiz_id = :quiz_id AND student_id = :student_id
             LIMIT 1',
            ['id' => $attemptId, 'quiz_id' => (int) $id, 'student_id' => $studentId]
        );

        if ($attempt === null || $attempt['finished_at'] !== null) {
            $this->json(['status' => 'closed', 'message' => 'Sesi ujian sudah berakhir.'], 409);
            return;
        }

        $answers  = is_array($payload['answers'] ?? null) ? $this->sanitizeAnswers($payload['answers']) : [];
        $doubtful = is_array($payload['doubtful'] ?? null) ? $this->sanitizeDoubtful($payload['doubtful']) : [];
        $current  = max(0, (int) ($payload['current_index'] ?? 0));

        $this->saveDraftToSession($attemptId, [
            'answers'       => $answers,
            'doubtful'      => $doubtful,
            'current_index' => $current,
            'updated_at'    => time(),
        ]);

        $quiz = $db->fetch('SELECT duration_minutes FROM quizzes WHERE id = :id LIMIT 1', ['id' => (int) $id]);
        $remaining = $quiz !== null
            ? $this->calculateRemainingSeconds((string) $attempt['started_at'], (int) $quiz['duration_minutes'])
            : 0;

        $this->json([
            'status'            => 'ok',
            'remaining_seconds' => $remaining,
        ]);
    }

    /**
     * Submit & Auto-Grading ujian CBT dengan validasi waktu server-side.
     * POST /quiz/{id}/submit
     */
    public function submit(string $id): void
    {
        $quizId    = (int) $id;
        $studentId = (int) (App::auth()->id() ?? 0);
        $payload   = $this->readRequestPayload();
        $attemptId = (int) ($payload['attempt_id'] ?? 0);
        $db        = Database::getInstance();

        $quiz = $db->fetch(
            'SELECT id, subject_id, title, duration_minutes, passing_score, is_active
             FROM quizzes WHERE id = :id LIMIT 1',
            ['id' => $quizId]
        );

        if ($quiz === null) {
            $this->respondSubmitError('Kuis tidak ditemukan.', 404);
            return;
        }

        // Ambil attempt milik siswa (fallback ke attempt terbuka terbaru jika attempt_id kosong)
        if ($attemptId > 0) {
            $attempt = $db->fetch(
                'SELECT id, quiz_id, student_id, started_at, finished_at
                 FROM quiz_attempts
                 WHERE id = :id AND quiz_id = :quiz_id AND student_id = :student_id
                 LIMIT 1',
                ['id' => $attemptId, 'quiz_id' => $quizId, 'student_id' => $studentId]
            );
        } else {
            $attempt = $db->fetch(
                'SELECT id, quiz_id, student_id, started_at, finished_at
                 FROM quiz_attempts
                 WHERE quiz_id = :quiz_id AND student_id = :student_id AND finished_at IS NULL
                 ORDER BY id DESC LIMIT 1',
                ['quiz_id' => $quizId, 'student_id' => $studentId]
            );
        }

        if ($attempt === null) {
            $this->respondSubmitError('Sesi ujian tidak valid.', 403);
            return;
        }

        // Jika sudah pernah disubmit sebelumnya, langsung arahkan ke hasil (cegah duplikasi XP)
        if ($attempt['finished_at'] !== null) {
            $resultUrl = base_url('/quiz/result/' . (int) $attempt['id']);
            if ($this->isAjax() || $this->isJsonBody()) {
                $this->json(['status' => 'ok', 'already_submitted' => true, 'redirect_url' => $resultUrl]);
                return;
            }
            $this->redirect('/quiz/result/' . (int) $attempt['id']);
        }

        // Validasi waktu server-side: jangan pernah percaya timer dari browser
        $elapsedSeconds  = time() - strtotime((string) $attempt['started_at']);
        $allowedSeconds  = ((int) $quiz['duration_minutes'] * 60) + self::SUBMIT_GRACE_SECONDS;
        $rawAnswers      = is_array($payload['answers'] ?? null) ? $payload['answers'] : [];
        $sessionDraft    = $this->getDraftFromSession((int) $attempt['id']);

        // Jika waktu melewati batas toleransi, gunakan jawaban tersimpan terakhir dari server jika ada
        if ($elapsedSeconds > $allowedSeconds && !empty($sessionDraft['answers'])) {
            $submittedAnswers = $sessionDraft['answers'];
        } else {
            $submittedAnswers = $this->sanitizeAnswers($rawAnswers);
            if ($submittedAnswers === [] && !empty($sessionDraft['answers'])) {
                $submittedAnswers = $sessionDraft['answers'];
            }
        }

        $result = $this->finalizeAttempt(
            (int) $attempt['id'],
            $studentId,
            $quiz,
            $submittedAnswers
        );

        $this->clearDraftFromSession((int) $attempt['id']);
        $resultUrl = base_url('/quiz/result/' . (int) $result['attempt_id']);

        if ($this->isAjax() || $this->isJsonBody()) {
            $this->json([
                'status'       => 'ok',
                'score'        => $result['score'],
                'passed'       => $result['passed'],
                'xp_awarded'   => $result['xp_awarded'],
                'redirect_url' => $resultUrl,
            ]);
            return;
        }

        $this->redirect('/quiz/result/' . (int) $result['attempt_id']);
    }

    /**
     * Menampilkan halaman hasil & pembahasan singkat setelah submit CBT.
     * GET /quiz/result/{attemptId}
     */
    public function result(string $attemptId): void
    {
        $id        = (int) $attemptId;
        $studentId = (int) (App::auth()->id() ?? 0);
        $user      = App::auth()->user();
        $db        = Database::getInstance();

        $attempt = $db->fetch(
            'SELECT qa.*, q.title AS quiz_title, q.duration_minutes, q.passing_score,
                    s.name AS subject_name, s.code AS subject_code
             FROM quiz_attempts qa
             INNER JOIN quizzes q ON q.id = qa.quiz_id
             INNER JOIN subjects s ON s.id = q.subject_id
             WHERE qa.id = :id AND qa.student_id = :student_id
             LIMIT 1',
            ['id' => $id, 'student_id' => $studentId]
        );

        if ($attempt === null) {
            http_response_code(404);
            $this->view('quiz/result', [
                'title'   => 'Hasil Tidak Ditemukan',
                'error'   => 'Data hasil ujian tidak ditemukan.',
                'attempt' => null,
                'user'    => $user,
            ]);
            return;
        }

        $totalQuestions = (int) $db->fetchColumn(
            'SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = :qid',
            ['qid' => (int) $attempt['quiz_id']]
        );

        $reviewData = App::session()->get('_cbt_result_' . $id, []);

        $this->view('quiz/result', [
            'title'          => 'Hasil Ujian - ' . $attempt['quiz_title'],
            'user'           => $user,
            'attempt'        => $attempt,
            'totalQuestions' => $totalQuestions,
            'passed'         => (float) $attempt['score'] >= (float) $attempt['passing_score'],
            'xpAwarded'      => (int) ($reviewData['xp_awarded'] ?? 0),
            'breakdown'      => $reviewData['breakdown'] ?? [],
            'error'          => null,
        ]);
    }

    /**
     * Menghitung nilai 0-100, menyimpan ke quiz_attempts, dan memberi XP secara transaksional.
     *
     * @param array<string, mixed> $quiz
     * @param array<int, string> $submittedAnswers Map [question_id => 'A'|'B'|'C'|'D']
     * @return array{attempt_id: int, score: float, total_correct: int, passed: bool, xp_awarded: int}
     * @throws Throwable
     */
    private function finalizeAttempt(int $attemptId, int $studentId, array $quiz, array $submittedAnswers): array
    {
        $db = Database::getInstance();

        $txResult = $db->transaction(function (Database $tx) use ($attemptId, $studentId, $quiz, $submittedAnswers): array {
            // Kunci baris attempt untuk mencegah race condition double-submit
            $locked = $tx->fetch(
                'SELECT id, finished_at, score, total_correct
                 FROM quiz_attempts
                 WHERE id = :id AND student_id = :student_id
                 FOR UPDATE',
                ['id' => $attemptId, 'student_id' => $studentId]
            );

            if ($locked !== null && $locked['finished_at'] !== null) {
                return [
                    'attempt_id'    => $attemptId,
                    'score'         => (float) $locked['score'],
                    'total_correct' => (int) $locked['total_correct'],
                    'passed'        => (float) $locked['score'] >= (float) $quiz['passing_score'],
                    'award_pass_xp' => false,
                    'xp_awarded'    => 0,
                    'breakdown'     => [],
                    'already_done'  => true,
                ];
            }

            $questions = $tx->fetchAll(
                'SELECT id, question_text, option_a, option_b, option_c, option_d, correct_option, points
                 FROM quiz_questions
                 WHERE quiz_id = :quiz_id
                 ORDER BY id ASC',
                ['quiz_id' => (int) $quiz['id']]
            );

            $totalMaxPoints = 0.0;
            $earnedPoints   = 0.0;
            $totalCorrect   = 0;
            $breakdown      = [];

            foreach ($questions as $q) {
                $qId           = (int) $q['id'];
                $points        = (float) $q['points'];
                $correctOption = strtoupper((string) $q['correct_option']);
                $chosenOption  = $submittedAnswers[$qId] ?? null;
                $isCorrect     = ($chosenOption !== null && $chosenOption === $correctOption);

                $totalMaxPoints += $points;
                if ($isCorrect) {
                    $earnedPoints += $points;
                    $totalCorrect++;
                }

                $breakdown[] = [
                    'question_id'    => $qId,
                    'question_text'  => $q['question_text'],
                    'chosen_option'  => $chosenOption,
                    'correct_option' => $correctOption,
                    'is_correct'     => $isCorrect,
                ];
            }

            // Normalisasi skor akhir selalu pada rentang 0 - 100
            $finalScore = $totalMaxPoints > 0
                ? round(($earnedPoints / $totalMaxPoints) * 100, 2)
                : 0.0;

            $tx->execute(
                'UPDATE quiz_attempts
                 SET score = :score, total_correct = :total_correct, finished_at = NOW()
                 WHERE id = :id',
                [
                    'score'         => $finalScore,
                    'total_correct' => $totalCorrect,
                    'id'            => $attemptId,
                ]
            );

            $passed       = $finalScore >= (float) $quiz['passing_score'];
            $awardPassXp  = false;

            if ($passed) {
                // Berikan reward XP hanya pada kelulusan pertama untuk kuis ini
                $priorPasses = (int) $tx->fetchColumn(
                    'SELECT COUNT(*)
                     FROM quiz_attempts
                     WHERE quiz_id = :quiz_id
                       AND student_id = :student_id
                       AND finished_at IS NOT NULL
                       AND score >= :passing_score
                       AND id <> :attempt_id',
                    [
                        'quiz_id'       => (int) $quiz['id'],
                        'student_id'    => $studentId,
                        'passing_score' => (float) $quiz['passing_score'],
                        'attempt_id'    => $attemptId,
                    ]
                );

                $awardPassXp = ($priorPasses === 0);
            }

            return [
                'attempt_id'    => $attemptId,
                'score'         => $finalScore,
                'total_correct' => $totalCorrect,
                'passed'        => $passed,
                'award_pass_xp' => $awardPassXp,
                'xp_awarded'    => 0,
                'breakdown'     => $breakdown,
                'already_done'  => false,
            ];
        });

        if (!empty($txResult['already_done'])) {
            return $txResult;
        }

        $totalXpAwarded = 0;
        $gamification   = new Gamification($db, App::session());

        if (!empty($txResult['award_pass_xp'])) {
            $xpRes = $gamification->addXP($studentId, self::PASS_XP_REWARD, 'Lulus CBT: ' . $quiz['title']);
            $totalXpAwarded += (int) $xpRes['added_xp'];
        }

        $newBadges = $gamification->checkBadges($studentId);
        foreach ($newBadges as $badge) {
            $totalXpAwarded += (int) $badge['xp_reward'];
        }

        $txResult['xp_awarded'] = $totalXpAwarded;

        App::session()->set('_cbt_result_' . $attemptId, [
            'xp_awarded' => $totalXpAwarded,
            'breakdown'  => $txResult['breakdown'],
        ]);

        return $txResult;
    }

    private function calculateRemainingSeconds(string $startedAt, int $durationMinutes): int
    {
        $startedTs = strtotime($startedAt);
        if ($startedTs === false) {
            return 0;
        }

        $expiresTs = $startedTs + ($durationMinutes * 60);
        return max(0, $expiresTs - time());
    }

    /**
     * @return array<string, mixed>
     */
    private function readRequestPayload(): array
    {
        if ($this->isJsonBody()) {
            $raw     = file_get_contents('php://input');
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            return is_array($decoded) ? $decoded : [];
        }

        return $_POST;
    }

    private function isJsonBody(): bool
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        return stripos($contentType, 'application/json') !== false;
    }

    /**
     * @param array<int|string, mixed> $raw
     * @return array<int, string>
     */
    private function sanitizeAnswers(array $raw): array
    {
        $clean = [];
        foreach ($raw as $qId => $option) {
            $id = (int) $qId;
            $opt = strtoupper(trim((string) $option));
            if ($id > 0 && in_array($opt, ['A', 'B', 'C', 'D'], true)) {
                $clean[$id] = $opt;
            }
        }
        return $clean;
    }

    /**
     * @param array<int|string, mixed> $raw
     * @return array<int, bool>
     */
    private function sanitizeDoubtful(array $raw): array
    {
        $clean = [];
        foreach ($raw as $qId => $flag) {
            $id = (int) $qId;
            if ($id > 0 && ($flag === true || $flag === 1 || $flag === '1' || $flag === 'true')) {
                $clean[$id] = true;
            }
        }
        return $clean;
    }

    /**
     * @return array<string, mixed>
     */
    private function getDraftFromSession(int $attemptId): array
    {
        $drafts = App::session()->get('_cbt_drafts', []);
        return is_array($drafts[$attemptId] ?? null) ? $drafts[$attemptId] : [];
    }

    /**
     * @param array<string, mixed> $draft
     */
    private function saveDraftToSession(int $attemptId, array $draft): void
    {
        $drafts = App::session()->get('_cbt_drafts', []);
        if (!is_array($drafts)) {
            $drafts = [];
        }
        $drafts[$attemptId] = $draft;
        App::session()->set('_cbt_drafts', $drafts);
    }

    private function clearDraftFromSession(int $attemptId): void
    {
        $drafts = App::session()->get('_cbt_drafts', []);
        if (is_array($drafts) && isset($drafts[$attemptId])) {
            unset($drafts[$attemptId]);
            App::session()->set('_cbt_drafts', $drafts);
        }
    }

    private function respondSubmitError(string $message, int $code): void
    {
        if ($this->isAjax() || $this->isJsonBody()) {
            $this->json(['status' => 'error', 'message' => $message], $code);
            return;
        }
        App::session()->flash('error', $message);
        $this->redirect('/');
    }
}
