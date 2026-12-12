<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Gamification;

/**
 * LeaderboardController - Peringkat XP & Showcase Gamifikasi
 */
class LeaderboardController extends Controller
{
    public function index(): void
    {
        $user   = App::auth()->user();
        $userId = (int) ($user['id'] ?? 0);
        $db     = Database::getInstance();

        // 1. Top 10 Siswa Se-Sekolah (termasuk nama kelas bila terdaftar)
        $schoolTop10 = $db->fetchAll(
            "SELECT u.id, u.username, u.full_name, u.avatar, u.xp, u.level,
                    COALESCE(MAX(c.name), 'Umum') AS class_name
             FROM users u
             LEFT JOIN class_members cm ON cm.user_id = u.id AND cm.role IN ('siswa', 'ketua_kelas')
             LEFT JOIN classes c ON c.id = cm.class_id
             WHERE u.role = 'siswa'
             GROUP BY u.id, u.username, u.full_name, u.avatar, u.xp, u.level
             ORDER BY u.xp DESC, u.level DESC, u.id ASC
             LIMIT 10"
        );

        // Cek apakah siswa yang login berada di luar Top 10 sekolah
        $mySchoolRankRow = null;
        if (($user['role'] ?? '') === 'siswa') {
            $inTop10 = in_array($userId, array_map('intval', array_column($schoolTop10, 'id')), true);
            if (!$inTop10) {
                $mySchoolRank = (int) $db->fetchColumn(
                    "SELECT COUNT(*) + 1
                     FROM users
                     WHERE role = 'siswa'
                       AND (xp > :xp OR (xp = :xp2 AND id < :id))",
                    [
                        'xp'  => (int) $user['xp'],
                        'xp2' => (int) $user['xp'],
                        'id'  => $userId,
                    ]
                );
                $myClassName = $db->fetchColumn(
                    "SELECT c.name
                     FROM class_members cm
                     INNER JOIN classes c ON c.id = cm.class_id
                     WHERE cm.user_id = :uid
                     LIMIT 1",
                    ['uid' => $userId]
                );
                $mySchoolRankRow = [
                    'rank'       => $mySchoolRank,
                    'id'         => $userId,
                    'full_name'  => $user['full_name'],
                    'avatar'     => $user['avatar'] ?? null,
                    'xp'         => (int) $user['xp'],
                    'level'      => (int) $user['level'],
                    'class_name' => $myClassName ?: 'Umum',
                ];
            }
        }

        // 2. Daftar Kelas & Peringkat Per-Kelas
        $classes = $db->fetchAll(
            'SELECT id, name, grade_level, major, academic_year
             FROM classes
             ORDER BY grade_level DESC, name ASC'
        );

        $requestedClassId = isset($_GET['class_id']) ? (int) $_GET['class_id'] : 0;
        $selectedClassId  = 0;

        if ($requestedClassId > 0) {
            foreach ($classes as $cls) {
                if ((int) $cls['id'] === $requestedClassId) {
                    $selectedClassId = $requestedClassId;
                    break;
                }
            }
        }

        if ($selectedClassId === 0 && $userId > 0) {
            $userClassId = (int) $db->fetchColumn(
                'SELECT class_id FROM class_members WHERE user_id = :uid LIMIT 1',
                ['uid' => $userId]
            );
            if ($userClassId > 0) {
                $selectedClassId = $userClassId;
            }
        }

        if ($selectedClassId === 0 && $classes !== []) {
            $selectedClassId = (int) $classes[0]['id'];
        }

        $classTop10      = [];
        $myClassRankRow  = null;
        $selectedClass   = null;

        if ($selectedClassId > 0) {
            foreach ($classes as $cls) {
                if ((int) $cls['id'] === $selectedClassId) {
                    $selectedClass = $cls;
                    break;
                }
            }

            $classTop10 = $db->fetchAll(
                "SELECT u.id, u.username, u.full_name, u.avatar, u.xp, u.level, cm.role AS member_role
                 FROM class_members cm
                 INNER JOIN users u ON u.id = cm.user_id
                 WHERE cm.class_id = :cid AND u.role = 'siswa'
                 ORDER BY u.xp DESC, u.level DESC, u.id ASC
                 LIMIT 10",
                ['cid' => $selectedClassId]
            );

            if (($user['role'] ?? '') === 'siswa') {
                $inClassTop10 = in_array($userId, array_map('intval', array_column($classTop10, 'id')), true);
                $isMember     = (int) $db->fetchColumn(
                    'SELECT COUNT(*) FROM class_members WHERE class_id = :cid AND user_id = :uid',
                    ['cid' => $selectedClassId, 'uid' => $userId]
                ) > 0;

                if ($isMember && !$inClassTop10) {
                    $myClassRank = (int) $db->fetchColumn(
                        "SELECT COUNT(*) + 1
                         FROM class_members cm
                         INNER JOIN users u ON u.id = cm.user_id
                         WHERE cm.class_id = :cid
                           AND u.role = 'siswa'
                           AND (u.xp > :xp OR (u.xp = :xp2 AND u.id < :id))",
                        [
                            'cid' => $selectedClassId,
                            'xp'  => (int) $user['xp'],
                            'xp2' => (int) $user['xp'],
                            'id'  => $userId,
                        ]
                    );
                    $myClassRankRow = [
                        'rank'      => $myClassRank,
                        'id'        => $userId,
                        'full_name' => $user['full_name'],
                        'avatar'    => $user['avatar'] ?? null,
                        'xp'        => (int) $user['xp'],
                        'level'     => (int) $user['level'],
                    ];
                }
            }
        }

        // 3. Progres Level & Koleksi Lencana (Unlocked + Locked)
        $levelProgress = Gamification::levelProgress((int) ($user['xp'] ?? 0));

        $badges = $db->fetchAll(
            'SELECT b.id, b.name, b.description, b.icon, b.xp_reward, ub.earned_at
             FROM badges b
             LEFT JOIN user_badges ub ON ub.badge_id = b.id AND ub.user_id = :uid
             ORDER BY (ub.earned_at IS NOT NULL) DESC, b.xp_reward ASC, b.id ASC',
            ['uid' => $userId]
        );

        $this->view('gamification/index', [
            'title'           => 'Gamifikasi & Leaderboard - MathTIK Edu LMS',
            'user'            => $user,
            'levelProgress'   => $levelProgress,
            'badges'          => $badges,
            'schoolTop10'     => $schoolTop10,
            'mySchoolRankRow' => $mySchoolRankRow,
            'classes'         => $classes,
            'selectedClass'   => $selectedClass,
            'selectedClassId' => $selectedClassId,
            'classTop10'      => $classTop10,
            'myClassRankRow'  => $myClassRankRow,
            'levelUpNotice'   => App::session()->getFlash('level_up'),
            'badgesUnlocked'  => App::session()->getFlash('badges_unlocked'),
        ]);
    }
}
