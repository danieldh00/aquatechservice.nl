<?php

namespace App\Domains\Builder;

use App\Domains\Cms\LighterPhoto;
use App\Domains\Seo\SiteFiles;
use Illuminate\Support\Facades\Storage;

/** The images that a block can show: what was uploaded in the admin, newest first, and those of the old site. Not a photo that has a lighter one. */
final readonly class ImageLibrary
{
    private const int MAX = 500;

    public function __construct(private SiteFiles $files) {}

    /** @return list<string> Paths inside /storage/ */
    public function paths(): array
    {
        $old = [];
        foreach (array_keys($this->files->old()) as $path) {
            if (str_starts_with($path, 'storage/images/')) {
                $old[] = substr($path, strlen('storage/'));
            }
        }
        // The names start with the time of the upload.
        $all = array_unique([...Storage::disk('public')->files('images'), ...$old]);
        $all = array_diff($all, LighterPhoto::originals());
        $all = array_filter($all, static fn (string $path): bool => preg_match(Blocks::IMAGE, $path) === 1);
        rsort($all, SORT_NATURAL);

        return array_slice($all, 0, self::MAX);
    }
}
