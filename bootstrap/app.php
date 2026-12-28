<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\IsolateVerificationHost::class);
        $middleware->web(append: [
            \App\Http\Middleware\EnsureUtf8Encoding::class,
            \App\Http\Middleware\TrackUserPresence::class,
            \App\Http\Middleware\ResolveProgramWorkspace::class,
        ]);
        $middleware->alias([
            'campus.context' => \App\Http\Middleware\ResolveCampusContext::class,
            'campus.access' => \App\Http\Middleware\EnsureCampusAccess::class,
            'permission' => \App\Http\Middleware\EnsurePermission::class,
            'active.user' => \App\Http\Middleware\TrackUserPresence::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || ($request->is('settings/idrive-test/*') && $request->expectsJson())
                || ($request->is('settings/database-backups/storage-sync/*', 'settings/database-backups/storage-cleanup/*', 'settings/database-backups/storage-usage') && $request->expectsJson())
                || ($request->is('wmi/register/*/student-lookup','wmi/register/*/receipt-check') && $request->expectsJson())
                || ($request->is('student-discipline', 'student-discipline/*', 'attendance', 'attendance/*') && $request->expectsJson())
                || ($request->is('wmi-management/*') && $request->expectsJson())
                || ($request->is('student-reentry', 'student-reentry/*') && $request->expectsJson())
                || ($request->is('program-workspace/*', 'gep', 'gep/*') && $request->expectsJson())
                || $request->is('hrm/staff-management/address-options')
                || ($request->is('login/passkey', 'login/passkey/*', 'profile/passkeys', 'profile/passkeys/*') && $request->expectsJson())
                || ($request->is('photo-editor', 'photo-editor/*', 'photos/size', 'hrm/staff-management/photo/*', 'settings/users/photo/*', 'profile/photo/*') && $request->expectsJson())
                || ($request->is('student-graduations/*', 'reports/g12-certificate-wis/settings', 'academic-years/*') && $request->expectsJson())
                || ($request->is('g9-national-exams', 'g9-national-exams/*', 'g12-national-exams', 'g12-national-exams/*', 'families/*', 'status/*', 'summer-school/*', 'student-enrollments/*', 'students/photo-imports', 'students/photo-imports/*', 'student-documents*', 'students/skipping-grade', 'students/skipping-grade/*', 'students/western-scholarship', 'students/western-scholarship/*', 'student-enrollment-workflows/*', 'communication/chat', 'communication/chat/*', 'push/*') && $request->expectsJson()),
        );

        $exceptions->render(function (TokenMismatchException $exception, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session expired. Please refresh and try again.',
                ], 419);
            }

            return redirect()
                ->route('login')
                ->withErrors(['login' => 'Your session expired. Please sign in again.']);
        });
    })->create();
