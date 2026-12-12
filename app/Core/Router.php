<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Lightweight MVC Router
 *
 * Mendukung HTTP verb routing, parameter dinamis ({id}, {id:\d+}),
 * route grouping dengan prefix & middleware, serta resolusi Controller@method.
 */
final class Router
{
    /** @var array<int, array<string, mixed>> */
    private array $routes = [];

    /** @var array<string, callable> */
    private array $middlewareAliases = [];

    /** @var array<int, array{prefix: string, middleware: array<int, mixed>}> */
    private array $groupStack = [];

    /** @var callable|null */
    private $notFoundHandler = null;

    public function get(string $uri, $action, array $middleware = []): self
    {
        return $this->addRoute(['GET', 'HEAD'], $uri, $action, $middleware);
    }

    public function post(string $uri, $action, array $middleware = []): self
    {
        return $this->addRoute(['POST'], $uri, $action, $middleware);
    }

    public function put(string $uri, $action, array $middleware = []): self
    {
        return $this->addRoute(['PUT'], $uri, $action, $middleware);
    }

    public function patch(string $uri, $action, array $middleware = []): self
    {
        return $this->addRoute(['PATCH'], $uri, $action, $middleware);
    }

    public function delete(string $uri, $action, array $middleware = []): self
    {
        return $this->addRoute(['DELETE'], $uri, $action, $middleware);
    }

    public function any(string $uri, $action, array $middleware = []): self
    {
        return $this->addRoute(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], $uri, $action, $middleware);
    }

    /**
     * Mengelompokkan route dengan prefix URL dan middleware bersama.
     *
     * @param array{prefix?: string, middleware?: array<int, mixed>} $attributes
     */
    public function group(array $attributes, callable $callback): void
    {
        $prefix     = $attributes['prefix'] ?? '';
        $middleware = $attributes['middleware'] ?? [];

        $this->groupStack[] = [
            'prefix'     => $prefix,
            'middleware' => $middleware,
        ];

        $callback($this);

        array_pop($this->groupStack);
    }

    public function aliasMiddleware(string $name, callable $handler): self
    {
        $this->middlewareAliases[$name] = $handler;
        return $this;
    }

    public function setNotFoundHandler(callable $handler): self
    {
        $this->notFoundHandler = $handler;
        return $this;
    }

    /**
     * Mencocokkan request HTTP masuk ke route yang sesuai dan mengeksekusinya.
     */
    public function dispatch(?string $requestMethod = null, ?string $requestUri = null): void
    {
        $method = $this->resolveMethod($requestMethod);
        $path   = $this->resolvePath($requestUri);

        $matchedUriMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            if (!in_array($method, $route['methods'], true)) {
                $matchedUriMethods = array_merge($matchedUriMethods, $route['methods']);
                continue;
            }

            // Ekstrak named parameters saja
            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            if (!$this->runMiddleware($route['middleware'], $params)) {
                return;
            }

            $this->invokeAction($route['action'], $params);
            return;
        }

        if ($matchedUriMethods !== []) {
            http_response_code(405);
            header('Allow: ' . implode(', ', array_unique($matchedUriMethods)));
            echo '<h1>405 Method Not Allowed</h1>';
            return;
        }

        $this->handleNotFound($path);
    }

    /**
     * @param array<int, string> $methods
     * @param mixed $action
     * @param array<int, mixed> $middleware
     */
    private function addRoute(array $methods, string $uri, $action, array $middleware = []): self
    {
        $fullPrefix = '';
        $groupMiddleware = [];

        foreach ($this->groupStack as $group) {
            if ($group['prefix'] !== '') {
                $fullPrefix .= '/' . trim($group['prefix'], '/');
            }
            $groupMiddleware = array_merge($groupMiddleware, $group['middleware']);
        }

        $normalizedUri = '/' . trim($fullPrefix . '/' . trim($uri, '/'), '/');
        if ($normalizedUri !== '/') {
            $normalizedUri = rtrim($normalizedUri, '/');
        }

        $this->routes[] = [
            'methods'    => $methods,
            'uri'        => $normalizedUri,
            'regex'      => $this->compileRegex($normalizedUri),
            'action'     => $action,
            'middleware' => array_merge($groupMiddleware, $middleware),
        ];

        return $this;
    }

    private function compileRegex(string $uri): string
    {
        $pattern = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}/',
            static function (array $m): string {
                $regex = $m[2] ?? '[^/]+';
                return '(?P<' . $m[1] . '>' . str_replace('#', '\#', $regex) . ')';
            },
            $uri
        );

        return '#^' . $pattern . '$#u';
    }

    /**
     * @param array<int, mixed> $middlewareList
     * @param array<string, string> $params
     */
    private function runMiddleware(array $middlewareList, array $params): bool
    {
        foreach ($middlewareList as $mw) {
            if (is_callable($mw)) {
                if ($mw($params) === false) {
                    return false;
                }
                continue;
            }

            if (is_string($mw)) {
                $parts     = explode(':', $mw, 2);
                $alias     = $parts[0];
                $argString = $parts[1] ?? null;

                if (!isset($this->middlewareAliases[$alias])) {
                    throw new RuntimeException("Middleware '{$alias}' belum didaftarkan.");
                }

                $handler = $this->middlewareAliases[$alias];
                $result  = $handler($argString, $params);
                if ($result === false) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param mixed $action
     * @param array<string, string> $params
     */
    private function invokeAction($action, array $params): void
    {
        if (is_callable($action)) {
            call_user_func_array($action, array_values($params));
            return;
        }

        if (is_string($action) && strpos($action, '@') !== false) {
            [$controllerName, $method] = explode('@', $action, 2);
            if (strpos($controllerName, '\\') === false) {
                $controllerName = 'App\\Controllers\\' . $controllerName;
            }
            $action = [$controllerName, $method];
        }

        if (is_array($action) && count($action) === 2) {
            [$class, $method] = $action;
            if (!class_exists($class)) {
                throw new RuntimeException("Controller '{$class}' tidak ditemukan.");
            }
            $controller = new $class();
            if (!method_exists($controller, $method)) {
                throw new RuntimeException("Method '{$method}' tidak ditemukan pada '{$class}'.");
            }
            call_user_func_array([$controller, $method], array_values($params));
            return;
        }

        throw new RuntimeException('Format route action tidak valid.');
    }

    private function resolveMethod(?string $overrideMethod): string
    {
        $method = strtoupper($overrideMethod ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($method === 'POST') {
            $spoofed = $_POST['_method'] ?? ($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null);
            if (is_string($spoofed)) {
                $spoofed = strtoupper(trim($spoofed));
                if (in_array($spoofed, ['PUT', 'PATCH', 'DELETE'], true)) {
                    return $spoofed;
                }
            }
        }

        return $method;
    }

    private function resolvePath(?string $overrideUri): string
    {
        $rawUri = $overrideUri ?? ($_SERVER['REQUEST_URI'] ?? '/');
        $path   = parse_url($rawUri, PHP_URL_PATH);
        $path   = rawurldecode($path === false || $path === null ? '/' : $path);

        // Deteksi base path agar bekerja di root domain maupun subdirektori (XAMPP/Laragon)
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $scriptDir = rtrim($scriptDir, '/');

        if ($scriptDir !== '' && $scriptDir !== '/' && strpos($path, $scriptDir) === 0) {
            $path = substr($path, strlen($scriptDir));
        } else {
            // Menangani rewrite dari root .htaccess ke /public/index.php
            $parentDir = rtrim(dirname($scriptDir), '/');
            if ($parentDir !== '' && $parentDir !== '/' && strpos($path, $parentDir) === 0) {
                $path = substr($path, strlen($parentDir));
            }
        }

        $normalized = '/' . trim($path, '/');
        return $normalized === '/' ? '/' : rtrim($normalized, '/');
    }

    private function handleNotFound(string $path): void
    {
        http_response_code(404);
        if ($this->notFoundHandler !== null) {
            call_user_func($this->notFoundHandler, $path);
            return;
        }
        echo '<h1>404 Not Found</h1><p>Halaman <code>' . e($path) . '</code> tidak ditemukan.</p>';
    }
}
