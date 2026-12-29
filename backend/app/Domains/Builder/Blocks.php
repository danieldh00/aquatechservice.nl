<?php

namespace App\Domains\Builder;

/**
 * The blocks of the page builder: which kinds there are, which fields each has, and the cleaning of what an editor sends.
 * Everything that is not described here is dropped. frontend/src/cms/builder/editor-blocks.ts has the same kinds for the
 * settings panel; PageBuilderTest compares the two.
 *
 * @phpstan-type Rules array<string, int|string|array{max: int, fields: array<string, int|string>}>
 */
final class Blocks
{
    public const int MAX_BLOCKS = 40;

    /** Of all blocks of a page together, in bytes. */
    public const int MAX_SIZE = 1_500_000;

    /** Path inside /storage/, as the image columns of the site hold it. */
    public const string IMAGE = '~^images/[\w(][\w .()-]{0,200}\.(?:jpe?g|png|webp|gif)$~Di';

    /** A page has these at most once: they hold a form, or a second one would only repeat the first. */
    public const array ONCE = ['services', 'projects', 'project-slider', 'reviews', 'usps', 'steps', 'contact-form', 'contact', 'locations'];

    /** Blocks that may get a background; the others have a picture or a background of their own. */
    public const array WITH_BACKGROUND = ['intro', 'heading', 'text', 'image', 'split', 'columns', 'faq', 'gallery'];

    public const array BACKGROUNDS = ['wit', 'grijs', 'groen', 'blauw'];

    public const array SPACES = ['klein', 'ruim'];

    /**
     * The kinds of blocks, with for every field its rule: a number is a text of at most that length, `html`, `image` and
     * `link` speak for themselves, `a|b` is a choice (the first one when it is something else) and an array with
     * `max` and `fields` is a list of items.
     */
    public const array KINDS = [
        'hero' => ['title' => 200, 'html' => 'html', 'button' => 60, 'link' => 'link', 'image' => 'image', 'items' => ['max' => 6, 'fields' => ['image' => 'image']]],
        'banner' => ['title' => 200, 'image' => 'image'],
        'intro' => ['title' => 'html', 'html' => 'html', 'button' => 60, 'link' => 'link', 'image' => 'image', 'alt' => 200],
        'photo-text' => ['subtitle' => 200, 'title' => 200, 'html' => 'html', 'button' => 60, 'link' => 'link', 'image' => 'image', 'alt' => 200],
        'between' => ['title' => 200, 'html' => 'html', 'button' => 60, 'link' => 'link', 'image' => 'image'],
        'heading' => ['title' => 'html', 'html' => 'html'],
        'photo-blocks' => ['items' => ['max' => 24, 'fields' => ['image' => 'image', 'alt' => 200, 'html' => 'html']]],
        'services' => [],
        'projects' => [],
        'project-slider' => ['title' => 200],
        'reviews' => ['title' => 200],
        'usps' => [],
        'steps' => [],
        'contact-form' => ['subtitle' => 60, 'title' => 200, 'image' => 'image'],
        'contact' => ['title' => 'html', 'html' => 'html', 'address' => 'html', 'contact' => 'html', 'hours' => 'html', 'formTitle' => 200],
        'locations' => [],
        'text' => ['html' => 'html'],
        'image' => ['image' => 'image', 'alt' => 200, 'caption' => 300, 'link' => 'link'],
        'split' => ['title' => 200, 'html' => 'html', 'button' => 60, 'link' => 'link', 'image' => 'image', 'alt' => 200, 'side' => 'rechts|links'],
        'columns' => ['items' => ['max' => 4, 'fields' => ['title' => 200, 'text' => 1000]]],
        'faq' => ['title' => 200, 'items' => ['max' => 40, 'fields' => ['question' => 300, 'answer' => 3000]]],
        'cta' => ['title' => 200, 'text' => 600, 'button' => 60, 'link' => 'link'],
        'gallery' => ['items' => ['max' => 40, 'fields' => ['image' => 'image', 'alt' => 200]]],
        'space' => ['size' => 'normaal|klein|ruim'],
    ];

    /**
     * The blocks as they are stored. What is empty stays, because a draft may be unfinished; visitors do not see it.
     *
     * @param  array<array-key, mixed>  $raw
     * @return list<array<string, mixed>>
     *
     * @throws BuilderRefused
     */
    public static function clean(array $raw): array
    {
        if (count($raw) > self::MAX_BLOCKS) {
            throw new BuilderRefused('too_many_blocks', 'Een pagina kan hoogstens '.self::MAX_BLOCKS.' blokken hebben.');
        }
        $blocks = $seen = [];
        foreach ($raw as $given) {
            $type = is_array($given) ? ($given['type'] ?? null) : null;
            if (! is_array($given) || ! is_string($type) || ! isset(self::KINDS[$type]) || (isset($seen[$type]) && in_array($type, self::ONCE, true))) {
                continue;
            }
            $seen[$type] = true;
            $look = self::look($type, $given['look'] ?? null);
            $blocks[] = ['type' => $type, ...self::fields(self::KINDS[$type], $given), ...($look === [] ? [] : ['look' => $look])];
        }
        if (strlen(json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > self::MAX_SIZE) {
            throw BuilderRefused::tooLarge();
        }

        return $blocks;
    }

    /** One line or more of plain text, without control characters. */
    public static function text(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            return '';
        }
        $text = str_replace(["\r\n", "\r"], "\n", mb_scrub($value, 'UTF-8'));

        return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text)), 0, $max);
    }

    /**
     * @param  Rules  $rules
     * @param  array<array-key, mixed>  $given
     * @return array<string, mixed>
     */
    private static function fields(array $rules, array $given): array
    {
        $fields = [];
        foreach ($rules as $name => $rule) {
            $value = $given[$name] ?? null;
            $fields[$name] = match (true) {
                is_int($rule) => self::text($value, $rule),
                $rule === 'html' => is_string($value) ? Html::clean(str_replace("\0", '', mb_scrub($value, 'UTF-8'))) : '',
                $rule === 'image' => is_string($value) && preg_match(self::IMAGE, $value) === 1 ? $value : '',
                $rule === 'link' => Html::link(self::text($value, 1000)),
                is_array($rule) => self::items($rule['fields'], $rule['max'], $value),
                default => self::choice(explode('|', $rule), $value),
            };
        }

        return $fields;
    }

    /** @param  non-empty-list<string>  $choices */
    private static function choice(array $choices, mixed $value): string
    {
        return is_string($value) && in_array($value, $choices, true) ? $value : $choices[0];
    }

    /**
     * @param  Rules  $rules
     * @return list<array<string, mixed>>
     */
    private static function items(array $rules, int $max, mixed $value): array
    {
        $items = array_filter(array_slice(is_array($value) ? array_values($value) : [], 0, $max), is_array(...));

        return array_values(array_map(static fn (array $item): array => self::fields($rules, $item), $items));
    }

    /**
     * Only what differs from the normal look: background, space above and below, hidden on a pc or a phone.
     *
     * @return array{bg?: string, space?: string, pc?: false, phone?: false}
     */
    private static function look(string $type, mixed $given): array
    {
        $given = is_array($given) ? $given : [];
        $look = [];
        if (in_array($given['bg'] ?? null, self::BACKGROUNDS, true) && in_array($type, self::WITH_BACKGROUND, true)) {
            $look['bg'] = $given['bg'];
        }
        if (in_array($given['space'] ?? null, self::SPACES, true) && $type !== 'space') {
            $look['space'] = $given['space'];
        }
        foreach (['pc', 'phone'] as $device) {
            if (($given[$device] ?? null) === false) {
                $look[$device] = false;
            }
        }

        return $look;
    }
}
