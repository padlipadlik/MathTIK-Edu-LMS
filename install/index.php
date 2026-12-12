<?php

declare(strict_types=1);

/**
 * MathTIK Edu LMS — Standalone 4-Step Web Installer Wizard
 *
 * Alur Kerja:
 * 1. System Requirements Check (PHP >= 7.4, pdo_mysql, curl, mbstring, writable config/ & uploads/)
 * 2. Konfigurasi Database + Test Koneksi & Buat Database Otomatis
 * 3. Eksekusi install/schema.sql (DDL + DML transactional), buat akun Admin, tulis config/database.php
 * 4. Tulis install/installed.lock & tombol "Buka Aplikasi Sekarang" ke halaman login
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('INSTALLER_ROOT', dirname(__DIR__));
define('LOCK_FILE', __DIR__ . '/installed.lock');
define('DB_CONFIG_FILE', INSTALLER_ROOT . '/config/database.php');

// ----------------------------------------------------------------------------
// PROTEKSI KEAMANAN: Blokir akses langsung jika sudah terinstal
// ----------------------------------------------------------------------------
$requestedStep = isset($_GET['step']) ? (int) $_GET['step'] : 1;
$justFinished  = !empty($_SESSION['_installer_just_finished']);

if (file_exists(LOCK_FILE) && !($requestedStep === 4 && $justFinished)) {
    http_response_code(403);
    $loginUrl = resolveAppLoginUrl();
    ?>
    <!DOCTYPE html>
    <html lang="id" data-theme="light">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>403 Akses Diblokir - MathTIK Edu LMS</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
        <style>
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: 'Plus Jakarta Sans', sans-serif; background: #0b0f19; color: #f8fafc; padding: 1rem; }
            .lock-card { max-width: 440px; width: 100%; background: rgba(17, 24, 39, 0.85); border: 1px solid rgba(148, 163, 184, 0.2); border-radius: 20px; padding: 2rem; text-align: center; }
            .lock-icon { width: 64px; height: 64px; margin: 0 auto 1rem; border-radius: 16px; display: grid; place-items: center; background: rgba(239, 68, 68, 0.15); color: #ef4444; font-size: 1.75rem; }
            .btn { display: inline-flex; align-items: center; gap: .5rem; margin-top: 1.25rem; padding: .8rem 1.35rem; border-radius: 12px; background: #6366f1; color: #fff; text-decoration: none; font-weight: 700; }
        </style>
    </head>
    <body>
        <main class="lock-card">
            <div class="lock-icon"><i class="fa-solid fa-shield-halved"></i></div>
            <h1 style="margin:0 0 .5rem;font-size:1.3rem;">Installer Terkunci (403)</h1>
            <p style="margin:0;color:#94a3b8;font-size:.92rem;line-height:1.55;">
                Aplikasi sudah terinstal (<code>install/installed.lock</code> terdeteksi). Demi keamanan, akses ke halaman instalasi diblokir.
            </p>
            <a href="<?= e($loginUrl) ?>" class="btn"><i class="fa-solid fa-right-to-bracket"></i> Buka Halaman Login</a>
        </main>
    </body>
    </html>
    <?php
    exit;
}

// ----------------------------------------------------------------------------
// HELPER & CSRF
// ----------------------------------------------------------------------------
function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function getCsrfToken(): string
{
    if (empty($_SESSION['_installer_csrf'])) {
        $_SESSION['_installer_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_installer_csrf'];
}

function verifyCsrf(?string $token): bool
{
    return is_string($token)
        && $token !== ''
        && !empty($_SESSION['_installer_csrf'])
        && hash_equals((string) $_SESSION['_installer_csrf'], $token);
}

function resolveAppLoginUrl(): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (strpos($scriptName, '/public/') !== false || $scriptName === '/index.php') {
        $base = rtrim(dirname($scriptName), '/');
        return ($base === '' ? '' : $base) . '/login';
    }
    $installDir = str_replace('\\', '/', dirname($scriptName));
    $rootDir    = rtrim(dirname($installDir), '/');
    return ($rootDir === '' ? '' : $rootDir) . '/login';
}

function checkRequirements(): array
{
    $configDir  = INSTALLER_ROOT . '/config';
    $uploadsDir = INSTALLER_ROOT . '/uploads';

    $items = [
        [
            'label'   => 'Versi PHP >= 7.4 (Saat ini: ' . PHP_VERSION . ')',
            'passed'  => version_compare(PHP_VERSION, '7.4.0', '>='),
            'hint'    => 'Upgrade PHP minimal ke versi 7.4 atau 8.x.',
        ],
        [
            'label'   => 'Ekstensi PHP: PDO MySQL (pdo_mysql)',
            'passed'  => extension_loaded('pdo_mysql'),
            'hint'    => 'Aktifkan extension=pdo_mysql pada php.ini.',
        ],
        [
            'label'   => 'Ekstensi PHP: cURL (curl)',
            'passed'  => extension_loaded('curl'),
            'hint'    => 'Aktifkan extension=curl untuk integrasi AI & HTTP client.',
        ],
        [
            'label'   => 'Ekstensi PHP: MBString (mbstring)',
            'passed'  => extension_loaded('mbstring'),
            'hint'    => 'Aktifkan extension=mbstring untuk pemrosesan UTF-8.',
        ],
        [
            'label'   => 'Izin Tulis (Writable): folder config/',
            'passed'  => is_dir($configDir) && is_writable($configDir),
            'hint'    => 'Pastikan folder config/ ada dan memiliki izin tulis (chmod 755/775).',
        ],
        [
            'label'   => 'Izin Tulis (Writable): folder uploads/',
            'passed'  => is_dir($uploadsDir) && is_writable($uploadsDir),
            'hint'    => 'Pastikan folder uploads/ ada dan memiliki izin tulis.',
        ],
    ];

    $allPassed = true;
    foreach ($items as $item) {
        if (!$item['passed']) {
            $allPassed = false;
            break;
        }
    }

    return ['items' => $items, 'all_passed' => $allPassed];
}

function executeSchemaTransactional(PDO $pdo, string $schemaPath): void
{
    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        throw new RuntimeException('Gagal membaca file skema database: ' . $schemaPath);
    }

    $lines = explode("\n", str_replace("\r\n", "\n", $sql));
    $cleanLines = [];
    foreach ($lines as $line) {
        $trimmed = ltrim($line);
        if (strpos($trimmed, '--') === 0) {
            continue;
        }
        $cleanLines[] = $line;
    }

    $statements = preg_split('/;\s*(?:\n|$)/', implode("\n", $cleanLines)) ?: [];
    $ddl = [];
    $dml = [];

    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }

        if (preg_match('/^(INSERT|UPDATE|DELETE)\b/i', $stmt) === 1) {
            $dml[] = $stmt;
        } else {
            $ddl[] = $stmt;
        }
    }

    // 1. Jalankan DDL (CREATE TABLE, SET FOREIGN_KEY_CHECKS, dll.)
    foreach ($ddl as $stmt) {
        $pdo->exec($stmt);
    }

    // 2. Jalankan seluruh DML seeder di dalam transaksi eksplisit
    if ($dml !== []) {
        $pdo->beginTransaction();
        try {
            foreach ($dml as $stmt) {
                $pdo->exec($stmt);
            }
            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

// ----------------------------------------------------------------------------
// AJAX ENDPOINTS (STEP 2: TEST KONEKSI & BUAT DATABASE OTOMATIS)
// ----------------------------------------------------------------------------
$action = $_GET['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['test_db', 'create_db'], true)) {
    header('Content-Type: application/json; charset=utf-8');

    $raw   = file_get_contents('php://input');
    $input = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($input)) {
        $input = $_POST;
    }

    $csrf = $input['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!verifyCsrf(is_string($csrf) ? $csrf : null)) {
        http_response_code(419);
        echo json_encode(['status' => 'error', 'message' => 'Token CSRF tidak valid. Muat ulang halaman.']);
        exit;
    }

    $host = trim((string) ($input['db_host'] ?? 'localhost'));
    $port = (int) ($input['db_port'] ?? 3306);
    $name = trim((string) ($input['db_name'] ?? ''));
    $user = trim((string) ($input['db_user'] ?? 'root'));
    $pass = (string) ($input['db_pass'] ?? '');

    if ($host === '' || $port <= 0 || $name === '' || $user === '') {
        http_response_code(422);
        echo json_encode(['status' => 'error', 'message' => 'Hostname, Port, Nama Database, dan Username wajib diisi.']);
        exit;
    }

    try {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port);
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);

        if ($action === 'create_db') {
            $safeName = str_replace('`', '``', $name);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            echo json_encode([
                'status'    => 'ok',
                'db_exists' => true,
                'message'   => "Database '{$name}' berhasil dibuat dan siap digunakan!",
            ]);
            exit;
        }

        $stmt = $pdo->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = :db LIMIT 1');
        $stmt->execute(['db' => $name]);
        $exists = $stmt->fetchColumn() !== false;

        if ($exists) {
            echo json_encode([
                'status'    => 'ok',
                'db_exists' => true,
                'message'   => "Koneksi PDO berhasil dan database '{$name}' tersedia!",
            ]);
        } else {
            echo json_encode([
                'status'    => 'need_db',
                'db_exists' => false,
                'message'   => "Koneksi ke server MySQL berhasil, tetapi database '{$name}' belum ditemukan.",
            ]);
        }
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Koneksi gagal: ' . $e->getMessage(),
        ]);
    }
    exit;
}

// ----------------------------------------------------------------------------
// STATE & ROUTING ANTAR LANGKAH (1 - 4)
// ----------------------------------------------------------------------------
$step         = max(1, min(4, $requestedStep));
$errorMessage = null;
$requirements = checkRequirements();

// Pastikan langkah 1 lolos sebelum masuk langkah 2/3
if ($step > 1 && $step < 4 && !$requirements['all_passed']) {
    $step         = 1;
    $errorMessage = 'Selesaikan seluruh persyaratan sistem pada Langkah 1 terlebih dahulu.';
}

$dbForm = $_SESSION['_installer_db'] ?? [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'mathtik_edu_lms',
    'user' => 'root',
    'pass' => '',
];

$adminForm = [
    'full_name' => 'Administrator MathTIK',
    'username'  => 'admin',
    'email'     => 'admin@mathtik.sch.id',
];

// Handle POST Step 2 & Step 3
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['_csrf'] ?? null)) {
        $errorMessage = 'Sesi formulir kedaluwarsa (CSRF tidak valid). Silakan coba lagi.';
    } elseif ($step === 2) {
        $dbForm = [
            'host' => trim((string) ($_POST['db_host'] ?? 'localhost')),
            'port' => (int) ($_POST['db_port'] ?? 3306),
            'name' => trim((string) ($_POST['db_name'] ?? '')),
            'user' => trim((string) ($_POST['db_user'] ?? 'root')),
            'pass' => (string) ($_POST['db_pass'] ?? ''),
        ];

        if ($dbForm['host'] === '' || $dbForm['name'] === '' || $dbForm['user'] === '') {
            $errorMessage = 'Lengkapi seluruh kolom konfigurasi database.';
        } else {
            try {
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbForm['host'], $dbForm['port'], $dbForm['name']);
                new PDO($dsn, $dbForm['user'], $dbForm['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

                $_SESSION['_installer_db'] = $dbForm;
                header('Location: ?step=3');
                exit;
            } catch (Throwable $e) {
                $errorMessage = 'Gagal terhubung ke database "' . $dbForm['name'] . '". Klik "Test Koneksi" atau buat database terlebih dahulu. (' . $e->getMessage() . ')';
            }
        }
    } elseif ($step === 3) {
        if (empty($_SESSION['_installer_db'])) {
            header('Location: ?step=2');
            exit;
        }

        $dbCfg = $_SESSION['_installer_db'];
        $adminForm = [
            'full_name' => trim((string) ($_POST['admin_name'] ?? '')),
            'username'  => trim((string) ($_POST['admin_username'] ?? '')),
            'email'     => trim((string) ($_POST['admin_email'] ?? '')),
        ];
        $password        = (string) ($_POST['admin_password'] ?? '');
        $passwordConfirm = (string) ($_POST['admin_password_confirm'] ?? '');

        if ($adminForm['full_name'] === '' || $adminForm['username'] === '' || !filter_var($adminForm['email'], FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Nama lengkap, username, dan email yang valid wajib diisi.';
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,60}$/', $adminForm['username'])) {
            $errorMessage = 'Username hanya boleh berisi huruf, angka, titik, strip, atau underscore (3–60 karakter).';
        } elseif (strlen($password) < 6) {
            $errorMessage = 'Password Administrator minimal 6 karakter.';
        } elseif ($password !== $passwordConfirm) {
            $errorMessage = 'Konfirmasi password tidak cocok.';
        } else {
            $schemaFile = file_exists(__DIR__ . '/schema.sql')
                ? __DIR__ . '/schema.sql'
                : INSTALLER_ROOT . '/database/schema.sql';

            if (!file_exists($schemaFile)) {
                $errorMessage = 'File skema install/schema.sql tidak ditemukan.';
            } else {
                try {
                    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbCfg['host'], $dbCfg['port'], $dbCfg['name']);
                    $pdo = new PDO($dsn, $dbCfg['user'], $dbCfg['pass'], [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    ]);

                    // Eksekusi skema (DDL + DML transactional)
                    executeSchemaTransactional($pdo, $schemaFile);

                    // Buat atau perbarui akun Administrator awal secara transactional
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (username, password_hash, full_name, email, role, bio, xp, level)
                         VALUES (:username, :password_hash, :full_name, :email, :role, :bio, 0, 1)
                         ON DUPLICATE KEY UPDATE
                            password_hash = VALUES(password_hash),
                            full_name = VALUES(full_name),
                            email = VALUES(email),
                            role = VALUES(role)'
                    );
                    $stmt->execute([
                        'username'      => $adminForm['username'],
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name'     => $adminForm['full_name'],
                        'email'         => $adminForm['email'],
                        'role'          => 'admin',
                        'bio'           => 'Administrator utama MathTIK Edu LMS.',
                    ]);
                    if ($pdo->inTransaction()) {
                        $pdo->commit();
                    }

                    // Tulis config/database.php otomatis
                    $configExport = var_export([
                        'driver'    => 'mysql',
                        'host'      => $dbCfg['host'],
                        'port'      => (int) $dbCfg['port'],
                        'database'  => $dbCfg['name'],
                        'username'  => $dbCfg['user'],
                        'password'  => $dbCfg['pass'],
                        'charset'   => 'utf8mb4',
                        'collation' => 'utf8mb4_unicode_ci',
                        'prefix'    => '',
                    ], true);

                    if (file_put_contents(DB_CONFIG_FILE, "<?php\n\nreturn {$configExport};\n") === false) {
                        throw new RuntimeException('Gagal menulis file config/database.php.');
                    }

                    // Tulis flag install/installed.lock (Step 4)
                    if (file_put_contents(LOCK_FILE, 'Installed at ' . date('c') . PHP_EOL) === false) {
                        throw new RuntimeException('Gagal menulis file install/installed.lock.');
                    }

                    unset($_SESSION['_installer_db']);
                    $_SESSION['_installer_just_finished'] = true;

                    header('Location: ?step=4');
                    exit;
                } catch (Throwable $e) {
                    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorMessage = 'Gagal menjalankan instalasi: ' . $e->getMessage();
                }
            }
        }
    }
}

if ($step === 3 && empty($_SESSION['_installer_db'])) {
    header('Location: ?step=2');
    exit;
}

if ($step === 4) {
    if (!file_exists(LOCK_FILE)) {
        header('Location: ?step=1');
        exit;
    }
    // Izinkan tampilan halaman selesai 1x saja; refresh berikutnya akan diblokir 403
    unset($_SESSION['_installer_just_finished']);
}

$csrfToken = getCsrfToken();
$loginUrl  = resolveAppLoginUrl();
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Wizard (Langkah <?= e((string) $step) ?>/4) — MathTIK Edu LMS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --bg: #f1f5f9;
            --bg-grad: radial-gradient(circle at 12% 10%, rgba(99, 102, 241, 0.16), transparent 42%), linear-gradient(180deg, #f8fafc, #eef2ff);
            --card: rgba(255, 255, 255, 0.86);
            --border: rgba(148, 163, 184, 0.28);
            --text: #0f172a;
            --muted: #64748b;
            --accent: #6366f1;
            --accent-2: #8b5cf6;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --input-bg: #ffffff;
        }
        [data-theme="dark"] {
            --bg: #0b0f19;
            --bg-grad: radial-gradient(circle at 15% 10%, rgba(99, 102, 241, 0.22), transparent 45%), #0b0f19;
            --card: rgba(17, 24, 39, 0.82);
            --border: rgba(148, 163, 184, 0.16);
            --text: #f8fafc;
            --muted: #94a3b8;
            --input-bg: rgba(15, 23, 42, 0.85);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: var(--bg);
            background-image: var(--bg-grad);
            color: var(--text);
            display: grid;
            place-items: center;
            padding: 1.25rem 1rem;
        }
        .wizard-shell { width: 100%; max-width: 640px; }
        .wizard-card {
            background: var(--card);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid var(--border);
            border-radius: 24px;
            padding: 1.75rem;
            box-shadow: 0 20px 50px -18px rgba(15, 23, 42, 0.22);
        }
        .wizard-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .brand { display: flex; align-items: center; gap: .6rem; font-weight: 800; font-size: 1.12rem; color: var(--accent); }
        .theme-btn {
            width: 38px; height: 38px; border-radius: 10px; border: 1px solid var(--border);
            background: transparent; color: var(--text); cursor: pointer;
        }
        .stepper {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: .5rem;
            margin-bottom: 1.5rem;
        }
        .step-pill {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: .3rem;
            text-align: center;
            font-size: .72rem;
            font-weight: 600;
            color: var(--muted);
        }
        .step-num {
            width: 32px; height: 32px; border-radius: 50%; display: grid; place-items: center;
            border: 2px solid var(--border); font-weight: 800; font-size: .82rem;
        }
        .step-pill.is-active { color: var(--accent); }
        .step-pill.is-active .step-num { border-color: var(--accent); background: rgba(99, 102, 241, 0.14); color: var(--accent); }
        .step-pill.is-done { color: var(--success); }
        .step-pill.is-done .step-num { border-color: var(--success); background: var(--success); color: #fff; }
        h1 { font-size: 1.28rem; margin: 0 0 .35rem; }
        .subtitle { margin: 0 0 1.25rem; color: var(--muted); font-size: .9rem; }
        .req-list { list-style: none; padding: 0; margin: 0 0 1.25rem; display: flex; flex-direction: column; gap: .6rem; }
        .req-item {
            display: flex; align-items: center; justify-content: space-between; gap: .75rem;
            padding: .75rem .95rem; border-radius: 12px; border: 1px solid var(--border);
        }
        .req-badge {
            display: inline-flex; align-items: center; gap: .35rem;
            font-size: .76rem; font-weight: 800; padding: .26rem .65rem; border-radius: 999px; flex-shrink: 0;
        }
        .req-badge.is-ok { background: rgba(16, 185, 129, 0.14); color: var(--success); }
        .req-badge.is-fail { background: rgba(239, 68, 68, 0.14); color: var(--danger); }
        .form-grid { display: grid; grid-template-columns: 1fr; gap: .85rem; }
        @media (min-width: 540px) { .form-grid.two-col { grid-template-columns: 2fr 1fr; } }
        label { display: flex; flex-direction: column; gap: .35rem; font-size: .85rem; font-weight: 600; }
        input {
            width: 100%; padding: .72rem .88rem; border-radius: 10px;
            border: 1px solid var(--border); background: var(--input-bg); color: var(--text); font: inherit;
        }
        input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.16); }
        .alert {
            padding: .8rem 1rem; border-radius: 12px; font-size: .88rem; font-weight: 600; margin-bottom: 1rem;
            display: flex; align-items: flex-start; gap: .55rem;
        }
        .alert-error { background: rgba(239, 68, 68, 0.14); color: var(--danger); border: 1px solid rgba(239, 68, 68, 0.28); }
        .alert-success { background: rgba(16, 185, 129, 0.14); color: var(--success); border: 1px solid rgba(16, 185, 129, 0.28); }
        .alert-warn { background: rgba(245, 158, 11, 0.15); color: var(--warning); border: 1px solid rgba(245, 158, 11, 0.3); }
        .actions { display: flex; flex-wrap: wrap; gap: .65rem; justify-content: space-between; margin-top: 1.25rem; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
            padding: .78rem 1.25rem; border-radius: 12px; border: 1px solid var(--border);
            background: transparent; color: var(--text); font: inherit; font-weight: 700; font-size: .9rem;
            cursor: pointer; text-decoration: none;
        }
        .btn-primary {
            border: 0; background: linear-gradient(135deg, var(--accent), var(--accent-2)); color: #fff;
            box-shadow: 0 10px 22px -8px rgba(99, 102, 241, 0.5);
        }
        .btn-emerald {
            border: 0; background: linear-gradient(135deg, #059669, var(--success)); color: #fff;
        }
        .btn:disabled { opacity: .48; cursor: not-allowed; }
        .done-box { text-align: center; padding: .75rem 0; }
        .done-icon {
            width: 72px; height: 72px; margin: 0 auto 1rem; border-radius: 50%; display: grid; place-items: center;
            background: rgba(16, 185, 129, 0.15); color: var(--success); font-size: 2rem;
        }
    </style>
</head>
<body>
    <main class="wizard-shell">
        <section class="wizard-card">
            <div class="wizard-top">
                <div class="brand">
                    <i class="fa-solid fa-square-root-variable"></i>
                    <span>MathTIK Edu LMS Installer</span>
                </div>
                <button type="button" id="wizThemeBtn" class="theme-btn" aria-label="Ganti Tema">
                    <i class="fa-solid fa-moon"></i>
                </button>
            </div>

            <!-- Stepper Indicator -->
            <div class="stepper" aria-label="Tahapan Instalasi">
                <?php
                $labels = [1 => 'Persyaratan', 2 => 'Database', 3 => 'Admin & Skema', 4 => 'Selesai'];
                foreach ($labels as $num => $lbl):
                    $cls = $num < $step ? 'is-done' : ($num === $step ? 'is-active' : '');
                ?>
                    <div class="step-pill <?= e($cls) ?>">
                        <span class="step-num">
                            <?= $num < $step ? '<i class="fa-solid fa-check"></i>' : e((string) $num) ?>
                        </span>
                        <span><?= e($lbl) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($errorMessage !== null): ?>
                <div class="alert alert-error" role="alert">
                    <i class="fa-solid fa-circle-xmark" style="margin-top:2px;"></i>
                    <span><?= e($errorMessage) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($step === 1): ?>
                <!-- LANGKAH 1: SYSTEM REQUIREMENTS CHECK -->
                <h1>1. Pemeriksaan Persyaratan Sistem</h1>
                <p class="subtitle">Pastikan lingkungan server memenuhi seluruh kebutuhan minimum sebelum melanjutkan instalasi.</p>

                <ul class="req-list">
                    <?php foreach ($requirements['items'] as $req): ?>
                        <li class="req-item">
                            <div>
                                <div style="font-weight: 700; font-size: .88rem;"><?= e($req['label']) ?></div>
                                <?php if (!$req['passed']): ?>
                                    <div style="font-size: .76rem; color: var(--danger); margin-top: 2px;"><?= e($req['hint']) ?></div>
                                <?php endif; ?>
                            </div>
                            <?php if ($req['passed']): ?>
                                <span class="req-badge is-ok"><i class="fa-solid fa-check"></i> Lolos</span>
                            <?php else: ?>
                                <span class="req-badge is-fail"><i class="fa-solid fa-xmark"></i> Gagal</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="actions">
                    <a href="?step=1" class="btn"><i class="fa-solid fa-rotate-right"></i> Cek Ulang</a>
                    <?php if ($requirements['all_passed']): ?>
                        <a href="?step=2" class="btn btn-primary">Lanjut ke Langkah 2 <i class="fa-solid fa-arrow-right"></i></a>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary" disabled>Lanjut ke Langkah 2 <i class="fa-solid fa-arrow-right"></i></button>
                    <?php endif; ?>
                </div>

            <?php elseif ($step === 2): ?>
                <!-- LANGKAH 2: KONFIGURASI DATABASE -->
                <h1>2. Konfigurasi Database MySQL</h1>
                <p class="subtitle">Masukkan kredensial database lalu tekan <strong>Test Koneksi</strong> sebelum melanjutkan.</p>

                <div id="dbTestAlert" class="alert" style="display: none;"></div>

                <form method="POST" action="?step=2" id="dbConfigForm">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

                    <div class="form-grid two-col" style="margin-bottom: .85rem;">
                        <label>
                            Hostname
                            <input type="text" name="db_host" id="db_host" value="<?= e($dbForm['host']) ?>" required>
                        </label>
                        <label>
                            Port
                            <input type="number" name="db_port" id="db_port" value="<?= e((string) $dbForm['port']) ?>" required>
                        </label>
                    </div>

                    <div class="form-grid">
                        <label>
                            Nama Database
                            <input type="text" name="db_name" id="db_name" value="<?= e($dbForm['name']) ?>" required>
                        </label>
                        <label>
                            DB Username
                            <input type="text" name="db_user" id="db_user" value="<?= e($dbForm['user']) ?>" required>
                        </label>
                        <label>
                            DB Password
                            <input type="password" name="db_pass" id="db_pass" value="<?= e($dbForm['pass']) ?>" placeholder="Kosongkan jika tanpa password">
                        </label>
                    </div>

                    <div class="actions">
                        <a href="?step=1" class="btn"><i class="fa-solid fa-arrow-left"></i> Kembali</a>
                        <div style="display:flex; gap:.55rem; flex-wrap:wrap;">
                            <button type="button" id="testDbBtn" class="btn">
                                <i class="fa-solid fa-plug"></i> Test Koneksi
                            </button>
                            <button type="button" id="createDbBtn" class="btn btn-emerald" style="display:none;">
                                <i class="fa-solid fa-database"></i> Buat Database Otomatis
                            </button>
                            <button type="submit" id="step2NextBtn" class="btn btn-primary" disabled>
                                Lanjut ke Langkah 3 <i class="fa-solid fa-arrow-right"></i>
                            </button>
                        </div>
                    </div>
                </form>

            <?php elseif ($step === 3): ?>
                <!-- LANGKAH 3: EKSEKUSI SKEMA & PEMBUATAN AKUN ADMINISTRATOR -->
                <h1>3. Skema &amp; Akun Administrator</h1>
                <p class="subtitle">Skema database dari <code>install/schema.sql</code> dan konfigurasi <code>config/database.php</code> akan dipasang otomatis.</p>

                <form method="POST" action="?step=3" id="adminForm">
                    <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">

                    <div class="form-grid">
                        <label>
                            Nama Lengkap Admin
                            <input type="text" name="admin_name" value="<?= e($adminForm['full_name']) ?>" required>
                        </label>
                        <label>
                            Username Admin
                            <input type="text" name="admin_username" value="<?= e($adminForm['username']) ?>" pattern="[A-Za-z0-9_.-]{3,60}" required>
                        </label>
                        <label>
                            Email Admin
                            <input type="email" name="admin_email" value="<?= e($adminForm['email']) ?>" required>
                        </label>
                        <label>
                            Password (minimal 6 karakter)
                            <input type="password" name="admin_password" id="admin_password" minlength="6" required>
                        </label>
                        <label>
                            Konfirmasi Password
                            <input type="password" name="admin_password_confirm" id="admin_password_confirm" minlength="6" required>
                        </label>
                    </div>

                    <div class="actions">
                        <a href="?step=2" class="btn"><i class="fa-solid fa-arrow-left"></i> Kembali</a>
                        <button type="submit" id="installSubmitBtn" class="btn btn-primary">
                            <i class="fa-solid fa-rocket"></i> Pasang Database &amp; Buat Admin
                        </button>
                    </div>
                </form>

            <?php else: ?>
                <!-- LANGKAH 4: SELESAI -->
                <div class="done-box">
                    <div class="done-icon"><i class="fa-solid fa-circle-check"></i></div>
                    <h1>Instalasi Berhasil!</h1>
                    <p class="subtitle" style="margin-bottom: 1.25rem;">
                        Seluruh tabel database, seeder awal, file <code>config/database.php</code>, dan kunci keamanan <code>install/installed.lock</code> telah dibuat.
                    </p>
                    <a href="<?= e($loginUrl) ?>" class="btn btn-primary">
                        <i class="fa-solid fa-right-to-bracket"></i> Buka Aplikasi Sekarang
                    </a>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
    (() => {
        // Theme toggle sederhana
        const root = document.documentElement;
        const themeBtn = document.getElementById('wizThemeBtn');
        const saved = localStorage.getItem('mathtik_theme');
        if (saved === 'dark' || saved === 'light') {
            root.setAttribute('data-theme', saved);
        }
        if (themeBtn) {
            themeBtn.addEventListener('click', () => {
                const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                root.setAttribute('data-theme', next);
                localStorage.setItem('mathtik_theme', next);
            });
        }

        // AJAX Test Koneksi & Buat Database Otomatis (Langkah 2)
        const testBtn = document.getElementById('testDbBtn');
        const createBtn = document.getElementById('createDbBtn');
        const nextBtn = document.getElementById('step2NextBtn');
        const alertBox = document.getElementById('dbTestAlert');

        if (testBtn && createBtn && nextBtn && alertBox) {
            const getPayload = () => ({
                _csrf: <?= json_encode($csrfToken) ?>,
                db_host: document.getElementById('db_host').value,
                db_port: document.getElementById('db_port').value,
                db_name: document.getElementById('db_name').value,
                db_user: document.getElementById('db_user').value,
                db_pass: document.getElementById('db_pass').value,
            });

            const showAlert = (type, text) => {
                alertBox.style.display = 'flex';
                alertBox.className = 'alert ' + (type === 'ok' ? 'alert-success' : (type === 'warn' ? 'alert-warn' : 'alert-error'));
                alertBox.textContent = text;
            };

            const runDbAction = async (actionName) => {
                testBtn.disabled = true;
                createBtn.disabled = true;
                nextBtn.disabled = true;

                try {
                    const res = await fetch(`?action=${actionName}`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': <?= json_encode($csrfToken) ?>,
                        },
                        body: JSON.stringify(getPayload()),
                    });
                    const data = await res.json();

                    if (data.status === 'ok') {
                        showAlert('ok', data.message);
                        createBtn.style.display = 'none';
                        nextBtn.disabled = false;
                    } else if (data.status === 'need_db') {
                        showAlert('warn', data.message + ' Klik "Buat Database Otomatis" untuk membuatnya.');
                        createBtn.style.display = 'inline-flex';
                    } else {
                        showAlert('error', data.message || 'Gagal menguji koneksi database.');
                        createBtn.style.display = 'none';
                    }
                } catch (err) {
                    showAlert('error', 'Terjadi kesalahan jaringan saat menguji koneksi.');
                } finally {
                    testBtn.disabled = false;
                    createBtn.disabled = false;
                }
            };

            testBtn.addEventListener('click', () => runDbAction('test_db'));
            createBtn.addEventListener('click', () => runDbAction('create_db'));

            // Reset status verifikasi bila user mengubah input
            ['db_host', 'db_port', 'db_name', 'db_user', 'db_pass'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) {
                    el.addEventListener('input', () => {
                        nextBtn.disabled = true;
                        createBtn.style.display = 'none';
                    });
                }
            });
        }

        // Validasi konfirmasi password di Step 3
        const adminForm = document.getElementById('adminForm');
        if (adminForm) {
            adminForm.addEventListener('submit', (e) => {
                const p1 = document.getElementById('admin_password').value;
                const p2 = document.getElementById('admin_password_confirm').value;
                if (p1 !== p2) {
                    e.preventDefault();
                    alert('Konfirmasi password tidak cocok.');
                }
            });
        }
    })();
    </script>
</body>
</html>
