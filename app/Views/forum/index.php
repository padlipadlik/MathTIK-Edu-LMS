<link rel="stylesheet" href="<?= e(base_url('assets/css/forum.css')) ?>">

<?php if (!empty($success)): ?>
    <div class="alert alert-success glass"><?= e($success) ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-error glass"><?= e($error) ?></div>
<?php endif; ?>
<?php if (!empty($xpNotice)): ?>
    <div class="alert alert-success glass">
        <i class="fa-solid fa-bolt"></i>
        <strong>+<?= e((string) ($xpNotice['amount'] ?? 10)) ?> XP</strong> — <?= e($xpNotice['reason'] ?? 'Aktif di forum!') ?>
    </div>
<?php endif; ?>

<div class="forum-toolbar">
    <div>
        <h1 style="font-size: 1.25rem; margin-bottom: 0.15rem;">Forum Diskusi Komunitas</h1>
        <p class="muted" style="font-size: 0.85rem; margin: 0;">Tanya jawab materi pelajaran, proyek kejuruan, dan info sekolah.</p>
    </div>

    <button type="button" class="btn-primary" onclick="document.getElementById('newThreadBox').classList.toggle('is-hidden')" aria-controls="newThreadBox">
        <i class="fa-solid fa-plus"></i> Buat Topik Baru
    </button>
</div>

<style>
    .is-hidden { display: none; }
</style>

<!-- Form Buat Topik Baru -->
<section id="newThreadBox" class="forum-compose-card glass is-hidden" aria-label="Buat Topik Diskusi">
    <form method="POST" action="<?= e(base_url('/forum/store')) ?>" class="stack-form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken ?? '') ?>">
        <label>
            Judul Diskusi
            <input type="text" name="title" placeholder="Contoh: Cara mengatasi error PDO Connection Refused" maxlength="180" required>
        </label>
        <label>
            Kategori / Mata Pelajaran
            <select name="subject_id">
                <option value="0">Umum Sekolah</option>
                <?php foreach (($subjects ?? []) as $sub): ?>
                    <option value="<?= e((string) $sub['id']) ?>">
                        Tanya Mapel: <?= e($sub['code']) ?> — <?= e($sub['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Isi Pertanyaan / Diskusi (mendukung **tebal**, *miring*, `kode`)
            <textarea name="content" rows="4" placeholder="Jelaskan kendala atau topik yang ingin didiskusikan..." required></textarea>
        </label>
        <div style="display:flex;justify-content:flex-end;gap:.5rem;">
            <button type="button" class="forum-reply-trigger" onclick="document.getElementById('newThreadBox').classList.add('is-hidden')">Batal</button>
            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-paper-plane"></i> Publikasikan
            </button>
        </div>
    </form>
</section>

<!-- Filter Kategori -->
<div class="forum-toolbar">
    <div class="forum-filters" role="navigation" aria-label="Filter Kategori Forum">
        <a href="<?= e(base_url('/forum')) ?>" class="forum-filter-chip <?= ($activeCategory ?? 'all') === 'all' ? 'is-active' : '' ?>">
            Semua
        </a>
        <a href="<?= e(base_url('/forum?category=umum')) ?>" class="forum-filter-chip <?= ($activeCategory ?? '') === 'umum' ? 'is-active' : '' ?>">
            <i class="fa-solid fa-globe"></i> Umum
        </a>
        <a href="<?= e(base_url('/forum?category=mapel')) ?>" class="forum-filter-chip <?= ($activeCategory ?? '') === 'mapel' ? 'is-active' : '' ?>">
            <i class="fa-solid fa-book"></i> Tanya Mapel
        </a>
    </div>

    <?php if (($activeCategory ?? '') === 'mapel' && !empty($subjects)): ?>
        <form method="GET" action="<?= e(base_url('/forum')) ?>">
            <input type="hidden" name="category" value="mapel">
            <select name="subject_id" class="class-filter-select" onchange="this.form.submit()" aria-label="Filter Mata Pelajaran">
                <option value="0">Semua Mapel</option>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= e((string) $sub['id']) ?>" <?= (int) $sub['id'] === (int) ($selectedSubjectId ?? 0) ? 'selected' : '' ?>>
                        <?= e($sub['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>
</div>

<!-- Daftar Postingan Forum -->
<div class="forum-thread-list">
    <?php if (empty($threads)): ?>
        <div class="card glass muted" style="text-align:center;padding:2rem;">
            Belum ada topik diskusi pada kategori ini. Jadilah yang pertama memulai diskusi!
        </div>
    <?php else: ?>
        <?php foreach ($threads as $t): ?>
            <article class="forum-thread-card glass card-interactive">
                <div class="forum-author-row">
                    <div class="forum-author-meta">
                        <span class="forum-avatar-sm"><?= e(strtoupper(substr((string) ($t['author_name'] ?? 'U'), 0, 1))) ?></span>
                        <div>
                            <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;">
                                <strong style="font-size:.88rem;"><?= e($t['author_name']) ?></strong>
                                <?php if (($t['author_role'] ?? '') === 'admin'): ?>
                                    <span class="role-badge role-badge--admin"><i class="fa-solid fa-shield-halved"></i> Admin</span>
                                <?php elseif (in_array($t['author_role'] ?? '', ['guru', 'wali_kelas'], true)): ?>
                                    <span class="role-badge role-badge--guru"><i class="fa-solid fa-chalkboard-user"></i> Guru</span>
                                <?php endif; ?>
                            </div>
                            <span class="muted" style="font-size:.74rem;"><?= e($t['time_ago']) ?></span>
                        </div>
                    </div>

                    <?php if (!empty($t['subject_name'])): ?>
                        <span class="subject-tag"><i class="fa-solid fa-book-open"></i> <?= e($t['subject_name']) ?></span>
                    <?php else: ?>
                        <span class="subject-tag"><i class="fa-solid fa-globe"></i> Umum</span>
                    <?php endif; ?>
                </div>

                <a href="<?= e(base_url('/forum/' . (int) $t['id'])) ?>" style="display:block;">
                    <h2 style="font-size: 1.04rem; margin-bottom: 0.35rem;"><?= e($t['title']) ?></h2>
                    <p class="muted" style="font-size: 0.86rem; margin: 0; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                        <?= e($t['content']) ?>
                    </p>
                </a>

                <div class="forum-stats-row">
                    <div class="forum-stat-pills">
                        <span class="badge-pill" style="margin:0;">
                            <i class="fa-regular fa-comment-dots"></i>
                            <?= e((string) ($t['reply_count'] ?? 0)) ?> Balasan
                        </span>
                        <span class="muted">
                            <i class="fa-regular fa-heart"></i>
                            <?= e((string) ($t['likes_count'] ?? 0)) ?> Suka
                        </span>
                    </div>
                    <a href="<?= e(base_url('/forum/' . (int) $t['id'])) ?>" class="section-link">
                        Buka Diskusi <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
