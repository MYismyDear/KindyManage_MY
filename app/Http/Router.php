<?php

declare(strict_types=1);

namespace App\Http;

final class Router
{
    /** @var list<array{method:string,pattern:string,regex:string,handler:callable|array,middlewares:list<callable>}> */
    private array $routes = [];

    /** @var list<callable> */
    private array $globalMiddlewares = [];

    public function use(callable $middleware): void
    {
        $this->globalMiddlewares[] = $middleware;
    }

    public function get(string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $this->add('GET', $pattern, $handler, $middlewares);
    }

    public function post(string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $this->add('POST', $pattern, $handler, $middlewares);
    }

    public function add(string $method, string $pattern, callable|array $handler, array $middlewares = []): void
    {
        $regex = '#^' . preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'regex' => $regex,
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $matchedRoute = null;
        $params = [];

        $matchMethod = $request->method() === 'HEAD' ? 'GET' : $request->method();
        foreach ($this->routes as $route) {
            if ($route['method'] !== $matchMethod) {
                continue;
            }
            if (preg_match($route['regex'], $request->path(), $matches)) {
                $matchedRoute = $route;
                foreach ($matches as $k => $v) {
                    if (is_string($k)) {
                        $params[$k] = $v;
                    }
                }
                break;
            }
        }

        if ($matchedRoute === null) {
            $core = static fn (Request $req): Response => $req->wantsJson()
                ? Response::json(['error' => 'Not found'], 404)
                : Response::html(View::render('errors/404', ['title' => '404'], 'layouts/auth'), 404);
            $pipeline = array_reverse($this->globalMiddlewares);
            foreach ($pipeline as $mw) {
                $next = $core;
                $core = static fn (Request $req): Response => $mw($req, $next);
            }
            return $core($request);
        }

        $boundRequest = $request->withParams($params);
        $handler = $matchedRoute['handler'];

        $core = static function (Request $req) use ($handler): Response {
            if (is_array($handler)) {
                [$class, $method] = $handler;
                $instance = new $class();
                return $instance->$method($req);
            }
            return $handler($req);
        };

        $middlewares = array_merge($this->globalMiddlewares, $matchedRoute['middlewares']);
        foreach (array_reverse($middlewares) as $mw) {
            $next = $core;
            $core = static fn (Request $req): Response => $mw($req, $next);
        }

        return $core($boundRequest);
    }
}
