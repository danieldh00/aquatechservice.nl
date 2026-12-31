<?php

namespace App\Domains\Seo;

use App\Domains\Builder\BuiltContent;
use App\Domains\Builder\PageLayout;
use App\Domains\Cms\Resources\Field;
use App\Domains\Cms\Resources\Pages;
use App\Domains\Cms\Resources\Projects;
use App\Domains\Cms\Resources\Resource;
use App\Domains\Cms\Resources\Services;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\Service;
use Illuminate\Database\Eloquent\Model;

/**
 * Collects the pages of the site with only the fields a visitor sees, so that a tip is never about a text that is
 * nowhere. Which fields those are follows from DatabasePages; SeoTest compares the two.
 */
final readonly class ContentPages
{
    /** Text fields (escaped on the page) and HTML fields per page with an address of its own; the rest is a landing page. */
    private const array FIELDS = [
        'about' => [['title2', 'title3'], ['text1', 'text2', 'text3'], ['image1', 'image2', 'image3']],
        'services' => [['title2'], ['text1'], ['image1']],
        'projects' => [['title2'], ['text1'], ['image1']],
        'delivery_products' => [['title2'], ['text1', 'text2', 'text3', 'text4', 'text5'], ['image1', 'image2', 'image3']],
        'contact' => [[], ['text2', 'text3', 'text4', 'text5', 'text6'], ['image1']],
        'quotation' => [[], ['text2', 'text3', 'text4', 'text5', 'text6'], ['image1']],
        'sitemap' => [[], [], ['image1']],
        Page::HOME => [self::LANDING[0], self::LANDING[1], ['image1', 'image2', 'image3', 'image4', 'image5']],
    ];

    /** The location pages show the images of the homepage. */
    private const array LANDING = [['title2', 'title3'], ['text1', 'text2', 'text3', 'text4'], []];

    public function __construct(private DatabasePages $site) {}

    public static function key(Model $item): string
    {
        $id = $item->getKey();

        return $item->getTable().':'.(is_int($id) ? $id : 0);
    }

    /** @return list<ContentPage> */
    public function all(): array
    {
        return [
            ...$this->pages(),
            ...array_values(Service::query()->with('photos')->orderBy('id')->get()->map($this->service(...))->all()),
            ...array_values(Project::query()->with('photos')->orderBy('id')->get()->map($this->project(...))->all()),
        ];
    }

    public function find(string $key): ?ContentPage
    {
        return array_find($this->all(), static fn (ContentPage $page): bool => $page->key === $key);
    }

    /** @return list<ContentPage> */
    private function pages(): array
    {
        $rows = Page::query()->orderBy('id')->get()->keyBy('id');
        $fixed = array_flip(DatabasePages::FIXED);
        $addresses = $this->site->locationAddresses();
        $own = array_column($addresses, null, 'id');
        $shownAt = [];
        foreach ($addresses as ['path' => $path, 'shows' => $shows]) {
            $shownAt[$shows] ??= $path;
        }

        $built = PageLayout::query()->where('live', true)->whereNotNull('published')->get(['id', 'page_id', 'published'])->keyBy('page_id');
        $pages = [];
        foreach ($rows as $id => $page) {
            // Rows that prove to Google who owns the site; no pages.
            if (str_starts_with($page->name, 'google-site-verification')) {
                continue;
            }
            $shows = $own[$id]['shows'] ?? $id;
            $path = match (true) {
                isset($fixed[$page->name]) => '/'.$fixed[$page->name],
                isset($own[$id]) => $own[$id]['path'],
                default => $shownAt[$id] ?? null,
            };
            [$texts, $html, $images] = self::FIELDS[$page->name] ?? self::LANDING;
            $blocks = $built->get($id)?->published;
            $builtTexts = $builtImages = [];
            if ($blocks !== null) {
                // Visitors see the blocks in place of the fields.
                [$texts, $html, $images] = [[], [], []];
                ['texts' => $builtTexts, 'images' => $builtImages] = BuiltContent::of($blocks);
            }
            $pages[] = $this->make($page, new Pages, $page->title ?? '', $texts, $html, $images, [
                'label' => $page->shownName(),
                'path' => $path === null ? null : rawurldecode($path),
                'shows' => $shows === $id ? null : $rows[$shows]->shownName(),
                'title' => $page->meta_title,
                'titleField' => 'meta_title',
                'onSitemap' => $page->on_sitemap,
                'ownAddress' => $path === null ? $this->site->ownAddress($page) : null,
            ], $builtTexts, $builtImages);
        }

        return $pages;
    }

    private function service(Service $service): ContentPage
    {
        $photos = [];
        foreach ($service->photos as $number => $photo) {
            $photos[] = ['place' => 'Afbeeldingen, foto '.($number + 1), 'path' => $photo->image];
        }

        return $this->make($service, new Services, $service->title, ['intro'], ['text1', 'text2', 'text3', 'text4', 'text5'],
            ['image', 'image2', 'image3', 'image4'], ['path' => "/diensten/{$service->slug}"], images: $photos);
    }

    private function project(Project $project): ContentPage
    {
        $photos = $texts = [];
        foreach ($project->photos as $number => $photo) {
            $place = "Foto's van het project, foto ".($number + 1);
            $photos[] = ['place' => $place, 'path' => $photo->image];
            $texts[] = ['place' => $place, 'html' => $photo->text ?? ''];
        }

        return $this->make($project, new Projects, $project->title, ['intro'], ['text1'], ['image'],
            ['path' => "/project/{$project->slug}"], $texts, $photos);
    }

    /**
     * @param  list<string>  $textFields
     * @param  list<string>  $htmlFields
     * @param  list<string>  $imageFields
     * @param  array{path: string|null, label?: string, shows?: string|null, title?: string|null, titleField?: string, onSitemap?: bool|null, ownAddress?: string|null}  $page
     * @param  list<array{place: string, html: string}>  $texts
     * @param  list<array{place: string, path: string}>  $images
     */
    private function make(
        Page|Service|Project $item, Resource $resource, string $heading, array $textFields, array $htmlFields,
        array $imageFields, array $page, array $texts = [], array $images = [],
    ): ContentPage {
        $labels = array_column(array_map(static fn (Field $field): array => [$field->name, $field->label], $resource->fields()), 1, 0);
        $value = static function (string $field) use ($item): string {
            $value = $item->getAttribute($field);

            return is_string($value) ? $value : '';
        };
        $ownTexts = $ownImages = [];
        foreach ($textFields as $field) {
            $ownTexts[] = ['place' => $labels[$field], 'html' => e($value($field))];
        }
        foreach ($htmlFields as $field) {
            $ownTexts[] = ['place' => $labels[$field], 'html' => $value($field)];
        }
        foreach ($imageFields as $field) {
            if ($value($field) !== '') {
                $ownImages[] = ['place' => $labels[$field], 'path' => $value($field)];
            }
        }

        return new ContentPage(
            key: self::key($item),
            label: $page['label'] ?? $heading,
            editPath: $resource->editPath($item->id) ?? '',
            path: $page['path'],
            shows: $page['shows'] ?? null,
            // An empty title falls back on the title of the site, see DatabasePages.
            title: array_key_exists('title', $page) ? $page['title'] : $heading,
            titlePlace: $labels[$page['titleField'] ?? 'title'],
            description: $item->meta_description,
            heading: $heading,
            texts: [...$ownTexts, ...$texts],
            images: [...$ownImages, ...$images],
            onSitemap: $page['onSitemap'] ?? null,
            ownAddress: $page['ownAddress'] ?? null,
            textFields: array_map(static fn (string $field): array => ['name' => $field, 'label' => $labels[$field]], $htmlFields),
        );
    }
}
