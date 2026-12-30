<?php

namespace App\Domains\Cms;

use Closure;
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

    /** @return list<string|Closure> Validation rules. No SVG: it can hold scripts. */
    public static function rules(): array
    {
        return ['bail', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.self::MAX_SIZE, static function (string $name, mixed $file, Closure $fail): void {
            if ($file instanceof UploadedFile && PhotoMetadata::remove($file->getContent()) === null) {
                $fail('Deze foto is beschadigd. Sla hem opnieuw op als JPG en probeer het nog eens.');
            }
        }];
    }

    /** @return string The path inside /storage/, as the image columns hold it. */
    public static function store(UploadedFile $file): string
    {
        $photo = PhotoMetadata::remove($file->getContent()) ?? throw new RuntimeException('Cannot read the image.');

        return self::put($photo, pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), $file->extension() ?? 'jpg');
    }

    /** @return string As store(), for a photo that went through PhotoMetadata already. */
    public static function put(string $photo, string $name, string $extension): string
    {
        $name = Str::limit(Str::slug($name), 100, '');
        // Not the time alone: two files with one name can arrive in the same second.
        $name = now()->timestamp.'_'.($name === '' ? 'foto' : $name).'-'.Str::lower(Str::random(4)).'.'.$extension;
        if (! Storage::disk('public')->put("images/{$name}", $photo)) {
            throw new RuntimeException('Cannot store the image.');
        }

        return "images/{$name}";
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
