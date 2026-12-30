<?php

namespace App\Domains\Seo;

/** The limits of the tips. Google gives no numbers, so these are ours, and the tips say so. */
final class Rules
{
    public const int LONG_TITLE = 60;

    public const int LONG_DESCRIPTION = 160;

    public const int SHORT_DESCRIPTION = 50;

    public const int LARGE_IMAGE_KB = 300;

    /** Smaller images inside a text hardly matter. */
    public const int INLINE_IMAGE_KB = 20;

    /** From this share of the text on, a page counts as the same as others. */
    public const int SAME_TEXT_PERCENT = 80;

    /** So many pages with the same title or description around one name make it a fixed text. */
    public const int FIXED_TEXT_PAGES = 5;

    /** A shorter sentence can be the same by chance. */
    public const int WORDS_IN_SENTENCE = 4;

    /** @param  int|null  $size  In bytes */
    public static function isLarge(?int $size): bool
    {
        return $size !== null && intdiv($size, 1000) >= self::LARGE_IMAGE_KB;
    }
}
