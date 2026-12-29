<?php

namespace App\Providers;

use App\Domains\Site\DatabasePages;
use App\Domains\Site\PageCache;
use App\Domains\Site\PageContent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PageContent::class, DatabasePages::class);
    }

    public function boot(): void
    {
        // Every change of the content, wherever it comes from.
        Event::listen(['eloquent.saved: App\Domains\Site\Models\*', 'eloquent.deleted: App\Domains\Site\Models\*'], static function (): void {
            PageCache::clear();
        });
    }
}
