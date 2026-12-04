<?php

use App\Exceptions\AppError;
use App\Http\Middleware\RequireRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Use in routes as:  ->middleware('role:super_admin')
        $middleware->alias(['role' => RequireRole::class]);

        // The API is protected against cross-site requests by ApiRules (JSON only) and the
        // SameSite login cookie, so Laravel's form token is not used for /api.
        $middleware->validateCsrfTokens(except: ['api/*', 'deploy/migrate']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Any unexpected error on /api is answered as JSON { "error": "..." }, never as an HTML page.
        // (AppError — messages meant for the user — answers for itself, see app/Exceptions/AppError.php.)
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || $e instanceof AppError) {
                return null;
            }
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            $message = match (true) {
                $status === 404 => 'Not found.',
                $status === 413 => 'File is too large.',
                config('app.debug') => $e->getMessage(),          // full message only while developing
                default => 'Something went wrong. Please try again.',
            };
            return response()->json(['error' => $message], $status);
        });
    })->create();
