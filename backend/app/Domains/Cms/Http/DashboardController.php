<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Resources\Resource;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function __invoke(): Response
    {
        return Inertia::render('DashboardPage', [
            'tiles' => array_map(static fn (Resource $resource): array => [
                'label' => $resource->plural(),
                'path' => $resource->indexPath(),
                'count' => $resource->query()->count(),
            ], Resource::all()),
        ]);
    }
}
