<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session & Security Manager
 *
 * Mengelola PHP session dengan cookie hardening, flash messages,
 * idle timeout, dan proteksi CSRF token.
 */
final class Session
{
    private const FLASH_KEY = '_mathtik_flash';
    private const CSRF_KEY  = '_mathtik_csrf_token';
    private const LAST_ACTIVE_KEY = '_mathtik_last_activity';

    private bool $started = false;
    private int $lifetime;

    public function __construct(int $lifetime = 7200)
    {
        $this->lifetime = $lifetime;
    }

    /**
     * Memulai session dengan konfigurasi cookie yang aman.
     */
    public function start(): void
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

        $sessionName = (string) app_config('session.name', 'MATHTIK_SESSID');
        $secureFlag  = (bool) app_config('session.cookie_secure', false) || $isHttps;
        $sameSite    = (string) app_config('session.samesite', 'Lax');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_name($sessionName);
        session_set_cookie_params([
            'lifetime' => $this->lifetime,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secureFlag,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);

        session_start();
        $this->started = true;

        $this->enforceIdleTimeout();
        $this->ageFlashData();
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        $this->ensureStarted();
        return $_SESSION[$key] ?? $default;
    }

    /**
     * @param mixed $value
     */
    public function set(string $key, $value): void
    {
        $this->ensureStarted();
        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        $this->ensureStarted();
        return array_key_exists($key, $_SESSION);
    }

    public function remove(string $key): void
    {
        $this->ensureStarted();
        unset($_SESSION[$key]);
    }

    public function regenerate(bool $deleteOldSession = true): void
    {
        $this->ensureStarted();
        session_regenerate_id($deleteOldSession);
    }

    public function destroy(): void
    {
        $this->ensureStarted();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
        $this->started = false;
    }

    /**
     * Menyimpan flash message untuk satu request berikutnya.
     *
     * @param mixed $value
     */
    public function flash(string $key, $value): void
    {
        $this->ensureStarted();
        $_SESSION[self::FLASH_KEY]['new'][$key] = $value;
    }

    /**
     * Mengambil flash message dari request sebelumnya.
     *
     * @param mixed $default
     * @return mixed
     */
    public function getFlash(string $key, $default = null)
    {
        $this->ensureStarted();
        return $_SESSION[self::FLASH_KEY]['old'][$key] ?? $default;
    }

    public function hasFlash(string $key): bool
    {
        $this->ensureStarted();
        return isset($_SESSION[self::FLASH_KEY]['old'][$key]);
    }

    /**
     * Menghasilkan atau mengambil CSRF token aktif.
     */
    public function csrfToken(): string
    {
        $this->ensureStarted();
        if (empty($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION[self::CSRF_KEY];
    }

    /**
     * Memverifikasi CSRF token secara constant-time (hash_equals).
     */
    public function verifyCsrf(?string $token): bool
    {
        $this->ensureStarted();
        if ($token === null || $token === '' || empty($_SESSION[self::CSRF_KEY])) {
            return false;
        }
        return hash_equals((string) $_SESSION[self::CSRF_KEY], $token);
    }

    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->start();
        }
    }

    private function enforceIdleTimeout(): void
    {
        $now = time();
        $lastActive = $_SESSION[self::LAST_ACTIVE_KEY] ?? null;
        if ($lastActive !== null && ($now - (int) $lastActive) > $this->lifetime) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION[self::LAST_ACTIVE_KEY] = $now;
    }

    private function ageFlashData(): void
    {
        $flash = $_SESSION[self::FLASH_KEY] ?? ['new' => [], 'old' => []];
        $flash['old'] = $flash['new'] ?? [];
        $flash['new'] = [];
        $_SESSION[self::FLASH_KEY] = $flash;
    }
}
