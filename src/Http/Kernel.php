<?php

declare(strict_types=1);

namespace SelfUpi\Http;

use SelfUpi\Core\App;
use SelfUpi\Core\Auth;
use SelfUpi\Core\Config;
use SelfUpi\Core\Csrf;
use SelfUpi\Core\HttpException;
use SelfUpi\Core\Logger;
use SelfUpi\Core\RateLimiter;
use SelfUpi\Core\Request;
use SelfUpi\Core\Response;
use SelfUpi\Core\Router;
use SelfUpi\Core\Session;
use SelfUpi\Core\ValidationException;
use SelfUpi\Core\View;

final class Kernel
{
    public static function router(): Router
    {
        $router = new Router();

        self::registerMiddleware($router);

        $routes = require App::root() . '/src/Http/routes.php';
        $routes($router);

        return $router;
    }

    public static function handle(Request $request): Response
    {
        try {
            return self::router()->dispatch($request);
        } catch (ValidationException $e) {
            return self::renderError($request, $e->statusCode(), $e->errorCode(), $e->getMessage(), $e->errors());
        } catch (HttpException $e) {
            return self::renderError($request, $e->statusCode(), $e->errorCode(), $e->getMessage(), $e->extra()['errors'] ?? []);
        } catch (\Throwable $e) {
            Logger::error('Unhandled exception', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            if (Config::bool('app.debug')) {
                return Response::text(
                    $e->getMessage() . "\n\n" . $e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString(),
                    500
                );
            }

            return self::renderError($request, 500, 'server_error', 'Something went wrong on our side.');
        }
    }

    /** @param array<string, string> $errors */
    private static function renderError(Request $request, int $status, string $code, string $message, array $errors = []): Response
    {
        if ($request->wantsJson()) {
            return Response::apiError($code, $message, $status, $errors === [] ? [] : ['errors' => $errors]);
        }

        if ($errors !== [] && $status === 400) {
            Session::flashErrors($errors);
            Session::flash('error', $message);

            return Response::redirect((string) ($request->header('referer') ?? '/'));
        }

        $html = View::page('errors.generic', [
            'title' => 'Error ' . $status,
            'status' => $status,
            'message' => $message,
            'authUser' => Auth::user(),
            'flash' => [],
            'errors' => [],
            'old' => [],
        ], 'layouts.public');

        return Response::html($html, $status);
    }

    private static function registerMiddleware(Router $router): void
    {
        $router->middleware('session', static function (Request $request, callable $next): Response {
            Session::start($request->isSecure());

            return $next($request);
        });

        $router->middleware('csrf', static function (Request $request, callable $next): Response {
            Session::start($request->isSecure());

            if (in_array($request->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !Csrf::check($request)) {
                throw new HttpException(419, 'Your session expired. Please try again.', 'csrf_mismatch');
            }

            return $next($request);
        });

        $router->middleware('auth', static function (Request $request, callable $next): Response {
            Session::start($request->isSecure());

            if (!Auth::check()) {
                if ($request->wantsJson()) {
                    throw new HttpException(401, 'Please sign in.', 'unauthenticated');
                }

                Session::flash('error', 'Please sign in to continue.');

                return Response::redirect('/login');
            }

            return $next($request);
        });

        $router->middleware('admin', static function (Request $request, callable $next): Response {
            Session::start($request->isSecure());

            if (!Auth::check()) {
                return Response::redirect('/login');
            }

            if (!Auth::isAdmin()) {
                throw new HttpException(403, 'Admins only.', 'forbidden');
            }

            return $next($request);
        });

        $router->middleware('api', static function (Request $request, callable $next): Response {
            $key = (string) $request->header('x-api-key', '');
            $bucket = 'api:' . ($key !== '' ? substr(hash('sha256', $key), 0, 32) : $request->ip);

            if (!RateLimiter::hit($bucket, Config::int('limits.api_per_minute', 60), 60)) {
                throw new HttpException(429, 'Rate limit exceeded. Slow down.', 'rate_limited');
            }

            $response = $next($request);

            return $response
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('Access-Control-Allow-Origin', '*');
        });
    }
}
