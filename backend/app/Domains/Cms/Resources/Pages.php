<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Builder\Http\BuilderController;
use App\Domains\Builder\PageLayout;
use App\Domains\Site\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Pages extends Resource
{
    /** @return Builder<Page> */
    public function query(): Builder
    {
        return Page::query()->addSelect([
            'pages.*',
            'builder_live' => PageLayout::query()->select('live')->whereColumn('page_id', 'pages.id')->limit(1),
        ]);
    }

    public function singular(): string
    {
        return 'Pagina';
    }

    public function plural(): string
    {
        return "Pagina's";
    }

    public function indexPath(): string
    {
        return '/page/content/index';
    }

    public function createPath(): string
    {
        return '/page/content/create';
    }

    public function storePath(): string
    {
        return '/page/content/store';
    }

    public function editPath(int $id): string
    {
        return "/page/edit/{$id}";
    }

    public function updatePath(int $id): string
    {
        return "/page/update/{$id}";
    }

    /** As in the old CMS: a page has an address that search engines know. */
    public function destroyPath(int $id): null
    {
        return null;
    }

    public function columns(): array
    {
        return ['id' => 'ID', 'name' => 'Paginatitel', 'title' => 'Titel', 'editor' => 'Bewerker'];
    }

    public function row(Model $item): array
    {
        if (! $item instanceof Page) {
            return [];
        }
        // Not set: nothing was made in the page builder. False: a draft, or turned off again.
        $live = $item->getAttribute('builder_live');

        return [
            'id' => $item->id,
            'name' => $item->name,
            'title' => $item->title,
            'editor' => match ($live) {
                null => 'Gewoon',
                true => 'Paginabouwer',
                default => 'Gewoon (concept in bouwer)',
            },
        ];
    }

    /** The way to the page builder, and whether visitors see what was made there. */
    public function extraProps(Model $item): array
    {
        return $item instanceof Page && BuilderController::canBuild($item)
            ? ['builder' => ['path' => BuilderController::path($item->id), 'live' => PageLayout::liveBlocks($item) !== null]]
            : [];
    }

    public function searchIn(): array
    {
        return ['name', 'title'];
    }

    public function actions(): array
    {
        return [['label' => 'Sitemap genereren', 'path' => '/sitemap/generate']];
    }

    /** As in the old CMS: the name of a page is its address, so it stays once the page is there. */
    public function locked(Field $field, Model $item): bool
    {
        return $field->name === 'name';
    }

    public function fields(): array
    {
        return [
            Field::text('name', 'Paginatitel', required: true, hint: 'Bepaalt het adres: hvtberegening_zwolle staat op /hvtberegening/zwolle. Alleen namen die beginnen met hvtberegening_ komen op de sitemap. Na het opslaan ligt de naam vast, want Google onthoudt het adres.'),
            Field::text('title', 'Titel'),
            Field::text('title2', 'Titel 2'),
            Field::text('title3', 'Titel 3'),
            Field::text('meta_title', 'Meta titel', section: 'Zoekmachines'),
            ...$this->metaFields(),
            ...$this->textFields(),
            ...array_map(static fn (int $number): Field => Field::image("image{$number}", "Foto {$number}"), range(1, 6)),
        ];
    }
}
