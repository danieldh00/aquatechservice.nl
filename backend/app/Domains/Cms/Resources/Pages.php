<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Builder\Http\BuilderController;
use App\Domains\Builder\PageLayout;
use App\Domains\Locations\Http\BulkPagesController;
use App\Domains\Locations\Http\DraftsController;
use App\Domains\Locations\LocationCopies;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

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
            'name' => $item->shownName(),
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

    /** A name from before the change of the addresses is shown as a new one. */
    public function shown(Field $field, Model $item): mixed
    {
        return $field->name === 'name' && $item instanceof Page ? $item->shownName() : parent::shown($field, $item);
    }

    /** Two pages with one address: visitors would only see the first. */
    public function extraRules(Request $request, ?Model $item): array
    {
        return $item !== null ? [] : ['name' => ['bail', static function (string $attribute, mixed $name, Closure $fail): void {
            $name = is_string($name) ? $name : '';
            if (LocationAddress::slug($name) === '') {
                $fail('Gebruik letters of cijfers: de naam bepaalt het adres.');
            } elseif (LocationCopies::isTaken(LocationAddress::stored($name))) {
                $fail('Op het adres '.LocationAddress::of(LocationAddress::stored($name)).' staat al een pagina of een concept.');
            }
        }]];
    }

    public function fields(): array
    {
        return [
            Field::text('name', 'Paginatitel', required: true, hint: 'Bepaalt het adres: beregening_zwolle staat op /beregening/zwolle. Namen die beginnen met beregening_ komen vanzelf op de sitemap; andere zet u erop bij SEO-tips. Na het opslaan ligt de naam vast, want Google onthoudt het adres.'),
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
