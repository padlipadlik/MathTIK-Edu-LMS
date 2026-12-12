<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'Instalasi MathTIK Edu LMS') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/app.css')) ?>">
</head>
<body class="install-page">
    <main class="install-container glass">
        <h1><i class="fa-solid fa-wand-magic-sparkles"></i> Setup MathTIK Edu LMS</h1>
        <p class="muted">Konfigurasi database MySQL/MariaDB dan akun Administrator awal.</p>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= e(base_url('/install/run')) ?>" class="stack-form">
            <input type="hidden" name="_csrf" value="<?= e($csrfToken ?? '') ?>">

            <h3><i class="fa-solid fa-database"></i> Database</h3>
            <label>Host <input type="text" name="db_host" value="127.0.0.1" required></label>
            <label>Port <input type="number" name="db_port" value="3306" required></label>
            <label>Nama Database <input type="text" name="db_name" value="mathtik_edu_lms" required></label>
            <label>Username DB <input type="text" name="db_user" value="root" required></label>
            <label>Password DB <input type="password" name="db_pass" value=""></label>

            <h3><i class="fa-solid fa-user-shield"></i> Akun Admin Awal</h3>
            <label>Nama Lengkap <input type="text" name="admin_name" value="Admin MathTIK" required></label>
            <label>Username <input type="text" name="admin_username" value="admin" required></label>
            <label>Email <input type="email" name="admin_email" value="admin@mathtik.sch.id" required></label>
            <label>Password (min. 6 karakter) <input type="password" name="admin_password" minlength="6" required></label>

            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-rocket"></i> Pasang Sekarang
            </button>
        </form>
    </main>
</body>
</html>
