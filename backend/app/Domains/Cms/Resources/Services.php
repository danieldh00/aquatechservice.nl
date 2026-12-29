<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Cms\Images;
use App\Domains\Site\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Services extends Resource
{
    use HasSlug;

    /** @return Builder<Service> */
    public function query(): Builder
    {
        return Service::query();
    }

    public function singular(): string
    {
        return 'Dienst';
    }

    public function plural(): string
    {
        return 'Diensten';
    }

    public function indexPath(): string
    {
        return '/projecten/beheren';
    }

    public function createPath(): string
    {
        return '/projecten/aanmaken';
    }

    public function storePath(): string
    {
        return '/projecten/store';
    }

    public function editPath(int $id): string
    {
        return "/projecten/{$id}/bewerken";
    }

    public function updatePath(int $id): string
    {
        return "/projecten/update/{$id}";
    }

    public function destroyPath(int $id): string
    {
        return "/projecten/destroy/{$id}/destroy";
    }

    public function columns(): array
    {
        return ['id' => 'ID', 'image' => 'Afbeelding', 'slug' => 'URL', 'title' => 'Titel'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Service ? ['id' => $item->id, 'image' => Images::url($item->image), 'slug' => $item->slug, 'title' => $item->title] : [];
    }

    public function fields(): array
    {
        return [
            Field::text('title', 'Titel', required: true),
            Field::slug(),
            Field::text('intro', 'Intro'),
            ...$this->metaFields(),
            ...$this->textFields(),
            Field::image('image', 'Foto 1'),
            Field::image('image2', 'Foto 2'),
            Field::image('image3', 'Foto 3'),
            Field::image('image4', 'Foto 4'),
        ];
    }
}
