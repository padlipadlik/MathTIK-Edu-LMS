<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Application Bootstrap & PSR-4 Autoloader
 */
final class App
{
    private static ?Session $session = null;
    private static ?Auth $auth = null;

    public static function registerAutoloader(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'App\\';
            if (strpos($class, $prefix) !== 0) {
                return;
            }

            $relative = substr($class, strlen($prefix));
            $file = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
        });
    }

    public static function boot(): Router
    {
        date_default_timezone_set((string) app_config('timezone', 'Asia/Jakarta'));

        $lifetime = (int) app_config('session.lifetime', 7200);
        self::$session = new Session($lifetime);
        self::$session->start();

        self::$auth = new Auth(self::$session);

        $router = new Router();

        // Daftarkan middleware standar
        $router->aliasMiddleware('installed', static function (): bool {
            if (!is_installed()) {
                header('Location: ' . base_url('/install'));
                return false;
            }
            return true;
        });

        $router->aliasMiddleware('auth', static function (): bool {
            self::auth()->requireAuth();
            return true;
        });

        $router->aliasMiddleware('guest', static function (): bool {
            if (is_installed() && self::auth()->check()) {
                header('Location: ' . base_url('/'));
                return false;
            }
            return true;
        });

        $router->aliasMiddleware('role', static function (?string $roles): bool {
            if ($roles === null || $roles === '') {
                return true;
            }
            $allowed = array_map('trim', explode(',', $roles));
            self::auth()->requireRole($allowed);
            return true;
        });

        $router->aliasMiddleware('csrf', static function (): bool {
            $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
            if (!self::session()->verifyCsrf(is_string($token) ? $token : null)) {
                http_response_code(419);
                $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
                if (stripos($accept, 'application/json') !== false) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['status' => 'error', 'message' => 'Token CSRF tidak valid atau kedaluwarsa.']);
                    return false;
                }
                echo '<h1>419 Page Expired</h1><p>Token CSRF tidak valid atau sudah kedaluwarsa.</p>';
                return false;
            }
            return true;
        });

        return $router;
    }

    public static function session(): Session
    {
        if (self::$session === null) {
            self::$session = new Session((int) app_config('session.lifetime', 7200));
            self::$session->start();
        }
        return self::$session;
    }

    public static function auth(): Auth
    {
        if (self::$auth === null) {
            self::$auth = new Auth(self::session());
        }
        return self::$auth;
    }
}
