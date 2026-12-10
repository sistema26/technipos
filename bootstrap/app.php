<?php

use App\Domain\Inventory\Exceptions\InsufficientStockException;
use App\Domain\Users\Services\UserContextResolver;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_AWS_ELB,
        );

        $middleware->statefulApi();

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : route('login'));

        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            if ($user instanceof User) {
                return app(UserContextResolver::class)->resolveLoginRedirect($user);
            }

            return '/dashboard';
        });

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );

        $exceptions->render(function (InsufficientStockException $e, Request $request) {
            if ($request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'stock' => [$e->getMessage()],
                    ],
                    'stock' => $e->toArray(),
                ], 422);
            }

            return redirect()
                ->back()
                ->withErrors(['stock' => $e->getMessage()])
                ->with('error', $e->getMessage());
        });

        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'domain' => [$e->getMessage()],
                    ],
                ], 422);
            }

            return redirect()
                ->back()
                ->withErrors(['domain' => $e->getMessage()])
                ->with('error', $e->getMessage());
        });
    })->create();
