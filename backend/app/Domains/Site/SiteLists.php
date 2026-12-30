<?php

namespace App\Domains\Site;

use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\Review;
use App\Domains\Site\Models\Service;
use App\Domains\Site\Models\Step;
use Illuminate\Database\Eloquent\Builder;

/** The lists that several pages show, from the tables. */
final class SiteLists
{
    /** @return list<array{path: string, image: string, title: string}> */
    public static function services(): array
    {
        return self::tiles(Service::query(), 'diensten');
    }

    /** @return list<array{path: string, image: string, title: string}> */
    public static function projects(): array
    {
        return self::tiles(Project::query(), 'project');
    }

    /** @return list<array{text: string, author: string}> */
    public static function reviews(): array
    {
        return array_values(Review::query()->orderBy('id')->get()
            ->map(static fn (Review $review): array => ['text' => $review->text, 'author' => $review->name])->all());
    }

    /** @return list<array{title: string, text: string}> */
    public static function steps(): array
    {
        return array_values(Step::query()->orderBy('number')->orderBy('id')->get()
            ->map(static fn (Step $step): array => ['title' => $step->title, 'text' => $step->description ?? ''])->all());
    }

    /** @return list<array{path: string, title: string, text: string}> The location pages, as the sitemap shows them. */
    public static function locations(): array
    {
        return array_values(self::locationPages()->get(['name', 'title', 'title2'])->map(static fn (Page $location): array => [
            'path' => '/hvtberegening/'.rawurlencode(self::locationSlug($location)),
            'title' => $location->title ?? $location->name,
            'text' => $location->title2 ?? '',
        ])->all());
    }

    /** @return Builder<Page> */
    public static function locationPages(): Builder
    {
        return Page::query()->whereRaw('(starts_with(name, ?) OR on_sitemap)', [Page::LOCATION])->orderBy('id');
    }

    public static function locationSlug(Page $page): string
    {
        // Some names have a dash instead of "_", or nothing in front.
        return preg_replace('~^hvtberegening[_-]~', '', $page->name) ?? $page->name;
    }

    /** An image column holds the path inside /storage/. */
    public static function image(?string $path): string
    {
        return $path === null || $path === '' ? '' : "/storage/{$path}";
    }

    /**
     * @param  Builder<Service>|Builder<Project>  $query
     * @return list<array{path: string, image: string, title: string}>
     */
    private static function tiles(Builder $query, string $folder): array
    {
        return array_values($query->orderBy('id')->get(['slug', 'title', 'image'])
            ->map(static fn (Service|Project $item): array => [
                'path' => "/{$folder}/{$item->slug}",
                'image' => self::image($item->image),
                'title' => $item->title,
            ])->all());
    }
}
