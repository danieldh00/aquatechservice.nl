<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Images;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Images uploaded in the CMS, for every visitor. The web server asks for them here when it does not have the file. */
final class ImageController
{
    public function __invoke(string $file): BinaryFileResponse
    {
        $path = Images::path("images/{$file}") ?? abort(404);

        // The name has the time of the upload in it, so the file behind it never changes.
        return response()->file($path, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
