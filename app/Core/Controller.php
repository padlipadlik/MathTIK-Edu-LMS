<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Base Controller
 */
abstract class Controller
{
    /**
     * Merender view PHP dari folder app/Views dengan optional layout.
     *
     * @param array<string, mixed> $data
     */
    protected function view(string $view, array $data = [], ?string $layout = 'layouts/main'): void
    {
        $viewFile = base_path('app/Views/' . ltrim($view, '/') . '.php');
        if (!file_exists($viewFile)) {
            throw new RuntimeException("View '{$view}' tidak ditemukan.");
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        if ($layout !== null) {
            $layoutFile = base_path('app/Views/' . ltrim($layout, '/') . '.php');
            if (file_exists($layoutFile)) {
                require $layoutFile;
                return;
            }
        }

        echo $content;
    }

    /**
     * Mengirim response JSON terstandar.
     *
     * @param mixed $payload
     */
    protected function json($payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    protected function redirect(string $path): void
    {
        header('Location: ' . base_url($path));
        exit;
    }

    protected function isAjax(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xhr    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return stripos($accept, 'application/json') !== false || strtolower($xhr) === 'xmlhttprequest';
    }
}
