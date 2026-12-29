<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\Http\CmsPage;
use App\Domains\Cms\Http\RequireMfa;
use App\Domains\Cms\MicrosoftLogin;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Tests\TestCase;

/** A new address of the admin cannot be forgotten. */
final class EveryRouteTest extends TestCase
{
    private const array SIGNING_IN = ['login', 'login/code', 'login/microsoft'];

    private const array WITHOUT_MFA = ['logout', 'profiel', 'profiel/mfa', 'profiel/mfa/bevestigen', 'profiel/mfa/codes', 'profiel/microsoft'];

    public function test_every_address_of_the_admin_needs_a_login_mfa_and_a_token(): void
    {
        // Makes the groups of middleware.
        $this->app->make(Kernel::class);
        $router = $this->app->make(Router::class);
        $public = [...self::SIGNING_IN, ltrim(MicrosoftLogin::CALLBACK, '/')];
        $routes = array_filter($router->getRoutes()->getRoutes(), static fn (Route $route): bool => in_array(CmsPage::class, $route->gatherMiddleware(), true)
            && ! in_array($route->uri(), $public, true));
        $this->assertGreaterThan(80, count($routes));
        foreach ($routes as $route) {
            $middleware = $router->gatherRouteMiddleware($route);
            $this->assertContains(Authenticate::class, $middleware, $route->uri());
            $this->assertContains(PreventRequestForgery::class, $middleware, $route->uri());
            $this->assertContains(RequireMfa::class.(in_array($route->uri(), self::WITHOUT_MFA, true) ? ':setup' : ''), $middleware, $route->uri());
        }
    }
}
