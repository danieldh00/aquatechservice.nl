<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Builder\Http\BuilderController;
use App\Domains\Builder\PageLayout;
use App\Domains\Locations\Http\BulkPagesController;
use App\Domains\Locations\Http\DraftsController;
use App\Domains\Site\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Pages extends Resource
{
    /** @return Builder<Page> */
    public function query(): Builder
    {
        return Page::withDrafts()->with('layout:id,page_id,live');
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
        return ['id' => 'ID', 'name' => 'Paginatitel', 'title' => 'Titel', 'editor' => 'Bewerker', 'status' => 'Status'];
    }

    public function row(Model $item): array
    {
        if (! $item instanceof Page) {
            return [];
        }

        return [
            'id' => $item->id,
            'name' => $item->name,
            'title' => $item->title,
            'status' => $item->is_draft ? 'Concept' : 'Online',
            'editor' => match ($item->layout?->live) {
                null => 'Gewoon', // nothing was made in the page builder
                true => 'Paginabouwer',
                false => 'Gewoon (concept in bouwer)', // or turned off again
            },
        ];
    }

    /** The way to the page builder, whether visitors see what was made there, and what can be done with a draft. */
    public function extraProps(Model $item): array
    {
        if (! $item instanceof Page) {
            return [];
        }

        return [
            ...(BuilderController::canBuild($item)
                ? ['builder' => ['path' => BuilderController::path($item->id), 'live' => PageLayout::liveBlocks($item) !== null]]
                : []),
            ...($item->is_draft
                ? ['draft' => ['id' => $item->id, 'previewPath' => DraftsController::previewPath($item->id), 'publishPath' => DraftsController::PUBLISH]]
                : []),
        ];
    }

    public function searchIn(): array
    {
        return ['name', 'title'];
    }

    public function actions(): array
    {
        $drafts = Page::withDrafts()->where('is_draft', true)->count();

        return [
            ['label' => 'Sitemap genereren', 'path' => '/sitemap/generate'],
            ...($drafts === 0 ? [] : [['label' => "Concepten ({$drafts})", 'path' => DraftsController::PATH, 'opens' => true]]),
            ['label' => 'Bulk aanmaken', 'path' => BulkPagesController::PATH, 'opens' => true],
        ];
    }

    /** As in the old CMS: the name of a page is its address, so it stays once the page is there. */
    public function locked(Field $field, Model $item): bool
    {
        return $field->name === 'name';
    }

    public function fields(): array
    {
        return [
            Field::text('name', 'Paginatitel', required: true, hint: 'Bepaalt het adres: hvtberegening_zwolle staat op /hvtberegening/zwolle. Namen die beginnen met hvtberegening_ komen vanzelf op de sitemap; andere zet u erop bij SEO-tips. Na het opslaan ligt de naam vast, want Google onthoudt het adres.'),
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
