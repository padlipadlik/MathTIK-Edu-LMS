<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Gamification;
use Throwable;

/**
 * ForumController — Forum Diskusi Komunitas Sekolah (Nested / Threaded Replies)
 */
class ForumController extends Controller
{
    private const POST_XP_REWARD = 10;

    /**
     * Daftar thread forum dengan filter kategori (Umum / Tanya Mapel),
     * badge jumlah balasan, dan format waktu 'time ago'.
     * GET /forum
     */
    public function index(): void
    {
        $user      = App::auth()->user();
        $db        = Database::getInstance();
        $category  = (string) ($_GET['category'] ?? 'all');
        $subjectId = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;

        $where  = [];
        $params = [];

        if ($category === 'umum') {
            $where[] = 'f.subject_id IS NULL';
        } elseif ($category === 'mapel') {
            $where[] = 'f.subject_id IS NOT NULL';
            if ($subjectId > 0) {
                $where[]             = 'f.subject_id = :subject_id';
                $params['subject_id'] = $subjectId;
            }
        } else {
            $category = 'all';
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $threads = $db->fetchAll(
            "SELECT f.id, f.subject_id, f.user_id, f.title, f.content, f.likes_count, f.created_at,
                    u.full_name AS author_name, u.username AS author_username, u.role AS author_role, u.avatar AS author_avatar,
                    s.name AS subject_name, s.code AS subject_code,
                    COUNT(fr.id) AS reply_count
             FROM forums f
             INNER JOIN users u ON u.id = f.user_id
             LEFT JOIN subjects s ON s.id = f.subject_id
             LEFT JOIN forum_replies fr ON fr.forum_id = f.id
             {$whereSql}
             GROUP BY f.id, f.subject_id, f.user_id, f.title, f.content, f.likes_count, f.created_at,
                      u.full_name, u.username, u.role, u.avatar, s.name, s.code
             ORDER BY f.created_at DESC, f.id DESC",
            $params
        );

        foreach ($threads as &$thread) {
            $thread['time_ago'] = self::timeAgo((string) $thread['created_at']);
        }
        unset($thread);

        $subjects = $db->fetchAll('SELECT id, name, code FROM subjects ORDER BY name ASC');

        $this->view('forum/index', [
            'title'             => 'Forum Diskusi - MathTIK Edu LMS',
            'user'              => $user,
            'threads'           => $threads,
            'subjects'          => $subjects,
            'activeCategory'    => $category,
            'selectedSubjectId' => $subjectId,
            'csrfToken'         => App::session()->csrfToken(),
            'success'           => App::session()->getFlash('success'),
            'error'             => App::session()->getFlash('error'),
            'xpNotice'          => App::session()->getFlash('xp_earned'),
        ]);
    }

    /**
     * Menampilkan 1 thread utama beserta pohon balasan bertingkat (recursive tree).
     * GET /forum/{id}
     */
    public function viewThread(string $id): void
    {
        $forumId = (int) $id;
        $user    = App::auth()->user();
        $userId  = (int) ($user['id'] ?? 0);
        $db      = Database::getInstance();

        $thread = $db->fetch(
            'SELECT f.*, u.full_name AS author_name, u.username AS author_username,
                    u.role AS author_role, u.avatar AS author_avatar,
                    s.name AS subject_name, s.code AS subject_code
             FROM forums f
             INNER JOIN users u ON u.id = f.user_id
             LEFT JOIN subjects s ON s.id = f.subject_id
             WHERE f.id = :id
             LIMIT 1',
            ['id' => $forumId]
        );

        if ($thread === null) {
            http_response_code(404);
            App::session()->flash('error', 'Topik diskusi tidak ditemukan.');
            $this->redirect('/forum');
        }

        $thread['time_ago'] = self::timeAgo((string) $thread['created_at']);

        $rawReplies = $db->fetchAll(
            'SELECT fr.id, fr.forum_id, fr.parent_id, fr.user_id, fr.content, fr.likes_count, fr.created_at,
                    u.full_name AS author_name, u.username AS author_username,
                    u.role AS author_role, u.avatar AS author_avatar
             FROM forum_replies fr
             INNER JOIN users u ON u.id = fr.user_id
             WHERE fr.forum_id = :forum_id
             ORDER BY fr.created_at ASC, fr.id ASC',
            ['forum_id' => $forumId]
        );

        $likedMap = $this->getUserLikesMap($db, $userId);
        $thread['is_liked'] = isset($likedMap['forum:' . $forumId]);

        foreach ($rawReplies as &$r) {
            $r['time_ago'] = self::timeAgo((string) $r['created_at']);
            $r['is_liked'] = isset($likedMap['reply:' . (int) $r['id']]);
        }
        unset($r);

        $replyTree = $this->buildReplyTree($rawReplies);

        $this->view('forum/view', [
            'title'      => $thread['title'] . ' - Forum MathTIK',
            'user'       => $user,
            'thread'     => $thread,
            'replyTree'  => $replyTree,
            'replyCount' => count($rawReplies),
            'csrfToken'  => App::session()->csrfToken(),
            'success'    => App::session()->getFlash('success'),
            'error'      => App::session()->getFlash('error'),
            'xpNotice'   => App::session()->getFlash('xp_earned'),
        ]);
    }

    /**
     * Membuat thread diskusi baru (+10 XP bagi siswa).
     * POST /forum/store
     */
    public function store(): void
    {
        $user      = App::auth()->user();
        $userId    = (int) ($user['id'] ?? 0);
        $title     = trim(strip_tags((string) ($_POST['title'] ?? '')));
        $rawBody   = (string) ($_POST['content'] ?? '');
        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $content   = $this->sanitizeMarkdownText($rawBody);

        if ($title === '' || $content === '') {
            App::session()->flash('error', 'Judul dan isi diskusi wajib diisi.');
            $this->redirect('/forum');
        }

        if (mb_strlen($title) > 180) {
            $title = mb_substr($title, 0, 180);
        }

        $db = Database::getInstance();
        $validSubjectId = null;
        if ($subjectId > 0) {
            $exists = (int) $db->fetchColumn('SELECT COUNT(*) FROM subjects WHERE id = :id', ['id' => $subjectId]);
            if ($exists > 0) {
                $validSubjectId = $subjectId;
            }
        }

        $newId = (int) $db->insert(
            'INSERT INTO forums (subject_id, user_id, title, content, likes_count, created_at)
             VALUES (:subject_id, :user_id, :title, :content, 0, NOW())',
            [
                'subject_id' => $validSubjectId,
                'user_id'    => $userId,
                'title'      => $title,
                'content'    => $content,
            ]
        );

        $this->awardForumXpIfStudent($db, $user, 'Membuat topik forum: ' . $title);
        App::session()->flash('success', 'Topik diskusi berhasil dipublikasikan.');
        $this->redirect('/forum/' . $newId);
    }

    /**
     * Menambahkan balasan (top-level atau nested reply via parent_id) +10 XP bagi siswa.
     * POST /forum/{id}/reply
     */
    public function reply(string $id): void
    {
        $forumId  = (int) $id;
        $user     = App::auth()->user();
        $userId   = (int) ($user['id'] ?? 0);
        $payload  = $this->isJsonBody() ? $this->readJsonBody() : $_POST;
        $parentId = (int) ($payload['parent_id'] ?? 0);
        $content  = $this->sanitizeMarkdownText((string) ($payload['content'] ?? ''));

        if ($content === '') {
            if ($this->isAjax() || $this->isJsonBody()) {
                $this->json(['status' => 'error', 'message' => 'Isi balasan tidak boleh kosong.'], 422);
                return;
            }
            App::session()->flash('error', 'Isi balasan tidak boleh kosong.');
            $this->redirect('/forum/' . $forumId);
        }

        $db = Database::getInstance();
        $forumExists = (int) $db->fetchColumn('SELECT COUNT(*) FROM forums WHERE id = :id', ['id' => $forumId]) > 0;
        if (!$forumExists) {
            if ($this->isAjax() || $this->isJsonBody()) {
                $this->json(['status' => 'error', 'message' => 'Thread forum tidak ditemukan.'], 404);
                return;
            }
            $this->redirect('/forum');
        }

        // Validasi parent_id harus berada di forum yang sama
        $validParentId = null;
        if ($parentId > 0) {
            $parentOk = (int) $db->fetchColumn(
                'SELECT COUNT(*) FROM forum_replies WHERE id = :pid AND forum_id = :fid',
                ['pid' => $parentId, 'fid' => $forumId]
            ) > 0;
            if ($parentOk) {
                $validParentId = $parentId;
            }
        }

        $replyId = (int) $db->insert(
            'INSERT INTO forum_replies (forum_id, parent_id, user_id, content, likes_count, created_at)
             VALUES (:forum_id, :parent_id, :user_id, :content, 0, NOW())',
            [
                'forum_id'  => $forumId,
                'parent_id' => $validParentId,
                'user_id'   => $userId,
                'content'   => $content,
            ]
        );

        $this->awardForumXpIfStudent($db, $user, 'Membalas diskusi forum');

        if ($this->isAjax() || $this->isJsonBody()) {
            $this->json([
                'status'   => 'ok',
                'reply_id' => $replyId,
                'redirect' => base_url('/forum/' . $forumId . '#reply-' . $replyId),
                'reply'    => [
                    'id'           => $replyId,
                    'parent_id'    => $validParentId,
                    'author_name'  => (string) ($user['full_name'] ?? 'Pengguna'),
                    'author_role'  => (string) ($user['role'] ?? 'siswa'),
                    'content_html' => self::renderSafeMarkdown($content),
                    'time_ago'     => 'Baru saja',
                    'likes_count'  => 0,
                ],
            ]);
            return;
        }

        App::session()->flash('success', 'Balasan berhasil dikirim.');
        $this->redirect('/forum/' . $forumId . '#reply-' . $replyId);
    }

    /**
     * Endpoint AJAX Like Post (cegah multiple-like dari user yang sama).
     * POST /forum/like
     */
    public function like(): void
    {
        $userId     = (int) (App::auth()->id() ?? 0);
        $payload    = $this->isJsonBody() ? $this->readJsonBody() : $_POST;
        $targetType = (string) ($payload['target_type'] ?? '');
        $targetId   = (int) ($payload['target_id'] ?? 0);

        if (!in_array($targetType, ['forum', 'reply'], true) || $targetId <= 0) {
            $this->json(['status' => 'error', 'message' => 'Target like tidak valid.'], 422);
            return;
        }

        $db    = Database::getInstance();
        $table = $targetType === 'forum' ? 'forums' : 'forum_replies';

        try {
            $this->ensureLikesTable($db);

            $result = $db->transaction(function (Database $tx) use ($userId, $targetType, $targetId, $table): array {
                $row = $tx->fetch("SELECT id, likes_count FROM {$table} WHERE id = :id FOR UPDATE", ['id' => $targetId]);
                if ($row === null) {
                    throw new \RuntimeException('Postingan tidak ditemukan.');
                }

                $inserted = $tx->execute(
                    'INSERT IGNORE INTO forum_likes (user_id, target_type, target_id, created_at)
                     VALUES (:uid, :ttype, :tid, NOW())',
                    [
                        'uid'   => $userId,
                        'ttype' => $targetType,
                        'tid'   => $targetId,
                    ]
                );

                if ($inserted === 0) {
                    return [
                        'already_liked' => true,
                        'likes_count'   => (int) $row['likes_count'],
                    ];
                }

                $newCount = (int) $row['likes_count'] + 1;
                $tx->execute(
                    "UPDATE {$table} SET likes_count = :cnt WHERE id = :id",
                    ['cnt' => $newCount, 'id' => $targetId]
                );

                return [
                    'already_liked' => false,
                    'likes_count'   => $newCount,
                ];
            });

            $this->json([
                'status'        => $result['already_liked'] ? 'already_liked' : 'ok',
                'liked'         => true,
                'already_liked' => $result['already_liked'],
                'likes_count'   => $result['likes_count'],
                'message'       => $result['already_liked'] ? 'Anda sudah menyukai postingan ini.' : 'Berhasil menyukai postingan.',
            ]);
        } catch (Throwable $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Menyusun array datar forum_replies menjadi pohon rekursif berdasarkan parent_id.
     *
     * @param array<int, array<string, mixed>> $replies
     * @return array<int, array<string, mixed>>
     */
    private function buildReplyTree(array $replies): array
    {
        $byParent = [];
        $idSet    = [];

        foreach ($replies as $reply) {
            $idSet[(int) $reply['id']] = true;
        }

        foreach ($replies as $reply) {
            $pId = $reply['parent_id'] !== null ? (int) $reply['parent_id'] : 0;
            // Jika parent tidak ada (orphan), anggap sebagai root (0)
            if ($pId > 0 && !isset($idSet[$pId])) {
                $pId = 0;
            }
            $byParent[$pId][] = $reply;
        }

        $buildBranch = function (int $parentId) use (&$buildBranch, &$byParent): array {
            $branch = [];
            foreach ($byParent[$parentId] ?? [] as $node) {
                $node['children'] = $buildBranch((int) $node['id']);
                $branch[]         = $node;
            }
            return $branch;
        };

        return $buildBranch(0);
    }

    /**
     * Sanitasi teks markdown sederhana (mencegah injeksi HTML/XSS).
     */
    private function sanitizeMarkdownText(string $raw): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($raw));
        // Hilangkan tag HTML mentah sambil tetap mengizinkan simbol code seperti <= atau >=
        $cleaned = strip_tags($normalized);
        return mb_substr(trim($cleaned), 0, 5000);
    }

    /**
     * Merender teks markdown sederhana secara aman ke HTML.
     */
    public static function renderSafeMarkdown(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Blok kode ```...```
        $escaped = preg_replace(
            '/```([a-zA-Z0-9_-]*)\n([\s\S]*?)```/',
            '<pre class="forum-code-block"><code>$2</code></pre>',
            $escaped
        ) ?? $escaped;

        // Inline code `...`
        $escaped = preg_replace('/`([^`\n]+)`/', '<code class="forum-inline-code">$1</code>', $escaped) ?? $escaped;
        // Bold **...**
        $escaped = preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        // Italic *...*
        $escaped = preg_replace('/\*([^*\n]+)\*/', '<em>$1</em>', $escaped) ?? $escaped;

        return nl2br($escaped, false);
    }

    /**
     * Format waktu relatif dalam Bahasa Indonesia (mis. "2 jam yang lalu").
     */
    public static function timeAgo(string $datetime): string
    {
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }

        $diff = max(0, time() - $ts);
        if ($diff < 60) {
            return 'Baru saja';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . ' menit yang lalu';
        }
        if ($diff < 86400) {
            return floor($diff / 3600) . ' jam yang lalu';
        }
        if ($diff < 604800) {
            return floor($diff / 86400) . ' hari yang lalu';
        }
        if ($diff < 2592000) {
            return floor($diff / 604800) . ' minggu yang lalu';
        }

        return date('d M Y', $ts);
    }

    /**
     * @param array<string, mixed>|null $user
     */
    private function awardForumXpIfStudent(Database $db, ?array $user, string $reason): void
    {
        if ($user === null || ($user['role'] ?? '') !== Auth::ROLE_SISWA) {
            return;
        }

        try {
            $gamification = new Gamification($db, App::session());
            $gamification->addXP((int) $user['id'], self::POST_XP_REWARD, $reason);
            $gamification->checkBadges((int) $user['id']);
        } catch (Throwable $e) {
            // Jangan gagalkan posting forum jika notifikasi XP bermasalah
        }
    }

    /**
     * @return array<string, bool>
     */
    private function getUserLikesMap(Database $db, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $rows = $db->fetchAll(
                'SELECT target_type, target_id FROM forum_likes WHERE user_id = :uid',
                ['uid' => $userId]
            );
            $map = [];
            foreach ($rows as $row) {
                $map[$row['target_type'] . ':' . (int) $row['target_id']] = true;
            }
            return $map;
        } catch (Throwable $e) {
            return [];
        }
    }

    private function ensureLikesTable(Database $db): void
    {
        $db->execute(
            "CREATE TABLE IF NOT EXISTS `forum_likes` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` BIGINT UNSIGNED NOT NULL,
                `target_type` ENUM('forum', 'reply') NOT NULL,
                `target_id` BIGINT UNSIGNED NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_forum_likes_user_target` (`user_id`, `target_type`, `target_id`),
                KEY `idx_fl_target` (`target_type`, `target_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    private function isJsonBody(): bool
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        return stripos($contentType, 'application/json') !== false;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonBody(): array
    {
        $raw     = file_get_contents('php://input');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }
}
