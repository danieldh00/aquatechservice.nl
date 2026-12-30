<?php

namespace App\Domains\Site;

use App\Domains\Builder\BuiltPage;
use App\Domains\Builder\PageLayout;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use App\Domains\Site\Models\Service;
use App\Domains\Site\Models\ServicePhoto;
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

    /** Names of rows that prove to Google who owns the site start with this. */
    public const string NO_PAGE = 'google-site-verification';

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
        $page = match (true) {
            $item instanceof Service => $this->service($item),
            $item instanceof Project => $this->project($item),
            // Any other way to write the address of a location page only redirects, see movedTo().
            $item instanceof Page && $this->address($item) === "/{$path}" => $this->builtOr(isset(self::FIXED[$path]) ? $this->fixed($path, $item) : $this->location($item), $item),
            default => null,
        };

        return $page === null ? null : (new OldLinks($this))->replace($page);
    }

    /** The address of the page that somebody means with an old address or another spelling; null when there is none. */
    public function movedTo(string $path): ?string
    {
        $item = preg_match('~^(?:'.LocationAddress::OLD_FOLDER.'|'.LocationAddress::FOLDER.')/~', $path) === 1 ? $this->item($path) : null;
        $address = $item instanceof Page ? $this->address($item) : null;

        return $address === "/{$path}" ? null : $address;
    }

    /** What visitors get of this page at its own address, also when it is still a draft. */
    public function of(Page $page): SitePage
    {
        $path = array_search($page->name, self::FIXED, true);

        return (new OldLinks($this))->replace($this->builtOr(is_string($path) ? $this->fixed($path, $page) : $this->location($page), $page));
    }

    /** The row whose content an address shows; null when there is none. */
    public function item(string $path): Page|Service|Project|null
    {
        // PostgreSQL refuses these.
        if (str_contains($path, "\0") || ! mb_check_encoding($path, 'UTF-8')) {
            return null;
        }
        if (isset(self::FIXED[$path])) {
            return Page::query()->where('name', self::FIXED[$path])->firstOrFail();
        }

        [$kind, $slug] = [...explode('/', $path, 2), ''];

        return match ($kind) {
            'diensten' => $this->bySlug(Service::query(), $slug)->first(),
            'project' => $this->bySlug(Project::query(), $slug)->first(),
            LocationAddress::FOLDER => $this->bySpelling($slug),
            LocationAddress::OLD_FOLDER => $this->byPartOfName($slug),
            default => null,
        };
    }

    /**
     * The address of every location page, and the row that it shows. That is another page when two names make one address.
     *
     * @return list<array{id: int, path: string, shows: int}>
     */
    public function locationAddresses(): array
    {
        $shown = $this->bySlugs();

        return array_values(SiteLists::locationPages()->get(['id', 'name'])->map(static fn (Page $page): array => [
            'id' => $page->id,
            'path' => LocationAddress::of($page->name),
            'shows' => $shown[LocationAddress::slug($page->name)] ?? $page->id,
        ])->all());
    }

    /** Whether nothing decides yet if the sitemap has this page: no page of the menu, and no name of a location page. */
    public function needsChoice(Page $page): bool
    {
        return ! in_array($page->name, self::FIXED, true) && ! str_starts_with($page->name, Page::LOCATION)
            && ! str_starts_with($page->name, self::NO_PAGE);
    }

    /** The address that already shows this page; null when that shows another one. */
    public function ownAddress(Page $page): ?string
    {
        return ($this->bySlugs()[LocationAddress::slug($page->name)] ?? null) === $page->id ? LocationAddress::of($page->name) : null;
    }

    public function sitemapPaths(): array
    {
        return [
            // The order of the old sitemap, with the addresses that only redirect.
            ...['', '/login', '/over-ons', '/diensten', '/projecten', '/levering-producten', '/levering/producten'],
            ...['/contact', '/offerte-aanvragen', '/quotation', '/sitemap', '/'.self::THANKS],
            ...Service::query()->orderBy('id')->get(['slug'])->map(static fn (Service $service): string => "/diensten/{$service->slug}"),
            ...SiteLists::locationPages()->get(['name'])->map(static fn (Page $page): string => LocationAddress::of($page->name)),
            ...Project::query()->orderBy('id')->get(['slug'])->map(static fn (Project $project): string => "/project/{$project->slug}"),
        ];
    }

    /** The page as made in the page builder when that one is live, otherwise the page of its own texts. */
    private function builtOr(SitePage $page, Page $item): SitePage
    {
        $blocks = PageLayout::liveBlocks($item)?->published;

        return $blocks === null ? $page : BuiltPage::make($page, $blocks);
    }

    private function fixed(string $path, Page $page): SitePage
    {
        $banner = $this->banner($page->title, $page->image1);
        $intro = $this->intro(e($page->title2), $page->text1);

        return match ($path) {
            '' => $this->page('HomePage', [
                ...$this->landing($page, $page),
                'projects' => SiteLists::projects(),
            ], $this->pageSeo($page)),
            'over-ons' => $this->page('AboutPage', [
                ...$banner,
                'about' => [
                    'subtitle' => $page->title2 ?? '',
                    'title' => $page->title3 ?? '',
                    'text' => RichHtml::inParagraph($page->text1 ?? ''),
                    'image' => SiteLists::image($page->image2),
                ],
                ...$this->intro($page->text2 ?? '', $page->text3),
                'image' => SiteLists::image($page->image3),
            ], $this->pageSeo($page)),
            'diensten' => $this->page('ServicesPage', [
                ...$banner,
                ...$intro,
                'services' => SiteLists::services(),
                'steps' => SiteLists::steps(),
            ], $this->pageSeo($page)),
            'projecten' => $this->page('ProjectsPage', [
                ...$banner,
                ...$intro,
                'projects' => SiteLists::projects(),
            ], $this->pageSeo($page)),
            'levering-producten' => $this->page('ProductsPage', [
                ...$banner,
                ...$intro,
                'blocksTitle' => $page->text2 ?? '',
                'blocks' => $this->blocks([$page->image1, $page->text3], [$page->image2, $page->text4], [$page->image3, $page->text5]),
            ], $this->pageSeo($page)),
            'sitemap' => $this->page('SitemapPage', [
                ...$banner,
                'pages' => SiteLists::locations(),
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
            'photos' => $service->photos->map(fn (ServicePhoto $photo): string => SiteLists::image($photo->image))->all(),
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

    /** The address of a page; null for a row that is no page. */
    private function address(Page $page): ?string
    {
        $fixed = array_search($page->name, self::FIXED, true);

        return match (true) {
            is_string($fixed) => "/{$fixed}",
            str_starts_with($page->name, self::NO_PAGE) || LocationAddress::slug($page->name) === '' => null,
            default => LocationAddress::of($page->name),
        };
    }

    /**
     * Which page every address under /beregening/ shows. With two pages for one address a real location page goes first, then
     * the oldest.
     *
     * @return array<array-key, int> The id by the last part of the address
     */
    private function bySlugs(): array
    {
        $ids = [];
        foreach (Page::query()->orderByRaw('starts_with(name, ?) DESC', [Page::LOCATION])->orderBy('id')->get(['id', 'name']) as $page) {
            if (! in_array($page->name, self::FIXED, true) && ! str_starts_with($page->name, self::NO_PAGE)) {
                $ids[LocationAddress::slug($page->name)] ??= $page->id;
            }
        }
        unset($ids['']);

        return $ids;
    }

    /** Capitals, accents and dashes do not matter: "'t Harde" and "tharde" are t-harde. */
    private function bySpelling(string $given): ?Page
    {
        $ids = $this->bySlugs();
        $slug = LocationAddress::slug($given);
        $plain = str_replace('-', '', $slug);
        $id = $ids[$slug] ?? array_find($ids, static fn (int $id, int|string $known): bool => str_replace('-', '', (string) $known) === $plain);

        return $id === null ? null : Page::query()->find($id);
    }

    /**
     * For the addresses under /hvtberegening/, which only redirect. The old site searched for a page with the last part of the
     * address somewhere in its name, and took the first. Search engines know addresses that only work because of that
     * (/hvtberegening/tuinsproeiers), so this does the same: capitals and accents do not matter, and % and _ stand for any
     * text and any character.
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
                'image' => SiteLists::image($home->image1),
                'slides' => array_map(SiteLists::image(...), [$home->image2, $home->image3, $home->image4]),
            ],
            ...$this->intro(e($page->title2), $page->text2),
            'between' => [
                'title' => $page->title3 ?? '',
                'text' => RichHtml::block(trim($page->text3 ?? '')),
                'image' => SiteLists::image($home->image5),
            ],
            'specialities' => [
                'title' => 'Waar wij gespecialiseerd in zijn',
                'text' => RichHtml::block(trim($page->text4 ?? '')),
            ],
            'services' => SiteLists::services(),
            'reviews' => SiteLists::reviews(),
            'steps' => SiteLists::steps(),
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
                'company' => CompanyDetails::shown(),
                'services' => array_values(Service::query()->orderBy('id')->get(['slug', 'title'])
                    ->map(static fn (Service $service): array => ['path' => "/diensten/{$service->slug}", 'label' => $service->title])
                    ->all()),
                'locations' => array_values(SiteLists::locationPages()->limit(self::FOOTER_LOCATIONS)->get(['name', 'title'])
                    ->map(static fn (Page $page): array => ['path' => LocationAddress::of($page->name), 'label' => $page->title ?? ''])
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
        return ['banner' => ['title' => $title ?? '', 'image' => SiteLists::image($image)]];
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
        return ['image' => SiteLists::image($image), 'text' => RichHtml::inParagraph($text ?? '')];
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
