<?php
declare(strict_types=1);

namespace App\Http;

/**
 * Tiny regex-based router. Routes use `{name}` placeholders that become
 * associative params passed to the handler as its second argument.
 */
final class Router
{
    /** @var list<array{method:string,regex:string,vars:list<string>,handler:callable}> */
    private array $routes = [];

    /**
     * Register a route.
     * @param callable(Request,array<string,string>):Response $handler
     */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $vars = [];
        $regex = preg_replace_callback(
            '#\{(\w+)\}#',
            function (array $m) use (&$vars): string {
                $vars[] = $m[1];
                return '([^/]+)';
            },
            $pattern
        );
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'vars' => $vars,
            'handler' => $handler,
        ];
    }

    /** Match the request to a route and invoke its handler, or return 404. */
    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method) {
                continue;
            }
            if (preg_match($route['regex'], $request->path, $matches) === 1) {
                array_shift($matches);
                $params = array_combine($route['vars'], $matches) ?: [];
                return ($route['handler'])($request, $params);
            }
        }
        return Response::json(['error' => 'not_found'], 404);
    }
}
