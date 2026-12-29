<?php

namespace App\Domains\Site;

use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use App\Domains\Site\Models\Review;
use App\Domains\Site\Models\Service;
use App\Domains\Site\Models\ServicePhoto;
use App\Domains\Site\Models\Step;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Builds the public pages from the tables, the way the templates of the old site did. */
final readonly class DatabasePages implements PageContent
{
    /** Pages with an address of their own and the name of their row in `pages`. */
    public const array FIXED = [
        '' => 'home',
        'over-ons' => 'about',
        'diensten' => 'services',
        'projecten' => 'projects',
        'levering-producten' => 'delivery_products',
        'contact' => 'contact',
        'offerte-aanvragen' => 'quotation',
        'sitemap' => 'sitemap',
    ];

    public const string THANKS = 'bedankt/voor/het/indienen/van/het/contactformulier';

    public const string DEFAULT_TITLE = 'AquaTech Service | Home';

    /** How many location pages the footer links to. */
    private const int FOOTER_LOCATIONS = 5;

    public function find(string $path): ?SitePage
    {
        if ($path === self::THANKS) {
            return $this->page('ThanksPage', [], ['title' => self::DEFAULT_TITLE]);
        }
        $item = $this->item($path);

        return match (true) {
            $item instanceof Service => $this->service($item),
            $item instanceof Project => $this->project($item),
            $item instanceof Page => isset(self::FIXED[$path]) ? $this->fixed($path, $item) : $this->location($item),
            default => null,
        };
    }

    /** The row whose content an address shows; null when there is none. */
    public function item(string $path): Page|Service|Project|null
    {
        // PostgreSQL refuses text with this character.
        if (str_contains($path, "\0")) {
            return null;
        }
        if (isset(self::FIXED[$path])) {
            return Page::query()->where('name', self::FIXED[$path])->firstOrFail();
        }

        [$kind, $slug] = [...explode('/', $path, 2), ''];

        return match ($kind) {
            'diensten' => $this->bySlug(Service::query(), $slug)->first(),
            'project' => $this->bySlug(Project::query(), $slug)->first(),
            'hvtberegening' => $this->byPartOfName($slug),
            default => null,
        };
    }

    /**
     * The address of every location page, and the row that it shows. That can be another page: see byPartOfName().
     *
     * @return list<array{id: int, path: string, shows: int}>
     */
    public function locationAddresses(): array
    {
        return array_values($this->locations()->get(['id', 'name'])->map(fn (Page $page): array => [
            'id' => $page->id,
            'path' => $this->locationPath($page),
            'shows' => $this->byPartOfName($this->locationSlug($page))->id ?? $page->id,
        ])->all());
    }

    public function sitemapPaths(): array
    {
        return [
            // The order of the old sitemap, with the addresses that only redirect.
            ...['', '/login', '/over-ons', '/diensten', '/projecten', '/levering-producten', '/levering/producten'],
            ...['/contact', '/offerte-aanvragen', '/quotation', '/sitemap', '/'.self::THANKS],
            ...Service::query()->orderBy('id')->get(['slug'])->map(static fn (Service $service): string => "/diensten/{$service->slug}"),
            // Without capitals, as in the old sitemap; the links on the site do have them.
            ...$this->locations()->get(['name'])->map(fn (Page $page): string => mb_strtolower($this->locationPath($page))),
            ...Project::query()->orderBy('id')->get(['slug'])->map(static fn (Project $project): string => "/project/{$project->slug}"),
        ];
    }

    private function fixed(string $path, Page $page): SitePage
    {
        $banner = $this->banner($page->title, $page->image1);
        $intro = $this->intro(e($page->title2), $page->text1);

        return match ($path) {
            '' => $this->page('HomePage', [
                ...$this->landing($page, $page),
                'projects' => $this->tiles(Project::query(), 'project'),
            ], $this->pageSeo($page)),
            'over-ons' => $this->page('AboutPage', [
                ...$banner,
                'about' => [
                    'subtitle' => $page->title2 ?? '',
                    'title' => $page->title3 ?? '',
                    'text' => RichHtml::inParagraph($page->text1 ?? ''),
                    'image' => $this->image($page->image2),
                ],
                ...$this->intro($page->text2 ?? '', $page->text3),
                'image' => $this->image($page->image3),
            ], $this->pageSeo($page)),
            'diensten' => $this->page('ServicesPage', [
                ...$banner,
                ...$intro,
                'services' => $this->tiles(Service::query(), 'diensten'),
                'steps' => $this->steps(),
            ], $this->pageSeo($page)),
            'projecten' => $this->page('ProjectsPage', [
                ...$banner,
                ...$intro,
                'projects' => $this->tiles(Project::query(), 'project'),
            ], $this->pageSeo($page)),
            'levering-producten' => $this->page('ProductsPage', [
                ...$banner,
                ...$intro,
                'blocksTitle' => $page->text2 ?? '',
                'blocks' => $this->blocks([$page->image1, $page->text3], [$page->image2, $page->text4], [$page->image3, $page->text5]),
            ], $this->pageSeo($page)),
            'sitemap' => $this->page('SitemapPage', [
                ...$banner,
                'pages' => $this->locations()->get(['name', 'title', 'title2'])->map(fn (Page $location): array => [
                    'path' => '/hvtberegening/'.rawurlencode($this->locationSlug($location)),
                    'title' => $location->title ?? '',
                    'text' => $location->title2 ?? '',
                ])->all(),
            ], $this->pageSeo($page)),
            default => $this->page('ContactPage', [
                ...$banner,
                ...$this->intro($page->text2 ?? '', $page->text3),
                'details' => [
                    'address' => RichHtml::block($page->text4 ?? ''),
                    'contact' => RichHtml::block($page->text5 ?? ''),
                    'openingHours' => RichHtml::block($page->text6 ?? ''),
                ],
                'formTitle' => $path === 'contact' ? 'Vul het contacformulier in' : 'Vul het offerte aanvraag formulier in',
            ], $this->pageSeo($page)),
        };
    }

    private function service(Service $service): SitePage
    {
        // The old site never showed the author of a service, although its CMS had the field.
        return $this->page('ServicePage', [
            ...$this->banner($service->title, $service->image),
            ...$this->intro(e($service->intro), $service->text1),
            'photos' => $service->photos->map(fn (ServicePhoto $photo): string => $this->image($photo->image))->all(),
            'blocksTitle' => $service->text2 ?? '',
            'blocks' => $this->blocks(
                [$service->image2, $service->text3],
                [$service->image3, $service->text4],
                [$service->image4, $service->text5],
            ),
        ], $this->seo($service->title, $service->meta_description, $service->meta_keywords, null));
    }

    private function project(Project $project): SitePage
    {
        return $this->page('ProjectPage', [
            ...$this->banner($project->title, $project->image),
            ...$this->intro(e($project->intro), $project->text1),
            'photos' => $project->photos->map(fn (ProjectPhoto $photo): array => $this->block($photo->image, $photo->text))->all(),
        ], $this->seo($project->title, $project->meta_description, $project->meta_keywords, $project->meta_author));
    }

    /**
     * The old site searched for a page with the last part of the address somewhere in its name, and took the first.
     * Search engines know addresses that only work because of that (/hvtberegening/maarsbergen), so this does the same:
     * capitals and accents do not matter, and % and _ stand for any text and any character.
     *
     * Unlike the old site, a location page with exactly this name goes first: /hvtberegening/doorn showed Apeldoorn.
     */
    private function byPartOfName(string $slug): ?Page
    {
        return Page::query()
            ->whereRaw("lower(unaccent(name)) LIKE lower(unaccent(?)) ESCAPE ''", ['%'.rtrim($slug).'%'])
            ->orderByRaw('lower(unaccent(name)) = lower(unaccent(?)) DESC', [Page::LOCATION.rtrim($slug)])
            ->orderBy('id')
            ->first();
    }

    private function location(Page $page): SitePage
    {
        $home = Page::query()->where('name', Page::HOME)->firstOrFail();

        return $this->page('LocationPage', $this->landing($page, $home), $this->pageSeo($page));
    }

    /**
     * The homepage and the location pages: texts of their own, images of the homepage.
     *
     * @return array<string, mixed>
     */
    private function landing(Page $page, Page $home): array
    {
        return [
            'hero' => [
                'title' => $page->title ?? '',
                'text' => RichHtml::inParagraph($page->text1 ?? ''),
                'image' => $this->image($home->image1),
                'slides' => array_map($this->image(...), [$home->image2, $home->image3, $home->image4]),
            ],
            ...$this->intro(e($page->title2), $page->text2),
            'between' => [
                'title' => $page->title3 ?? '',
                'text' => RichHtml::block(trim($page->text3 ?? '')),
                'image' => $this->image($home->image5),
            ],
            'specialities' => [
                'title' => 'Waar wij gespecialiseerd in zijn',
                'text' => RichHtml::block(trim($page->text4 ?? '')),
            ],
            'services' => $this->tiles(Service::query(), 'diensten'),
            'reviews' => Review::query()->orderBy('id')->get()
                ->map(static fn (Review $review): array => ['text' => $review->text, 'author' => $review->name])->all(),
            'steps' => $this->steps(),
        ];
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array{title: string, description?: string|null, keywords?: string|null, author?: string|null}  $seo
     */
    private function page(string $component, array $props, array $seo): SitePage
    {
        return new SitePage(
            $component,
            $props,
            ['description' => null, 'keywords' => null, 'author' => null, ...$seo],
            [
                'services' => array_values(Service::query()->orderBy('id')->get(['slug', 'title'])
                    ->map(static fn (Service $service): array => ['path' => "/diensten/{$service->slug}", 'label' => $service->title])
                    ->all()),
                'locations' => array_values($this->locations()->limit(self::FOOTER_LOCATIONS)->get(['name', 'title'])
                    ->map(fn (Page $page): array => ['path' => $this->locationPath($page), 'label' => $page->title ?? ''])
                    ->all()),
            ],
        );
    }

    /** @return array{title: string, description: string|null, keywords: string|null, author: string|null} */
    private function pageSeo(Page $page): array
    {
        return $this->seo($page->meta_title, $page->meta_description, $page->meta_keywords, $page->meta_author);
    }

    /** @return array{title: string, description: string|null, keywords: string|null, author: string|null} */
    private function seo(?string $title, ?string $description, ?string $keywords, ?string $author): array
    {
        return ['title' => $title ?? self::DEFAULT_TITLE, 'description' => $description, 'keywords' => $keywords, 'author' => $author];
    }

    /** @return array{banner: array{title: string, image: string}} */
    private function banner(?string $title, ?string $image): array
    {
        return ['banner' => ['title' => $title ?? '', 'image' => $this->image($image)]];
    }

    /**
     * @param  string  $title  HTML
     * @return array{intro: array{title: string, text: RichHtml}}
     */
    private function intro(string $title, ?string $text): array
    {
        return ['intro' => ['title' => $title, 'text' => RichHtml::inParagraph($text ?? '')]];
    }

    /**
     * @param  array{string|null, string|null}  ...$blocks
     * @return list<array{image: string, text: RichHtml}>
     */
    private function blocks(array ...$blocks): array
    {
        return array_map(fn (array $block): array => $this->block(...$block), array_values($blocks));
    }

    /** @return array{image: string, text: RichHtml} */
    private function block(?string $image, ?string $text): array
    {
        return ['image' => $this->image($image), 'text' => RichHtml::inParagraph($text ?? '')];
    }

    /**
     * @param  Builder<Service>|Builder<Project>  $query
     * @return list<array{path: string, image: string, title: string}>
     */
    private function tiles(Builder $query, string $folder): array
    {
        return array_values($query->orderBy('id')->get(['slug', 'title', 'image'])
            ->map(fn (Service|Project $item): array => [
                'path' => "/{$folder}/{$item->slug}",
                'image' => $this->image($item->image),
                'title' => $item->title,
            ])->all());
    }

    /** @return list<array{title: string, text: string}> */
    private function steps(): array
    {
        return array_values(Step::query()->orderBy('number')->orderBy('id')->get()
            ->map(static fn (Step $step): array => ['title' => $step->title, 'text' => $step->description ?? ''])->all());
    }

    /** @return Builder<Page> */
    private function locations(): Builder
    {
        return Page::query()->whereRaw('starts_with(name, ?)', [Page::LOCATION])->orderBy('id');
    }

    private function locationPath(Page $page): string
    {
        return '/hvtberegening/'.$this->locationSlug($page);
    }

    private function locationSlug(Page $page): string
    {
        return substr($page->name, strlen(Page::LOCATION));
    }

    /** An image column holds the path inside /storage/. */
    private function image(?string $path): string
    {
        return $path === null ? '' : "/storage/{$path}";
    }

    /**
     * Capitals and accents in an address do not matter, as on the old site.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private function bySlug(Builder $query, string $slug): Builder
    {
        return $query->whereRaw('lower(unaccent(slug)) = lower(unaccent(?))', [rtrim($slug)]);
    }
}
