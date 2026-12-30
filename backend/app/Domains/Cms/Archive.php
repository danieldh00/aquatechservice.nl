<?php

namespace App\Domains\Cms;

use App\Domains\Builder\PageLayout;
use App\Domains\Cms\Resources\Projects;
use App\Domains\Cms\Resources\Services;
use App\Domains\Contact\ContactRequest;
use App\Domains\Locations\LocationCopies;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use App\Domains\Site\Models\Review;
use App\Domains\Site\Models\Service;
use App\Domains\Site\Models\ServicePhoto;
use App\Domains\Site\Models\Step;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Everything that was deleted in the CMS and can still come back. The photos of an archived service or project are not in
 * it by themselves: they go and come back with it.
 *
 * @phpstan-type Item Service|Project|ServicePhoto|ProjectPhoto|Step|Review|ContactRequest|User|Page
 */
final class Archive
{
    /** The kinds, with the columns to search in. A photo comes after what it belongs to, so that both can come back at once. */
    private const array KINDS = [
        'dienst' => ['label' => 'Dienst', 'model' => Service::class, 'search' => ['title', 'slug']],
        'project' => ['label' => 'Project', 'model' => Project::class, 'search' => ['title', 'slug']],
        'concept' => ['label' => 'Concept', 'model' => Page::class, 'search' => ['title', 'name']],
        'afbeelding' => ['label' => 'Afbeelding', 'model' => ServicePhoto::class, 'search' => []],
        'projectfoto' => ['label' => 'Projectfoto', 'model' => ProjectPhoto::class, 'search' => ['text']],
        'stap' => ['label' => 'Stap', 'model' => Step::class, 'search' => ['title', 'description']],
        'review' => ['label' => 'Review', 'model' => Review::class, 'search' => ['name', 'text']],
        'inzending' => ['label' => 'Inzending', 'model' => ContactRequest::class, 'search' => ['first_name', 'last_name', 'email', 'phone', 'address', 'message']],
        'gebruiker' => ['label' => 'Gebruiker', 'model' => User::class, 'search' => ['name', 'email']],
    ];

    /** The tables that can show an image, in a column or inside a text. */
    private const array WITH_IMAGES = ['pages', 'services', 'service_photos', 'projects', 'project_photos', 'page_layouts'];

    private const int PER_PAGE = 50;

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_map(static fn (array $kind): string => $kind['label'], self::KINDS);
    }

    /**
     * What was deleted last comes first.
     *
     * @return LengthAwarePaginator<int, array{key: string, kind: string, item: Item}>
     */
    public function page(string $search, string $only): LengthAwarePaginator
    {
        $all = null;
        foreach (self::KINDS as $name => $kind) {
            if (($only !== '' && $only !== $name) || ($search !== '' && $kind['search'] === [])) {
                continue;
            }
            $query = DB::table((new $kind['model'])->getTable())->whereNotNull('deleted_at')
                ->selectRaw('?::text as kind, id, deleted_at', [$name])
                ->when($search !== '', static fn (Builder $query): Builder => $query
                    ->whereAny($kind['search'], 'ilike', '%'.addcslashes($search, '%_\\').'%'));
            $all = $all?->unionAll($query) ?? $query;
        }
        // Searching in a kind without texts finds nothing.
        $all ??= DB::table('services')->whereRaw('false')->selectRaw("'' as kind, id, deleted_at");

        $rows = DB::query()->fromSub($all, 'archive')
            ->orderByDesc('deleted_at')->orderBy('kind')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();
        $keys = [];
        foreach ($rows->items() as $row) {
            if (is_object($row) && isset($row->kind, $row->id) && is_string($row->kind) && is_int($row->id)) {
                $keys[] = "{$row->kind}:{$row->id}";
            }
        }
        $items = $this->find($keys);

        return new LengthAwarePaginator(
            array_values(array_filter(array_map(static fn (string $key): ?array => isset($items[$key])
                ? ['key' => $key, 'kind' => Str::before($key, ':'), 'item' => $items[$key]]
                : null, $keys))),
            $rows->total(), $rows->perPage(), $rows->currentPage(), ['path' => $rows->path(), 'query' => request()->query()],
        );
    }

    /**
     * @param  array<mixed>  $keys  such as "dienst:12"
     * @param  bool  $lock  Inside a transaction: nobody else puts one back or deletes it in the meantime
     * @return array<string, Item> by key, in the order of the kinds
     */
    public function find(array $keys, bool $lock = false): array
    {
        $found = [];
        foreach (self::KINDS as $name => $kind) {
            $ids = [];
            foreach ($keys as $key) {
                if (is_string($key) && preg_match("/^{$name}:([0-9]{1,9})$/D", $key, $match) === 1) {
                    $ids[] = (int) $match[1];
                }
            }
            if ($ids === []) {
                continue;
            }
            /** @var Collection<int, Item> $items */
            $items = $kind['model']::onlyTrashed()->withoutGlobalScope(Page::ONLINE)->whereKey($ids)
                ->when($lock, static fn ($query) => $query->lockForUpdate())->get();
            foreach ($items as $item) {
                $found["{$name}:{$item->id}"] = $item;
            }
        }

        return $found;
    }

    /** @param  Item  $item */
    public function name(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|ContactRequest|User|Page $item): string
    {
        return match (true) {
            $item instanceof ServicePhoto, $item instanceof ProjectPhoto => 'Foto bij '.($this->parent($item)->title ?? 'onbekend'),
            $item instanceof ContactRequest => $item->fullName(),
            $item instanceof Review, $item instanceof User => $item->name,
            $item instanceof Page => $item->title ?? $item->shownName(),
            default => $item->title,
        };
    }

    /**
     * A line to recognise it by.
     *
     * @param  Item  $item
     */
    public function details(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|ContactRequest|User|Page $item): string
    {
        return match (true) {
            $item instanceof Service => "/diensten/{$item->slug}",
            $item instanceof Project => "/project/{$item->slug}",
            $item instanceof Page => LocationAddress::of($item->name),
            $item instanceof ContactRequest => $item->email.' · '.Str::limit(Str::squish($item->message), 120),
            $item instanceof Review => Str::limit(Str::squish($item->text), 120),
            $item instanceof Step => "Stap {$item->number}",
            $item instanceof User => $item->email,
            $item instanceof ProjectPhoto => Str::limit(Str::squish(html_entity_decode(strip_tags($item->text ?? ''))), 120),
            default => '',
        };
    }

    /** @param  Item  $item */
    public function image(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|ContactRequest|User|Page $item): ?string
    {
        return match (true) {
            $item instanceof ContactRequest => $item->photo === null ? null : "/contact/photo/{$item->id}",
            $item instanceof Service, $item instanceof Project, $item instanceof ServicePhoto, $item instanceof ProjectPhoto => Images::url($item->image),
            default => null,
        };
    }

    /**
     * Puts it back as it was, with the same address.
     *
     * @param  Item  $item
     * @return string|null Why that is not possible now; null when it is back.
     */
    public function restore(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|ContactRequest|User|Page $item): ?string
    {
        $parent = $item instanceof ServicePhoto || $item instanceof ProjectPhoto ? $this->parent($item) : null;
        $obstacle = match (true) {
            $parent?->trashed() === true => "zet eerst {$parent->title} terug.",
            $item instanceof Service && (new Services)->slugTaken($item->slug, $item) => "het adres /diensten/{$item->slug} is nu van een andere dienst.",
            $item instanceof Project && (new Projects)->slugTaken($item->slug, $item) => "het adres /project/{$item->slug} is nu van een ander project.",
            $item instanceof Page && LocationCopies::isTaken($item->name) => 'op het adres '.LocationAddress::of($item->name).' staat nu een andere pagina of een ander concept.',
            $item instanceof User && User::query()->where('email', $item->email)->exists() => 'er is al een andere gebruiker met dit e-mailadres.',
            default => null,
        };
        if ($obstacle === null) {
            $item->restore();
        }

        return $obstacle;
    }

    /**
     * Deletes it for good, with its photos and their files.
     *
     * @param  Item  $item
     */
    public function destroy(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|ContactRequest|User|Page $item): void
    {
        $images = [];
        if ($item instanceof Service || $item instanceof Project) {
            foreach ($item->photos()->withTrashed()->get() as $photo) {
                $images[] = $photo->image;
            }
        }
        if ($item instanceof Page) {
            $layout = PageLayout::query()->where('page_id', $item->id)->first();
            $blocks = [$layout?->draft, $layout?->published, $layout?->previous];
            array_walk_recursive($blocks, static function (mixed $value) use (&$images): void {
                if (is_string($value) && str_starts_with($value, 'images/')) {
                    $images[] = $value;
                }
            });
        }
        foreach ($item->getAttributes() as $column => $value) {
            if (is_string($value) && preg_match('/^image\d?$/', $column) === 1) {
                $images[] = $value;
            }
        }
        // The database deletes the rows of the photos, or of the page builder, along with it.
        $item->forceDelete();
        DB::afterCommit(function () use ($images): void {
            foreach (array_unique($images) as $image) {
                // The files of the old site are not on this disk, so they always stay.
                if (! $this->isUsed($image)) {
                    Storage::disk('public')->delete($image);
                }
            }
        });
    }

    /** Whether something else, in the archive too, still shows this image. */
    private function isUsed(string $image): bool
    {
        return array_any(self::WITH_IMAGES, static fn (string $table): bool => DB::table($table)
            ->whereRaw("strpos({$table}::text, ?) > 0", [$image])->exists());
    }

    private function parent(ServicePhoto|ProjectPhoto $photo): Service|Project|null
    {
        return $photo instanceof ServicePhoto
            ? $photo->service()->withTrashed()->first()
            : $photo->project()->withTrashed()->first();
    }
}
