<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Gamification Engine (XP, Level Progression & Milestone Badges)
 *
 * Rumus Level: floor(sqrt(totalXp / 100)) + 1
 */
final class Gamification
{
    /** Definisi milestone badge bawaan sistem. */
    private const MILESTONE_BADGES = [
        'First Step' => [
            'description' => 'Menyelesaikan tugas pertama di MathTIK Edu LMS.',
            'icon'        => 'fa-solid fa-shoe-prints',
            'xp_reward'   => 50,
        ],
        'Quiz Master' => [
            'description' => 'Mendapatkan nilai 100 pada kuis CBT.',
            'icon'        => 'fa-solid fa-crown',
            'xp_reward'   => 150,
        ],
        'Forum Guru' => [
            'description' => 'Membuat lebih dari 5 postingan diskusi yang bermanfaat.',
            'icon'        => 'fa-solid fa-comments',
            'xp_reward'   => 100,
        ],
        'PKL Champion' => [
            'description' => 'Menyelesaikan 30 hari jurnal magang PKL yang disetujui.',
            'icon'        => 'fa-solid fa-trophy',
            'xp_reward'   => 300,
        ],
    ];

    private Database $db;
    private Session $session;

    public function __construct(?Database $db = null, ?Session $session = null)
    {
        $this->db      = $db ?? Database::getInstance();
        $this->session = $session ?? App::session();
    }

    /**
     * Menghitung level berdasarkan total XP: floor(sqrt(totalXp / 100)) + 1.
     */
    public static function calculateLevel(int $totalXp): int
    {
        $safeXp = max(0, $totalXp);
        return (int) floor(sqrt($safeXp / 100)) + 1;
    }

    /**
     * Menghitung batas minimum XP untuk mencapai level tertentu.
     * Invers dari rumus level: (level - 1)^2 * 100.
     */
    public static function minXpForLevel(int $level): int
    {
        $safeLevel = max(1, $level);
        return (int) (($safeLevel - 1) ** 2) * 100;
    }

    /**
     * Menghitung data progres level menuju level berikutnya.
     *
     * @return array{
     *     total_xp: int,
     *     level: int,
     *     current_level_xp: int,
     *     next_level_xp: int,
     *     xp_in_level: int,
     *     xp_span: int,
     *     progress_percent: int
     * }
     */
    public static function levelProgress(int $totalXp): array
    {
        $safeXp          = max(0, $totalXp);
        $level           = self::calculateLevel($safeXp);
        $currentLevelXp  = self::minXpForLevel($level);
        $nextLevelXp     = self::minXpForLevel($level + 1);
        $xpSpan          = max(1, $nextLevelXp - $currentLevelXp);
        $xpInLevel       = max(0, $safeXp - $currentLevelXp);
        $progressPercent = (int) min(100, round(($xpInLevel / $xpSpan) * 100));

        return [
            'total_xp'         => $safeXp,
            'level'            => $level,
            'current_level_xp' => $currentLevelXp,
            'next_level_xp'    => $nextLevelXp,
            'xp_in_level'      => $xpInLevel,
            'xp_span'          => $xpSpan,
            'progress_percent' => $progressPercent,
        ];
    }

    /**
     * Menambahkan XP ke profil siswa dan menghitung level otomatis.
     * Jika level naik, menyimpan flag notifikasi 'level_up' ke session.
     *
     * @return array{
     *     user_id: int,
     *     added_xp: int,
     *     total_xp: int,
     *     old_level: int,
     *     new_level: int,
     *     leveled_up: bool,
     *     reason: string
     * }
     * @throws Throwable
     */
    public function addXP(int $userId, int $amount, string $reason = ''): array
    {
        if ($amount <= 0) {
            $user = $this->db->fetch('SELECT xp, level FROM users WHERE id = :id LIMIT 1', ['id' => $userId]);
            $xp   = (int) ($user['xp'] ?? 0);
            $lvl  = (int) ($user['level'] ?? 1);
            return [
                'user_id'    => $userId,
                'added_xp'   => 0,
                'total_xp'   => $xp,
                'old_level'  => $lvl,
                'new_level'  => $lvl,
                'leveled_up' => false,
                'reason'     => $reason,
            ];
        }

        $applyXp = function (Database $tx) use ($userId, $amount, $reason): array {
            $user = $tx->fetch(
                'SELECT id, xp, level FROM users WHERE id = :id FOR UPDATE',
                ['id' => $userId]
            );

            if ($user === null) {
                throw new \RuntimeException("User ID {$userId} tidak ditemukan.");
            }

            $oldXp    = (int) $user['xp'];
            $oldLevel = max((int) $user['level'], self::calculateLevel($oldXp));
            $newXp    = $oldXp + $amount;
            $newLevel = self::calculateLevel($newXp);

            $tx->execute(
                'UPDATE users SET xp = :xp, level = :level WHERE id = :id',
                [
                    'xp'    => $newXp,
                    'level' => $newLevel,
                    'id'    => $userId,
                ]
            );

            return [
                'user_id'    => $userId,
                'added_xp'   => $amount,
                'total_xp'   => $newXp,
                'old_level'  => $oldLevel,
                'new_level'  => $newLevel,
                'leveled_up' => $newLevel > $oldLevel,
                'reason'     => $reason,
            ];
        };

        $result = $this->db->inTransaction()
            ? $applyXp($this->db)
            : $this->db->transaction($applyXp);

        // Kirim flag level-up ke session notifikasi
        if ($result['leveled_up']) {
            $this->session->flash('level_up', [
                'old_level' => $result['old_level'],
                'new_level' => $result['new_level'],
                'total_xp'  => $result['total_xp'],
                'reason'    => $reason,
            ]);
        }

        $this->session->flash('xp_earned', [
            'amount' => $amount,
            'reason' => $reason,
        ]);

        return $result;
    }

    /**
     * Memeriksa milestone siswa dan memberikan badge + XP bonus jika terpenuhi.
     *
     * @return array<int, array{name: string, xp_reward: int}> Daftar badge baru yang diraih
     * @throws Throwable
     */
    public function checkBadges(int $userId): array
    {
        // Ambil daftar ID badge yang sudah dimiliki user
        $ownedRows = $this->db->fetchAll(
            'SELECT b.name
             FROM user_badges ub
             INNER JOIN badges b ON b.id = ub.badge_id
             WHERE ub.user_id = :uid',
            ['uid' => $userId]
        );
        $ownedNames = array_flip(array_column($ownedRows, 'name'));

        $newlyAwarded = [];

        // 1. First Step: Menyelesaikan tugas pertama (+50 XP)
        if (!isset($ownedNames['First Step'])) {
            $submissionCount = (int) $this->db->fetchColumn(
                'SELECT COUNT(*) FROM submissions WHERE student_id = :uid',
                ['uid' => $userId]
            );
            if ($submissionCount >= 1) {
                $awarded = $this->grantBadgeByName($userId, 'First Step');
                if ($awarded !== null) {
                    $newlyAwarded[] = $awarded;
                }
            }
        }

        // 2. Quiz Master: Mendapatkan nilai 100 pada kuis CBT (+150 XP)
        if (!isset($ownedNames['Quiz Master'])) {
            $perfectQuizCount = (int) $this->db->fetchColumn(
                'SELECT COUNT(*)
                 FROM quiz_attempts
                 WHERE student_id = :uid AND finished_at IS NOT NULL AND score >= 100',
                ['uid' => $userId]
            );
            if ($perfectQuizCount >= 1) {
                $awarded = $this->grantBadgeByName($userId, 'Quiz Master');
                if ($awarded !== null) {
                    $newlyAwarded[] = $awarded;
                }
            }
        }

        // 3. Forum Guru: Membuat lebih dari 5 postingan diskusi (+100 XP)
        if (!isset($ownedNames['Forum Guru'])) {
            $threadCount = (int) $this->db->fetchColumn(
                'SELECT COUNT(*) FROM forums WHERE user_id = :uid',
                ['uid' => $userId]
            );
            $replyCount = (int) $this->db->fetchColumn(
                'SELECT COUNT(*) FROM forum_replies WHERE user_id = :uid',
                ['uid' => $userId]
            );
            if (($threadCount + $replyCount) > 5) {
                $awarded = $this->grantBadgeByName($userId, 'Forum Guru');
                if ($awarded !== null) {
                    $newlyAwarded[] = $awarded;
                }
            }
        }

        // 4. PKL Champion: Menyelesaikan 30 hari jurnal magang (+300 XP)
        if (!isset($ownedNames['PKL Champion'])) {
            $pklApprovedDays = (int) $this->db->fetchColumn(
                "SELECT COUNT(DISTINCT `date`)
                 FROM pkl_entries
                 WHERE student_id = :uid AND status = 'approved'",
                ['uid' => $userId]
            );
            if ($pklApprovedDays >= 30) {
                $awarded = $this->grantBadgeByName($userId, 'PKL Champion');
                if ($awarded !== null) {
                    $newlyAwarded[] = $awarded;
                }
            }
        }

        if ($newlyAwarded !== []) {
            $this->session->flash('badges_unlocked', $newlyAwarded);
        }

        return $newlyAwarded;
    }

    /**
     * Memastikan badge ada di tabel badges, mencatat ke user_badges, dan menambah XP reward.
     *
     * @return array{name: string, xp_reward: int}|null
     * @throws Throwable
     */
    private function grantBadgeByName(int $userId, string $badgeName): ?array
    {
        $badge = $this->db->fetch(
            'SELECT id, name, xp_reward FROM badges WHERE name = :name LIMIT 1',
            ['name' => $badgeName]
        );

        if ($badge === null && isset(self::MILESTONE_BADGES[$badgeName])) {
            $meta = self::MILESTONE_BADGES[$badgeName];
            $this->db->execute(
                'INSERT IGNORE INTO badges (name, description, icon, xp_reward)
                 VALUES (:name, :description, :icon, :xp_reward)',
                [
                    'name'        => $badgeName,
                    'description' => $meta['description'],
                    'icon'        => $meta['icon'],
                    'xp_reward'   => $meta['xp_reward'],
                ]
            );
            $badge = $this->db->fetch(
                'SELECT id, name, xp_reward FROM badges WHERE name = :name LIMIT 1',
                ['name' => $badgeName]
            );
        }

        if ($badge === null) {
            return null;
        }

        // INSERT IGNORE + rowCount() mencegah pemberian badge & XP ganda saat concurrent request
        $inserted = $this->db->execute(
            'INSERT IGNORE INTO user_badges (user_id, badge_id, earned_at)
             VALUES (:uid, :bid, NOW())',
            ['uid' => $userId, 'bid' => (int) $badge['id']]
        );

        if ($inserted === 0) {
            return null;
        }

        $xpReward = (int) $badge['xp_reward'];
        if ($xpReward > 0) {
            $this->addXP($userId, $xpReward, 'Meraih lencana: ' . $badge['name']);
        }

        return [
            'name'      => (string) $badge['name'],
            'xp_reward' => $xpReward,
        ];
    }
}
