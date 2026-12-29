<?php

namespace App\Domains\Cms;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Images uploaded in the CMS. They get an address like those of the old site: /storage/images/<time>_<name>. The images
 * of the old site itself are in storage/images/ of the repository.
 */
final class Images
{
    /** In kilobytes. */
    public const int MAX_SIZE = 10240;

    /** @return list<string> Validation rules. No SVG: it can hold scripts. */
    public static function rules(): array
    {
        return ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.self::MAX_SIZE];
    }

    /** @return string The path inside /storage/, as the image columns hold it. */
    public static function store(UploadedFile $file): string
    {
        $name = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 100, '');
        // Not the time alone: two files with one name can arrive in the same second.
        $name = now()->timestamp.'_'.($name === '' ? 'foto' : $name).'-'.Str::lower(Str::random(4)).'.'.$file->extension();
        $path = $file->storeAs('images', $name, ['disk' => 'public']);

        return $path === false ? throw new RuntimeException('Cannot store the image.') : $path;
    }

    public static function url(?string $path): ?string
    {
        return $path === null ? null : "/storage/{$path}";
    }

    /** Whether an uploaded file is there. The files of the old site are served by the web server and never get here. */
    public static function path(string $path): ?string
    {
        $disk = Storage::disk('public');

        return $disk->exists($path) ? $disk->path($path) : null;
    }
}
