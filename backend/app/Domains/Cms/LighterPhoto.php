<?php

namespace App\Domains\Cms;

use App\Domains\Builder\Layouts;
use App\Domains\Cms\Resources\Resource;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\ProjectPhoto;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * A photo that was too heavy, and the lighter WebP that pages show in its place. The browser of the admin makes that one, so a photo
 * of any size costs this server nothing. The original stays, with its address: other sites can link to it, an item in the archive can
 * still show it, and it can be put back.
 *
 * @property string $heavy The original, path inside /storage/
 * @property string $lighter
 */
#[Unguarded]
class LighterPhoto extends Model
{
    /** Shows the lighter photo wherever the original is. A photo gets one only once: after that the same file is used again. */
    public static function use(string $original, UploadedFile $photo): self
    {
        return DB::transaction(static function () use ($original, $photo): self {
            // One at a time, or two clicks make two files.
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["lighter {$original}"]);
            $pair = self::query()->firstWhere('heavy', $original)
                ?? self::query()->create(['heavy' => $original, 'lighter' => Images::put(
                    PhotoMetadata::remove($photo->getContent()) ?? '', self::name($original), 'webp',
                )]);
            self::replace($original, $pair->lighter);

            return $pair;
        });
    }

    /** @return array<string, string> The original by the lighter one */
    public static function originals(): array
    {
        $originals = [];
        foreach (self::query()->get() as $pair) {
            $originals[$pair->lighter] = $pair->heavy;
        }

        return $originals;
    }

    public function putBack(): void
    {
        DB::transaction(fn () => self::replace($this->lighter, $this->heavy));
    }

    /** "images/1700000000_tuin-a1b2.jpg": tuin-a1b2. */
    private static function name(string $path): string
    {
        return (string) preg_replace('/^\d+_/', '', pathinfo($path, PATHINFO_FILENAME));
    }

    /** In every image field, text and page of the page builder, drafts too. */
    private static function replace(string $from, string $to): void
    {
        foreach (Resource::all() as $resource) {
            $fields = [];
            foreach ($resource->fields() as $field) {
                if (in_array($field->type, ['image', 'html'], true)) {
                    $fields[] = $field->name;
                }
            }
            if ($fields !== []) {
                self::replaceIn($resource->query(), $fields, $from, $to);
            }
        }
        self::replaceIn(ProjectPhoto::query(), ['image', 'text'], $from, $to);
        Page::withDrafts()->whereHas('layout')->orderBy('id')->get(['id'])
            ->each(static fn (Page $page) => Layouts::replacePhoto($page, $from, $to));
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $fields
     */
    private static function replaceIn(Builder $query, array $fields, string $from, string $to): void
    {
        $change = static function (Model $item) use ($fields, $from, $to): Model {
            foreach ($fields as $field) {
                $value = $item->getAttribute($field);
                if (is_string($value)) {
                    $item->setAttribute($field, TextPhotos::replace($value, $from, $to));
                }
            }

            return $item;
        };
        foreach ((clone $query)->orderBy('id')->get() as $item) {
            // Only what shows the photo is locked and read again, in case somebody is saving it.
            if ($change($item)->isDirty()) {
                $fresh = (clone $query)->lockForUpdate()->find($item->getKey());
                if ($fresh instanceof Model && $change($fresh)->isDirty()) {
                    $fresh->save();
                }
            }
        }
    }
}
