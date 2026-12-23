<?php
declare(strict_types=1);

final class Router
{
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes[] = ['GET', $pattern, $handler];
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->routes[] = ['POST', $pattern, $handler];
    }

    public function dispatch(string $method, string $path): void
    {
        $path = '/' . trim($path, '/');
        foreach ($this->routes as [$m, $pattern, $handler]) {
            if ($m !== $method) {
                continue;
            }
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern) . '$#';
            if (preg_match($regex, $path, $match)) {
                // /api/ routes are called by other systems (e.g. the website) and check their own key instead.
                if ($method === 'POST' && !str_starts_with($pattern, '/api/')) {
                    verify_csrf();
                }
                if (function_exists('access_blocked') && access_blocked($path)) {
                    not_found(); // 23 Dec 2026: day-to-day logins don't get reports, overviews or setup pages
                }
                $params = array_map('intval', array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY));
                $handler(...array_values($params));
                return;
            }
        }
        not_found();
    }
}
