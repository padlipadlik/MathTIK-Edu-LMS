<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($title ?? 'Login - MathTIK Edu LMS') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/app.css')) ?>">
</head>
<body class="install-page">
    <main class="install-container glass">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
            <span class="brand"><i class="fa-solid fa-square-root-variable"></i> MathTIK Edu LMS</span>
            <button type="button" id="themeToggle" class="theme-toggle" aria-label="Ganti Tema">
                <i class="fa-solid fa-moon"></i>
            </button>
        </div>

        <h1 style="font-size:1.3rem;margin-bottom:.25rem;">Masuk ke Akun Anda</h1>
        <p class="muted" style="font-size:.88rem;margin-bottom:1.15rem;">Gunakan username atau email sekolah untuk mulai belajar.</p>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <div class="alert alert-success"><?= e($success) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= e(base_url('/login')) ?>" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken ?? '') ?>">
            <label>
                Username atau Email
                <input type="text" name="identifier" placeholder="admin atau email@mathtik.sch.id" required autofocus>
            </label>
            <label>
                Password
                <input type="password" name="password" placeholder="Masukkan password" required>
            </label>
            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-right-to-bracket"></i> Masuk Sekarang
            </button>
        </form>
    </main>

    <script src="<?= e(base_url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
