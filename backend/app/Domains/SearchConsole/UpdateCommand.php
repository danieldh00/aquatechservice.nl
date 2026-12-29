<?php

namespace App\Domains\SearchConsole;

use App\Domains\Site\PageContent;
use App\Domains\Site\SitemapController;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Runs every fifteen minutes in the app container (ops/docker/app/entrypoint.sh). Mostly there is nothing to do. */
#[Signature('search-console:bijwerken')]
#[Description('Submits a changed sitemap to Google and asks which pages are in the index')]
final class UpdateCommand extends Command
{
    private const string SITEMAP = SitemapController::ORIGIN.'/sitemap.xml';

    public function handle(SearchConsoleApi $google, PageContent $content, SearchFigures $figures, IndexStatus $index): int
    {
        $app = config('app.url');
        $isReal = in_array(parse_url(is_string($app) ? $app : '', PHP_URL_HOST), (array) config('site.hosts'), true);
        if (! $isReal || $google->site() === '') {
            $this->line('Niets te doen: geen koppeling, of niet de echte site.');

            return self::SUCCESS;
        }

        $result = self::SUCCESS;
        try {
            // Google reads a known sitemap again by itself, so only when pages came or went.
            $version = hash('xxh128', $google->site()."\n".implode("\n", $content->sitemapPaths()));
            if (Cache::get('search-console.sitemap') !== $version) {
                $google->submit(self::SITEMAP);
                Cache::forever('search-console.sitemap', $version);
                $figures->forget();
                $this->info('Sitemap ingediend.');
            }
        } catch (SearchConsoleFailed $failed) {
            $this->error($failed->getMessage());
            $result = self::FAILURE;
        }

        try {
            // Every round has at least one answer or fails, so this ends.
            while ($index->next() > 0);
        } catch (SearchConsoleFailed $failed) {
            $this->error($failed->getMessage());
            $result = self::FAILURE;
        }

        return $result;
    }
}
