<?php if (!empty($levelUpNotice)): ?>
    <div class="alert alert-success glass" role="status">
        <i class="fa-solid fa-party-horn"></i>
        <strong>Level Up!</strong> Selamat, Anda naik ke
        <strong>Level <?= e((string) ($levelUpNotice['new_level'] ?? 1)) ?></strong>
        (Total <?= e(number_format((int) ($levelUpNotice['total_xp'] ?? 0))) ?> XP).
    </div>
<?php endif; ?>

<?php if (!empty($badgesUnlocked) && is_array($badgesUnlocked)): ?>
    <div class="alert alert-success glass" role="status">
        <i class="fa-solid fa-award"></i>
        <strong>Lencana Baru Terbuka:</strong>
        <?php
        $badgeLabels = array_map(
            static fn(array $b): string => $b['name'] . ' (+' . (int) $b['xp_reward'] . ' XP)',
            $badgesUnlocked
        );
        echo e(implode(', ', $badgeLabels));
        ?>
    </div>
<?php endif; ?>

<!-- Header Profil dengan Progress Bar Level -->
<section class="gami-profile-card glass" aria-label="Profil Gamifikasi">
    <div class="gami-profile-top">
        <div class="header-profile">
            <div class="user-avatar" style="width: 54px; height: 54px; font-size: 1.15rem;">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= e($user['avatar']) ?>" alt="<?= e($user['full_name'] ?? 'Siswa') ?>">
                <?php else: ?>
                    <span><?= e(strtoupper(substr((string) ($user['full_name'] ?? 'S'), 0, 1))) ?></span>
                <?php endif; ?>
            </div>
            <div>
                <h1 style="font-size: 1.18rem; margin-bottom: 0.15rem;"><?= e($user['full_name'] ?? 'Pengguna') ?></h1>
                <span class="muted" style="font-size: 0.82rem;">
                    @<?= e($user['username'] ?? '') ?> · <?= e(ucfirst(str_replace('_', ' ', (string) ($user['role'] ?? 'siswa')))) ?>
                </span>
            </div>
        </div>

        <div class="header-actions">
            <span class="xp-pill" style="font-size: 0.85rem; padding: 0.42rem 0.85rem;">
                <i class="fa-solid fa-bolt"></i>
                <?= e(number_format((int) ($levelProgress['total_xp'] ?? 0))) ?> XP
            </span>
            <span class="gami-level-badge">
                <i class="fa-solid fa-shield-halved"></i>
                Level <?= e((string) ($levelProgress['level'] ?? 1)) ?>
            </span>
        </div>
    </div>

    <div class="progress-block">
        <div class="progress-header">
            <span>Progres Menuju Level <?= e((string) (($levelProgress['level'] ?? 1) + 1)) ?></span>
            <span>
                <?= e(number_format((int) ($levelProgress['total_xp'] ?? 0))) ?> /
                <?= e(number_format((int) ($levelProgress['next_level_xp'] ?? 100))) ?> XP
                untuk Level <?= e((string) (($levelProgress['level'] ?? 1) + 1)) ?>
            </span>
        </div>
        <div class="progress-track" style="height: 11px;">
            <div class="progress-fill is-complete" style="width: <?= e((string) ($levelProgress['progress_percent'] ?? 0)) ?>%;"></div>
        </div>
    </div>
</section>

<!-- Showcase Koleksi Lencana (Badges Unlocked & Locked Grayscale) -->
<section aria-label="Koleksi Lencana">
    <div class="section-header">
        <h2 class="section-title"><i class="fa-solid fa-award" style="color: var(--color-xp);"></i> Koleksi Lencana</h2>
        <span class="muted" style="font-size: 0.8rem;">
            <?php
            $earnedCount = count(array_filter($badges ?? [], static fn(array $b): bool => !empty($b['earned_at'])));
            echo e((string) $earnedCount . ' / ' . (string) count($badges ?? []) . ' terbuka');
            ?>
        </span>
    </div>

    <div class="badges-grid">
        <?php foreach (($badges ?? []) as $badge): ?>
            <?php $isUnlocked = !empty($badge['earned_at']); ?>
            <article class="badge-card glass <?= $isUnlocked ? '' : 'is-locked' ?>">
                <?php if (!$isUnlocked): ?>
                    <span class="badge-lock-tag" title="Belum Diraih"><i class="fa-solid fa-lock"></i></span>
                <?php endif; ?>

                <div class="badge-card__icon">
                    <i class="<?= e($badge['icon'] ?? 'fa-solid fa-award') ?>"></i>
                </div>
                <h3 class="badge-card__name"><?= e($badge['name'] ?? '') ?></h3>
                <p class="badge-card__desc"><?= e($badge['description'] ?? '') ?></p>

                <?php if ($isUnlocked): ?>
                    <span class="grade-badge">
                        <i class="fa-solid fa-check"></i> +<?= e((string) $badge['xp_reward']) ?> XP
                    </span>
                <?php else: ?>
                    <span class="xp-badge">+<?= e((string) $badge['xp_reward']) ?> XP</span>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<!-- Leaderboard Top 10 Sekolah & Per-Kelas -->
<div class="dashboard-grid" style="margin-top: 0.5rem;">
    <!-- Peringkat Top 10 Siswa Se-Sekolah -->
    <section aria-label="Leaderboard Sekolah">
        <div class="section-header">
            <h2 class="section-title"><i class="fa-solid fa-ranking-star" style="color: var(--accent-primary);"></i> Top 10 Siswa Se-Sekolah</h2>
        </div>

        <ol class="leaderboard-list">
            <?php if (empty($schoolTop10)): ?>
                <li class="leaderboard-item muted">Belum ada data peringkat siswa.</li>
            <?php else: ?>
                <?php foreach ($schoolTop10 as $idx => $row): ?>
                    <?php
                    $rank  = $idx + 1;
                    $isMe  = (int) $row['id'] === (int) ($user['id'] ?? 0);
                    $podiumClass = $rank <= 3 ? 'rank-' . $rank : '';
                    ?>
                    <li class="leaderboard-item <?= $isMe ? 'is-current-user' : '' ?>">
                        <span class="rank-badge <?= e($podiumClass) ?>"><?= e((string) $rank) ?></span>
                        <div class="leaderboard-info">
                            <div class="leaderboard-name">
                                <?= e($row['full_name']) ?>
                                <?= $isMe ? '<span class="muted">(Anda)</span>' : '' ?>
                            </div>
                            <div class="leaderboard-class">
                                <?= e($row['class_name'] ?? 'Umum') ?> · Level <?= e((string) $row['level']) ?>
                            </div>
                        </div>
                        <span class="xp-badge"><i class="fa-solid fa-bolt"></i> <?= e(number_format((int) $row['xp'])) ?> XP</span>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ol>

        <?php if (!empty($mySchoolRankRow)): ?>
            <div class="rank-divider">Posisi Peringkat Anda Saat Ini</div>
            <div class="leaderboard-item is-current-user">
                <span class="rank-badge">#<?= e((string) $mySchoolRankRow['rank']) ?></span>
                <div class="leaderboard-info">
                    <div class="leaderboard-name"><?= e($mySchoolRankRow['full_name']) ?> (Anda)</div>
                    <div class="leaderboard-class">
                        <?= e($mySchoolRankRow['class_name']) ?> · Level <?= e((string) $mySchoolRankRow['level']) ?>
                    </div>
                </div>
                <span class="xp-badge"><i class="fa-solid fa-bolt"></i> <?= e(number_format((int) $mySchoolRankRow['xp'])) ?> XP</span>
            </div>
        <?php endif; ?>
    </section>

    <!-- Peringkat Per-Kelas -->
    <section aria-label="Leaderboard Per-Kelas">
        <div class="section-header">
            <h2 class="section-title">Peringkat Kelas</h2>
            <?php if (!empty($classes)): ?>
                <form method="GET" action="<?= e(base_url('/leaderboard')) ?>">
                    <select name="class_id" class="class-filter-select" onchange="this.form.submit()" aria-label="Pilih Kelas">
                        <?php foreach ($classes as $cls): ?>
                            <option value="<?= e((string) $cls['id']) ?>" <?= (int) $cls['id'] === (int) ($selectedClassId ?? 0) ? 'selected' : '' ?>>
                                <?= e($cls['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>
        </div>

        <ol class="leaderboard-list">
            <?php if (empty($classTop10)): ?>
                <li class="leaderboard-item muted">Belum ada siswa pada kelas ini.</li>
            <?php else: ?>
                <?php foreach ($classTop10 as $idx => $row): ?>
                    <?php
                    $rank  = $idx + 1;
                    $isMe  = (int) $row['id'] === (int) ($user['id'] ?? 0);
                    $podiumClass = $rank <= 3 ? 'rank-' . $rank : '';
                    ?>
                    <li class="leaderboard-item <?= $isMe ? 'is-current-user' : '' ?>">
                        <span class="rank-badge <?= e($podiumClass) ?>"><?= e((string) $rank) ?></span>
                        <div class="leaderboard-info">
                            <div class="leaderboard-name">
                                <?= e($row['full_name']) ?>
                                <?= $isMe ? '<span class="muted">(Anda)</span>' : '' ?>
                            </div>
                            <div class="leaderboard-class">Level <?= e((string) $row['level']) ?></div>
                        </div>
                        <span class="xp-badge"><i class="fa-solid fa-bolt"></i> <?= e(number_format((int) $row['xp'])) ?> XP</span>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ol>

        <?php if (!empty($myClassRankRow)): ?>
            <div class="rank-divider">Posisi Anda di <?= e($selectedClass['name'] ?? 'Kelas Ini') ?></div>
            <div class="leaderboard-item is-current-user">
                <span class="rank-badge">#<?= e((string) $myClassRankRow['rank']) ?></span>
                <div class="leaderboard-info">
                    <div class="leaderboard-name"><?= e($myClassRankRow['full_name']) ?> (Anda)</div>
                    <div class="leaderboard-class">Level <?= e((string) $myClassRankRow['level']) ?></div>
                </div>
                <span class="xp-badge"><i class="fa-solid fa-bolt"></i> <?= e(number_format((int) $myClassRankRow['xp'])) ?> XP</span>
            </div>
        <?php endif; ?>
    </section>
</div>
