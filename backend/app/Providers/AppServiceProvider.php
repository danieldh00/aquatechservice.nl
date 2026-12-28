<?php

namespace App\Providers;

use App\Domains\Site\Captured\CapturedPageReader;
use App\Domains\Site\Captured\CapturedPages;
use App\Domains\Site\PageContent;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PageContent::class, static fn (): PageContent => new CapturedPages(
            config()->string('site.captured_path'),
            new CapturedPageReader,
        ));
    }
}
