<?php

namespace App\Domains\Cms\Resources;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * One kind of content in the CMS. It describes the list and the form; ResourceController and the two Vue pages
 * ResourceIndex and ResourceForm do the rest. The addresses are those of the old CMS.
 */
abstract class Resource
{
    /** @return list<self> In the order of the menu. */
    final public static function all(): array
    {
        return [new Pages, new Services, new Steps, new Projects, new ServicePhotos, new Reviews, new ContactRequests, new Users];
    }

    /** @return Builder<covariant Model> */
    abstract public function query(): Builder;

    /** "Dienst": in titles and messages. */
    abstract public function singular(): string;

    /** "Diensten": in the menu and above the list. */
    abstract public function plural(): string;

    abstract public function indexPath(): string;

    /** Whether another controller makes the screen at indexPath(). */
    public function hasOwnList(): bool
    {
        return false;
    }

    /** Null when the CMS cannot add items. */
    abstract public function createPath(): ?string;

    abstract public function storePath(): ?string;

    /** Null when existing items cannot be changed. */
    abstract public function editPath(int $id): ?string;

    abstract public function updatePath(int $id): ?string;

    /** Null when items cannot be deleted. */
    abstract public function destroyPath(int $id): ?string;

    /** @return array<string, string> Heading per column. */
    abstract public function columns(): array;

    /** @return array<string, string|int|null> Value per column. A column `image` holds an address. */
    abstract public function row(Model $item): array;

    /** @return list<Field> */
    abstract public function fields(): array;

    public function perPage(): int
    {
        return 20;
    }

    /**
     * The order of the list.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function sort(Builder $query): void
    {
        $query->orderBy('id');
    }

    /** @return list<string> Columns the search field looks in; empty for no search field. */
    public function searchIn(): array
    {
        return [];
    }

    /** @return array{name: string, label: string, options: array<int, string>}|null A choice above the list. */
    public function filter(): ?array
    {
        return null;
    }

    /** @return list<array{label: string, path: string, opens?: bool}> Buttons above the list: they do something, or open a screen. */
    public function actions(): array
    {
        return [];
    }

    /** @return array{path: string, one: string, many: string}|null Deleting several at once: its address and the words for them. */
    public function bulkDestroy(): ?array
    {
        return null;
    }

    /** Whether this field of an existing item is fixed. */
    public function locked(Field $field, Model $item): bool
    {
        return false;
    }

    /** @return array<string, list<mixed>> Extra rules per field. */
    public function extraRules(Request $request, ?Model $item): array
    {
        return [];
    }

    /** What the form shows in a field of an existing item. */
    public function shown(Field $field, Model $item): mixed
    {
        return $item->getAttribute($field->name);
    }

    /** Runs once everything that was filled in is right, just before it is saved. */
    public function confirm(Request $request): void {}

    /** @return array<string, mixed> Extra data for the form of an existing item. */
    public function extraProps(Model $item): array
    {
        return [];
    }

    /** @return list<Field> The search engine fields, the same everywhere. */
    protected function metaFields(): array
    {
        return [
            Field::textarea('meta_description', 'Meta omschrijving', section: 'Zoekmachines'),
            Field::textarea('meta_keywords', 'Meta keywords', section: 'Zoekmachines', hint: 'Google gebruikt dit veld niet.'),
            Field::text('meta_author', 'Meta auteur', section: 'Zoekmachines'),
        ];
    }

    /** @return list<Field> */
    protected function textFields(): array
    {
        return array_map(static fn (int $number): Field => Field::html("text{$number}", "Tekst {$number}"), range(1, 6));
    }
}
