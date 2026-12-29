<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Site\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Reviews extends Resource
{
    /** @return Builder<Review> */
    public function query(): Builder
    {
        return Review::query();
    }

    public function singular(): string
    {
        return 'Review';
    }

    public function plural(): string
    {
        return 'Reviews';
    }

    public function indexPath(): string
    {
        return '/review/beheren';
    }

    public function createPath(): string
    {
        return '/review/aanmaken';
    }

    public function storePath(): string
    {
        return '/review/store';
    }

    public function editPath(int $id): string
    {
        return "/review/{$id}/bewerken";
    }

    public function updatePath(int $id): string
    {
        return "/review/update/{$id}";
    }

    public function destroyPath(int $id): string
    {
        return "/review/{$id}/destroy";
    }

    public function columns(): array
    {
        return ['id' => 'ID', 'name' => 'Naam'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Review ? ['id' => $item->id, 'name' => $item->name] : [];
    }

    public function fields(): array
    {
        return [
            Field::text('name', 'Naam', required: true),
            Field::textarea('text', 'Review', required: true),
        ];
    }

    public function perPage(): int
    {
        return 10;
    }
}
