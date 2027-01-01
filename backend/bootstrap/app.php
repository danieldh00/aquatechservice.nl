<?php

use App\Domains\Clarity\UpdateCommand as ClarityUpdateCommand;
use App\Domains\Cms\Http\CmsPage;
use App\Domains\Cms\MakeUserCommand;
use App\Domains\Contact\HubCommand;
use App\Domains\Contact\MailCommand;
use App\Domains\SearchConsole\UpdateCommand;
use App\Domains\Settings\Settings;
use App\Domains\Site\PageCache;
use App\Domains\Transfer\ContactExportCommand;
use App\Domains\Transfer\TransferCommand;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RemoveTrailingSlash;
use App\Http\Middleware\ScriptPolicy;
use App\Support\PruneCacheCommand;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: static function (): void {
            // The public site has no session and no cookies, so that every page can come from the cache.
            Route::middleware([PageCache::class, HandleInertiaRequests::class])->group(__DIR__.'/../routes/site.php');
            // AuthenticateSession ends the other sessions of a user whose password changes.
            Route::middleware(['web', AuthenticateSession::class, CmsPage::class])->group(__DIR__.'/../routes/cms.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RemoveTrailingSlash::class);
        $middleware->append(ScriptPolicy::class);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
        $middleware->web(append: [HandleInertiaRequests::class]);
    })
    ->withCommands([MakeUserCommand::class, UpdateCommand::class, ClarityUpdateCommand::class, PruneCacheCommand::class, HubCommand::class, MailCommand::class, TransferCommand::class, ContactExportCommand::class])
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Never in the session, as passwords.
        $exceptions->dontFlash([Settings::AI_KEY, 'token', 'code', 'own_password']);
        // Saving a form of the admin after the session ended: the form stays on the screen (frontend/src/cms/signed-out.ts), instead of
        // the login page in its place, without what was typed.
        $exceptions->render(static fn (AuthenticationException $exception, Request $request): ?JsonResponse => $request->headers->has('X-Inertia') && ! $request->isMethodSafe() && ! $request->is('logout')
            ? new JsonResponse(['message' => 'Je bent uitgelogd.'], 401)
            : null);
        // A form that stood open longer than the session: back to it instead of an error page.
        $exceptions->respond(static fn (Response $response): Response => $response->getStatusCode() === 419
            ? back()->withErrors(['session' => 'Je sessie was verlopen. Probeer het nog eens.'])
            : $response);
    })->create();
