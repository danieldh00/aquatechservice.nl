<?php

namespace App\Providers;

use App\Domains\Site\DatabasePages;
use App\Domains\Site\PageContent;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PageContent::class, DatabasePages::class);
    }
}
