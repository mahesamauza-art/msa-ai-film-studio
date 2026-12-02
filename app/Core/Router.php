<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $path, array $handler, array $opts = []): void
    {
        $this->add('GET', $path, $handler, $opts);
    }

    public function post(string $path, array $handler, array $opts = []): void
    {
        $this->add('POST', $path, $handler, $opts);
    }

    private function add(string $method, string $path, array $handler, array $opts): void
    {
        // {param} → grup bernama; hanya karakter aman yang diterima
        // {param} atau {param:pola}; default hanya karakter aman
        $regex = preg_replace_callback('#\{([a-z_]+)(?::([^}]+))?\}#', fn($m) => '(?P<' . $m[1] . '>' . ($m[2] ?? '[A-Za-z0-9_\-\.]+') . ')', $path);
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'auth' => $opts['auth'] ?? true,
        ];
    }

    public function dispatch(string $method, string $path): void
    {
        $path = '/' . trim($path, '/');
        $allowed = false;
        foreach ($this->routes as $r) {
            if (!preg_match($r['regex'], $path, $m)) {
                continue;
            }
            if ($r['method'] !== $method) {
                $allowed = true;
                continue;
            }
            if ($r['auth'] && !Auth::check()) {
                Http::redirect('/login');
            }
            if ($method === 'POST') {
                Csrf::verify();
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            [$class, $action] = $r['handler'];
            (new $class())->$action(...$params);
            return;
        }
        http_response_code($allowed ? 405 : 404);
        View::render('errors/404', ['title' => $allowed ? 'Metode tidak diizinkan' : 'Halaman tidak ditemukan'], Auth::check() ? 'app' : 'auth');
    }
}
