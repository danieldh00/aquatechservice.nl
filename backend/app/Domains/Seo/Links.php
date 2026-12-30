<?php

namespace App\Domains\Seo;

use App\Domains\Site\DatabasePages;
use App\Domains\Site\SitemapController;
use Illuminate\Http\Request;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Uri\WhatWg\Url;

/** Finds out where a link in a text leads, without a request: through the routes, the content and the files of the site. */
final class Links
{
    /** @var array<string, array{state: 'ok'|'broken'|'redirect', to: string, key: string|null}> */
    private array $known = [];

    public function __construct(private readonly DatabasePages $site, private readonly SiteFiles $files) {}

    /**
     * Null for a link that does not go to a page or file of this site.
     *
     * @param  string  $from  Address of the page with the link
     * @return array{state: 'ok'|'broken'|'redirect', to: string, key: string|null} `to` is the address, `key` that of the ContentPage
     */
    public function target(string $href, string $from): ?array
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#')) {
            return null;
        }
        $base = Url::parse(SitemapController::ORIGIN.implode('/', array_map(rawurlencode(...), explode('/', $from))));
        $url = Url::parse($href, $base);
        if ($url === null) {
            return ['state' => 'broken', 'to' => $href, 'key' => null];
        }
        if (! in_array($url->getScheme(), ['http', 'https'], true) || ! in_array($url->getAsciiHost(), (array) config('site.hosts'), true)) {
            return null;
        }

        return $this->known[$url->getPath()] ??= $this->look($url->getPath());
    }

    /** @return array{state: 'ok'|'broken'|'redirect', to: string, key: string|null} */
    private function look(string $address): array
    {
        $path = trim(rawurldecode($address), '/');
        $to = "/{$path}";
        if (preg_match('~^(css|img|pdf|storage)/~', $path) === 1) {
            return ['state' => $this->files->size($path) === null ? 'broken' : 'ok', 'to' => $to, 'key' => null];
        }

        try {
            $route = Route::getRoutes()->match(Request::create('/'.implode('/', array_map(rawurlencode(...), explode('/', $path)))));
        } catch (HttpException) {
            return ['state' => 'broken', 'to' => $to, 'key' => null];
        }
        $destination = $route->defaults['destination'] ?? null;
        if (ltrim($route->getActionName(), '\\') === RedirectController::class && is_string($destination)) {
            return ['state' => 'redirect', 'to' => $destination, 'key' => null];
        }

        $item = $this->site->item($path);
        // These addresses answer only for content that is there; an unknown old location goes to the homepage.
        // An old address that does have a page is fine: visitors get the new one, see OldLinks.
        if ($item === null && preg_match('~^(diensten|project|(hvt)?beregening)/~', $path) === 1) {
            return ['state' => 'broken', 'to' => $to, 'key' => null];
        }

        return ['state' => 'ok', 'to' => $to, 'key' => $item === null ? null : ContentPages::key($item)];
    }
}
