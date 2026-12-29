<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Cms\Images;
use App\Domains\Site\Models\Service;
use App\Domains\Site\Models\ServicePhoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
        return '/project/cms/images';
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
        return ['image' => 'Afbeelding', 'service' => 'Gekoppeld aan'];
    }

    public function row(Model $item): array
    {
        return $item instanceof ServicePhoto ? ['image' => Images::url($item->image), 'service' => $item->service?->title] : [];
    }

    public function filter(): array
    {
        return ['name' => 'service_id', 'label' => 'Alle diensten', 'options' => $this->services()];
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
