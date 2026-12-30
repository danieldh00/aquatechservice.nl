<?php

namespace App\Domains\Site;

use App\Domains\Site\Models\Page;
use Illuminate\Support\Str;

/**
 * The address of a location page. It follows from the name of the page: "hvtberegening_'t harde" is at /beregening/t-harde.
 *
 * Until 2026-12-30 these pages were under /hvtberegening/, with the name as it is. Those addresses still redirect, see
 * OldAddressController. The names in the table keep their old start, because the version from before the change must work with
 * the same table; everybody sees and types them with `beregening_`.
 */
final class LocationAddress
{
    public const string FOLDER = 'beregening';

    public const string OLD_FOLDER = 'hvtberegening';

    /** How the start of a name is shown in the admin, in place of Page::LOCATION. */
    public const string SHOWN = 'beregening_';

    /** Characters that mark a part of a text, see PlaceSwap. They stay where they are. */
    private const string MARKS = '\x{E000}-\x{E003}';

    /** With a slash in front. */
    public static function of(string $name): string
    {
        return '/'.self::FOLDER.'/'.self::slug($name);
    }

    /** The last part of the address: only small letters, digits and dashes. '' when a name has none of those. */
    public static function slug(string $name): string
    {
        // Some names have a dash instead of "_", or nothing in front.
        $name = (string) preg_replace('~^'.self::OLD_FOLDER.'[_-]~i', '', $name);
        $slug = preg_replace_callback('/[^'.self::MARKS.']+/u', static fn (array $part): string => (string) preg_replace(
            // 't harde, 'tharde and 't-harde are one place.
            ["~(?<![a-z0-9])'t(?=[a-z])~", "~'~", '~[^a-z0-9]+~'], ['t-', '', '-'], Str::lower(Str::ascii($part[0])),
        ), mb_scrub($name));

        return trim((string) $slug, '-');
    }

    /** An address of before the change as it is now, for figures that were kept with it. Any other address stays. */
    public static function current(string $path): string
    {
        return preg_match('~^/?'.self::OLD_FOLDER.'/(.+)$~isD', $path, $found) === 1 ? self::of($found[1]) : $path;
    }

    public static function shown(string $name): string
    {
        return (string) preg_replace('~^'.self::OLD_FOLDER.'(?=[_-])~', self::FOLDER, $name);
    }

    /** The name for the table. */
    public static function stored(string $shown): string
    {
        return str_starts_with($shown, self::SHOWN) ? Page::LOCATION.substr($shown, strlen(self::SHOWN)) : $shown;
    }
}
