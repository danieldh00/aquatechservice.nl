<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Cms\Images;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Projects extends Resource
{
    use HasSlug;

    /** @return Builder<Project> */
    public function query(): Builder
    {
        return Project::query();
    }

    public function singular(): string
    {
        return 'Project';
    }

    public function plural(): string
    {
        return 'Projecten';
    }

    public function indexPath(): string
    {
        return '/works/beheren';
    }

    public function createPath(): string
    {
        return '/works/aanmaken';
    }

    public function storePath(): string
    {
        return '/works/store';
    }

    public function editPath(int $id): string
    {
        return "/works/{$id}/bewerken";
    }

    public function updatePath(int $id): string
    {
        return "/works/update/{$id}";
    }

    public function destroyPath(int $id): string
    {
        return "/works/destroy/{$id}/destroy";
    }

    public function columns(): array
    {
        return ['title' => 'Titel', 'author' => 'Auteur', 'intro' => 'Intro'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Project ? ['title' => $item->title, 'author' => $item->author, 'intro' => $item->intro] : [];
    }

    public function fields(): array
    {
        return [
            Field::text('title', 'Titel', required: true),
            Field::slug(),
            Field::text('author', 'Auteur'),
            Field::text('intro', 'Intro'),
            Field::text('place', 'Plaats'),
            ...$this->metaFields(),
            ...$this->textFields(),
            Field::image('image', 'Foto'),
        ];
    }

    public function extraProps(Model $item): array
    {
        return $item instanceof Project ? ['photos' => [
            'storePath' => "/works/{$item->id}/photos",
            'items' => $item->photos->map(static fn (ProjectPhoto $photo): array => [
                'id' => $photo->id,
                'image' => Images::url($photo->image),
                'text' => $photo->text ?? '',
                'updatePath' => "/workImage/update/{$photo->id}",
                'destroyPath' => "/workImage/destroy/{$photo->id}",
            ])->values()->all(),
        ]] : [];
    }
}
