<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Site\Models\Step;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Steps extends Resource
{
    /** @return Builder<Step> */
    public function query(): Builder
    {
        return Step::query();
    }

    public function singular(): string
    {
        return 'Stap';
    }

    public function plural(): string
    {
        return 'Stappen';
    }

    public function indexPath(): string
    {
        return '/step/beheren';
    }

    public function createPath(): string
    {
        return '/step/aanmaken';
    }

    public function storePath(): string
    {
        return '/step/store';
    }

    public function editPath(int $id): string
    {
        return "/step/{$id}/bewerken";
    }

    public function updatePath(int $id): string
    {
        return "/step/update/{$id}";
    }

    public function destroyPath(int $id): string
    {
        return "/step/destroy/{$id}/destroy";
    }

    public function columns(): array
    {
        return ['number' => 'Nummer', 'title' => 'Titel'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Step ? ['number' => $item->number, 'title' => $item->title] : [];
    }

    public function fields(): array
    {
        return [
            Field::number('number', 'Nummer'),
            Field::text('title', 'Titel', required: true),
            Field::textarea('description', 'Omschrijving'),
        ];
    }
}
