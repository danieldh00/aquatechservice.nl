<?php

namespace App\Providers;

use App\Domains\Cms\Http\RequireMfa;
use App\Domains\Monitor\UrgentLog;
use App\Domains\Settings\Settings;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\PageCache;
use App\Domains\Site\PageContent;
use App\Domains\Site\PageRenderer;
use Illuminate\Auth\Events\Login;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PageContent::class, DatabasePages::class);
        // Read once per request.
        $this->app->scoped(Settings::class);
    }

    public function boot(): void
    {
        PageRenderer::watch();
        Event::listen(MessageLogged::class, [UrgentLog::class, 'record']);
        Event::listen(Login::class, RequireMfa::remember(...));
        // Every change of the content, wherever it comes from.
        Event::listen(['eloquent.saved: App\Domains\Site\Models\*', 'eloquent.deleted: App\Domains\Site\Models\*'], static function (): void {
            PageCache::clear();
        });
    }
}
