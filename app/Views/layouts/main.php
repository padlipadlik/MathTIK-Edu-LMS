<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($title ?? 'MathTIK Edu LMS') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/app.css')) ?>">
</head>
<body>
    <header class="app-header glass">
        <div class="header-profile">
            <div class="user-avatar" aria-hidden="true">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?= e($user['avatar']) ?>" alt="<?= e($user['full_name'] ?? 'Pengguna') ?>">
                <?php else: ?>
                    <span><?= e(strtoupper(substr((string) ($user['full_name'] ?? 'M'), 0, 1))) ?></span>
                <?php endif; ?>
                <span class="user-avatar-dot"></span>
            </div>
            <div class="greeting-chip">
                <span class="greeting-chip__sub">Selamat Belajar</span>
                <span class="greeting-chip__name"><?= e($user['full_name'] ?? 'Siswa MathTIK') ?></span>
            </div>
        </div>

        <div class="header-actions">
            <span class="xp-pill" title="Total Poin XP">
                <i class="fa-solid fa-bolt"></i>
                <span><?= e((string) ($user['xp'] ?? 250)) ?> XP</span>
            </span>
            <button type="button" id="themeToggle" class="theme-toggle" aria-label="Ganti Tema Dark atau Light">
                <i class="fa-solid fa-moon"></i>
            </button>
        </div>
    </header>

    <main class="app-shell">
        <?= $content ?>
    </main>

    <nav class="bottom-nav glass" aria-label="Navigasi Utama">
        <div class="bottom-nav__brand">
            <i class="fa-solid fa-square-root-variable"></i>
            <span>MathTIK Edu</span>
        </div>
        <a href="<?= e(base_url('/')) ?>" class="nav-item active">
            <i class="fa-solid fa-house"></i>
            <span>Home</span>
        </a>
        <a href="#tugas" class="nav-item">
            <i class="fa-solid fa-list-check"></i>
            <span>Tugas</span>
        </a>
        <a href="#jadwal" class="nav-item">
            <i class="fa-solid fa-calendar-days"></i>
            <span>Jadwal</span>
        </a>
        <a href="#pkl" class="nav-item">
            <i class="fa-solid fa-briefcase"></i>
            <span>PKL</span>
        </a>
        <a href="#akun" class="nav-item">
            <i class="fa-solid fa-user"></i>
            <span>Akun</span>
        </a>
    </nav>

    <script src="<?= e(base_url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
