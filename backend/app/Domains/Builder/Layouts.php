<?php

namespace App\Domains\Builder;

use App\Domains\Cms\TextPhotos;
use App\Domains\Site\Models\Page;
use App\Domains\Site\PageCache;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what is made in the page builder: a draft that saves itself, what visitors see, and the version before that. Every
 * change says from which version it started (`seen`); when somebody else was first it is refused, unless it says to
 * overwrite. Only what visitors see clears the page cache.
 */
final class Layouts
{
    private const array VERSIONS = ['draft', 'published', 'previous'];

    public static function of(int $pageId): ?PageLayout
    {
        return PageLayout::query()->where('page_id', $pageId)->first();
    }

    /** @param  array<array-key, mixed>  $raw */
    public static function saveDraft(Page $page, array $raw, int|false|null $seen, int $userId): PageLayout
    {
        $blocks = Blocks::clean($raw);

        return self::change($page, $seen, static function (?PageLayout $layout) use ($page, $blocks, $userId): PageLayout {
            $layout ??= new PageLayout(['page_id' => $page->id, 'live' => false]);
            // The same as what is published is no draft. Cleaned first: PostgreSQL gives the keys back in another order.
            $isPublished = $layout->published !== null && Blocks::clean($layout->published) === $blocks;
            $layout->draft = $isPublished ? null : $blocks;
            $layout->setAttribute('updated_by', $userId);

            return $layout;
        });
    }

    public static function publish(Page $page, int|false|null $seen, int $userId): PageLayout
    {
        $layout = self::change($page, $seen, static function (?PageLayout $layout) use ($userId): PageLayout {
            $layout ?? throw self::nothing();
            if ($layout->draft !== null) {
                $layout->previous = $layout->published;
                $layout->published = $layout->draft;
                $layout->draft = null;
            }
            if (($layout->published ?? []) === []) {
                throw new BuilderRefused('nothing', 'Zet eerst een blok op de pagina.');
            }
            $layout->live = true;
            $layout->published_at = now();
            $layout->setAttribute('updated_by', $userId);

            return $layout;
        });
        PageCache::clear();

        return $layout;
    }

    /** Throws the draft away. A page that was never published then has nothing left in the page builder. */
    public static function discard(Page $page, int|false|null $seen): ?PageLayout
    {
        $layout = self::change($page, $seen, static function (?PageLayout $layout): PageLayout {
            $layout ?? throw self::nothing();
            $layout->draft = null;

            return $layout;
        });

        return $layout->exists ? $layout : null;
    }

    /** Puts the version before the published one back; once more does the opposite. */
    public static function revert(Page $page, int|false|null $seen, int $userId): PageLayout
    {
        $layout = self::change($page, $seen, static function (?PageLayout $layout) use ($userId): PageLayout {
            if ($layout?->previous === null) {
                throw new BuilderRefused('nothing', 'Er is geen vorige versie.');
            }
            [$layout->published, $layout->previous] = [$layout->previous, $layout->published];
            $layout->draft = null;
            $layout->published_at = now();
            $layout->setAttribute('updated_by', $userId);

            return $layout;
        });
        PageCache::clear();

        return $layout;
    }

    /** Gives a photo in the texts its alt text, in every version that is kept. */
    public static function describePhoto(Page $page, string $path, string $alt): void
    {
        self::changeTexts($page, static fn (string $text): string => TextPhotos::describe($text, $path, $alt));
    }

    /** Shows another photo in place of this one, in every version that is kept. */
    public static function replacePhoto(Page $page, string $from, string $to): void
    {
        self::changeTexts($page, static fn (string $text): string => TextPhotos::replace($text, $from, $to));
    }

    /**
     * An editor that has the page open hears of it as of a change by somebody else.
     *
     * @param  Closure(string): string  $change  Gets every text and every path of an image
     */
    private static function changeTexts(Page $page, Closure $change): void
    {
        /**
         * @param  list<array<string, mixed>>|null  $blocks
         * @return list<array<string, mixed>>|null
         */
        $changed = static function (?array $blocks) use ($change): ?array {
            if ($blocks !== null) {
                array_walk_recursive($blocks, static function (mixed &$value) use ($change): void {
                    $value = is_string($value) ? $change($value) : $value;
                });
            }

            /** @var list<array<string, mixed>>|null */
            return $blocks;
        };
        $layout = self::of($page->id);
        if ($layout === null || array_filter(self::VERSIONS, static fn (string $name): bool => $changed($layout->$name) !== $layout->$name) === []) {
            return;
        }
        self::change($page, false, static function (?PageLayout $layout) use ($changed): PageLayout {
            $layout ?? throw self::nothing();
            foreach (self::VERSIONS as $name) {
                $layout->$name = $changed($layout->$name);
            }

            return $layout;
        });
        PageCache::clear();
    }

    /** Back to the page of the ordinary editor. The blocks stay, for later. */
    public static function off(Page $page, int|false|null $seen, int $userId): PageLayout
    {
        $layout = self::change($page, $seen, static function (?PageLayout $layout) use ($userId): PageLayout {
            $layout ?? throw self::nothing();
            $layout->live = false;
            $layout->setAttribute('updated_by', $userId);

            return $layout;
        });
        PageCache::clear();

        return $layout;
    }

    /**
     * One change at a time per page.
     *
     * @param  int|false|null  $seen  The version the editor knows, null when there was none, false to overwrite any
     * @param  Closure(PageLayout|null): PageLayout  $change
     */
    private static function change(Page $page, int|false|null $seen, Closure $change): PageLayout
    {
        return DB::transaction(static function () use ($page, $seen, $change): PageLayout {
            // The row of the page, because there may be no layout yet to lock.
            Page::withDrafts()->whereKey($page->id)->lockForUpdate()->firstOrFail(['id']);
            $layout = self::of($page->id);
            if ($seen !== false && $seen !== $layout?->version) {
                throw BuilderRefused::changedElsewhere();
            }
            $before = $layout->version ?? 0;
            $layout = $change($layout);
            // Not simply one more: a layout that was thrown away and made again must not get a number that was used before.
            $layout->version = max($before + 1, (int) now()->getTimestampMs());
            $layout->save();
            if ($layout->draft === null && $layout->published === null) {
                $layout->delete();
            }

            return $layout;
        });
    }

    private static function nothing(): BuilderRefused
    {
        return new BuilderRefused('nothing', 'Er is nog niets opgeslagen in de paginabouwer.');
    }
}
