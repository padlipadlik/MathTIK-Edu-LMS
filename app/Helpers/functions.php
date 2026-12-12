<?php
/**
 * Global Helper Functions (PHP 7.4+ Compatible)
 */

if (!function_exists('e')) {
    /**
     * Escape HTML output untuk mencegah XSS.
     *
     * @param string|int|float|null $value
     */
    function e($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $root = dirname(__DIR__, 2);
        return $path !== '' ? $root . DIRECTORY_SEPARATOR . ltrim($path, '/\\') : $root;
    }
}

if (!function_exists('app_config')) {
    /**
     * Ambil nilai konfigurasi dari config/app.php dengan dot notation.
     *
     * @param mixed $default
     * @return mixed
     */
    function app_config(string $key, $default = null)
    {
        static $config = null;
        if ($config === null) {
            $config = require base_path('config/app.php');
        }

        $segments = explode('.', $key);
        $value = $config;
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}

if (!function_exists('base_url')) {
    function base_url(string $path = ''): string
    {
        $configured = (string) app_config('base_url', '');
        if ($configured !== '') {
            $base = rtrim($configured, '/');
        } else {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
            $scheme = $isHttps ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
            $basePath = $scriptDir === '/' ? '' : rtrim($scriptDir, '/');
            $base = $scheme . '://' . $host . $basePath;
        }

        return $path !== '' ? $base . '/' . ltrim($path, '/') : $base;
    }
}

if (!function_exists('is_installed')) {
    function is_installed(): bool
    {
        return file_exists(base_path('config/database.php'))
            && (
                file_exists(base_path('install/installed.lock'))
                || file_exists(base_path('storage/installed.lock'))
            );
    }
}
