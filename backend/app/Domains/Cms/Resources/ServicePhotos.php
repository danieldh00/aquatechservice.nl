<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Cms\Http\ImagesController;
use App\Domains\Site\Models\Service;
use App\Domains\Site\Models\ServicePhoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The photos of the services. The list is ImagesController: it shows these among all other photos of the site. */
final class ServicePhotos extends Resource
{
    /** @return Builder<ServicePhoto> */
    public function query(): Builder
    {
        // The photos of an archived service are away with it.
        return ServicePhoto::query()->with('service')->whereHas('service');
    }

    public function singular(): string
    {
        return 'Afbeelding';
    }

    public function plural(): string
    {
        return 'Afbeeldingen';
    }

    public function indexPath(): string
    {
        return ImagesController::PATH;
    }

    public function hasOwnList(): bool
    {
        return true;
    }

    public function createPath(): string
    {
        return '/project/cms/images/create';
    }

    public function storePath(): string
    {
        return '/project/cms/images/store';
    }

    public function editPath(int $id): null
    {
        return null;
    }

    public function updatePath(int $id): null
    {
        return null;
    }

    public function destroyPath(int $id): string
    {
        return "/project/cms/images/{$id}/destroy";
    }

    public function columns(): array
    {
        return [];
    }

    public function row(Model $item): array
    {
        return [];
    }

    public function fields(): array
    {
        return [
            Field::select('service_id', 'Dienst', $this->services()),
            Field::image('image', 'Foto', required: true, section: ''),
        ];
    }

    /** @return array<int, string> */
    private function services(): array
    {
        /** @var array<int, string> */
        return Service::query()->orderBy('id')->pluck('title', 'id')->all();
    }
}
