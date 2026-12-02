<?php

declare(strict_types=1);

namespace SelfUpi\Core;

final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, params:array<int,string>, handler:callable|array, middleware:array<int,string>, name:?string}> */
    private array $routes = [];

    /** @var array<int, string> */
    private array $groupMiddleware = [];

    /** @var array<string, callable(Request, callable):Response> */
    private array $middleware = [];

    /** @var array<string, string> */
    private array $names = [];

    public function middleware(string $name, callable $handler): void
    {
        $this->middleware[$name] = $handler;
    }

    /**
     * @param array<int, string> $middleware
     */
    public function group(array $middleware, callable $register): void
    {
        $previous = $this->groupMiddleware;
        $this->groupMiddleware = array_merge($previous, $middleware);

        $register($this);

        $this->groupMiddleware = $previous;
    }

    /** @param callable|array{0:class-string,1:string} $handler */
    public function get(string $pattern, callable|array $handler, ?string $name = null): void
    {
        $this->add('GET', $pattern, $handler, $name);
    }

    /** @param callable|array{0:class-string,1:string} $handler */
    public function post(string $pattern, callable|array $handler, ?string $name = null): void
    {
        $this->add('POST', $pattern, $handler, $name);
    }

    /** @param callable|array{0:class-string,1:string} $handler */
    public function any(string $pattern, callable|array $handler, ?string $name = null): void
    {
        $this->add('*', $pattern, $handler, $name);
    }

    /** @param callable|array{0:class-string,1:string} $handler */
    private function add(string $method, string $pattern, callable|array $handler, ?string $name): void
    {
        $params = [];

        // The constraint may itself contain braces (quantifiers such as {12}),
        // so the inner pattern allows a balanced {n} / {n,m} group.
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::((?:[^{}]|\{\d+(?:,\d*)?\})+))?\}/',
            static function (array $matches) use (&$params): string {
                $params[] = $matches[1];

                return '(' . ($matches[2] ?? '[^/]+') . ')';
            },
            $pattern
        ) ?? $pattern;

        $this->routes[] = [
            'method' => $method,
            'pattern' => $pattern,
            'regex' => '#^' . $regex . '$#',
            'params' => $params,
            'handler' => $handler,
            'middleware' => $this->groupMiddleware,
            'name' => $name,
        ];

        if ($name !== null) {
            $this->names[$name] = $pattern;
        }
    }

    /** @param array<string, string|int> $parameters */
    public function url(string $name, array $parameters = []): string
    {
        $pattern = $this->names[$name] ?? '/';

        foreach ($parameters as $key => $value) {
            $pattern = preg_replace(
                '/\{' . preg_quote((string) $key, '/') . '(?::(?:[^{}]|\{\d+(?:,\d*)?\})+)?\}/',
                rawurlencode((string) $value),
                $pattern
            ) ?? $pattern;
        }

        return $pattern;
    }

    public function dispatch(Request $request): Response
    {
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }

            if ($route['method'] !== '*' && $route['method'] !== $request->method) {
                // HEAD is served by GET handlers.
                if (!($request->method === 'HEAD' && $route['method'] === 'GET')) {
                    $allowedMethods[] = $route['method'];

                    continue;
                }
            }

            array_shift($matches);
            $arguments = [];

            foreach ($route['params'] as $index => $paramName) {
                $arguments[$paramName] = $matches[$index] ?? null;
            }

            return $this->runWithMiddleware($route, $request, $arguments);
        }

        if ($allowedMethods !== []) {
            return Response::apiError('method_not_allowed', 'This endpoint does not accept ' . $request->method . '.', 405)
                ->withHeader('Allow', implode(', ', array_unique($allowedMethods)));
        }

        throw new HttpException(404, 'Page not found.');
    }

    /**
     * @param array{handler:callable|array, middleware:array<int,string>} $route
     * @param array<string, string|null> $arguments
     */
    private function runWithMiddleware(array $route, Request $request, array $arguments): Response
    {
        $runHandler = function (Request $request) use ($route, $arguments): Response {
            $handler = $route['handler'];

            if (is_array($handler)) {
                [$class, $method] = $handler;
                $instance = new $class();
                $result = $instance->$method($request, ...array_values($arguments));
            } else {
                $result = $handler($request, ...array_values($arguments));
            }

            if (!$result instanceof Response) {
                throw new \LogicException('Route handler must return a Response.');
            }

            return $result;
        };

        $pipeline = $runHandler;

        foreach (array_reverse($route['middleware']) as $name) {
            if (!isset($this->middleware[$name])) {
                throw new \LogicException('Unknown middleware: ' . $name);
            }

            $current = $this->middleware[$name];
            $next = $pipeline;
            $pipeline = static fn (Request $request): Response => $current($request, $next);
        }

        return $pipeline($request);
    }
}
