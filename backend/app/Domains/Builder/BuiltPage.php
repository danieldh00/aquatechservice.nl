<?php

namespace App\Domains\Builder;

use App\Domains\Site\RichHtml;
use App\Domains\Site\SiteLists;
use App\Domains\Site\SitePage;

/**
 * What visitors get of the blocks of a page (frontend/src/pages/BuiltPage.vue). The lists of services, projects, reviews
 * and so on come from their own tables, so a new project shows up without touching the page.
 */
final class BuiltPage
{
    /** The old templates print the text of these blocks inside a <p>, the other texts without one: see RichHtml. */
    private const array IN_PARAGRAPH = ['hero', 'intro', 'photo-text', 'photo-blocks', 'contact'];

    /** Fields that show nothing by themselves. */
    private const array NOT_CONTENT = ['alt', 'link', 'button', 'side', 'subtitle'];

    /** @param  list<array<string, mixed>>  $stored */
    public static function make(SitePage $page, array $stored): SitePage
    {
        // Cleaned again: what is in the database is never the only defence.
        $blocks = array_values(array_filter(array_map(self::shown(...), Blocks::clean($stored))));
        $facts = self::facts($blocks);

        return new SitePage('BuiltPage', ['blocks' => $blocks], $page->seo, $page->footer, $page->component, $facts);
    }

    /**
     * One block for the page; null when visitors see nothing of it.
     *
     * @param  array<string, mixed>  $block  From Blocks::clean()
     * @return array<string, mixed>|null
     */
    private static function shown(array $block): ?array
    {
        $type = is_string($block['type']) ? $block['type'] : '';
        $look = is_array($block['look'] ?? null) ? $block['look'] : [];
        if (($look['pc'] ?? true) === false && ($look['phone'] ?? true) === false) {
            return null;
        }
        $list = match ($type) {
            'services' => SiteLists::services(),
            'projects', 'project-slider' => SiteLists::projects(),
            'reviews' => SiteLists::reviews(),
            'steps' => SiteLists::steps(),
            'locations' => SiteLists::locations(),
            default => null,
        };
        $rules = Blocks::KINDS[$type];
        $fields = self::fields($type, $rules, $block);
        // The kinds without fields, the ones with a form and white space always show something.
        $always = $rules === [] || in_array($type, ['contact', 'contact-form', 'space'], true);
        if ($list === [] || ($list === null && ! $always && ! self::hasContent($rules, $block))) {
            return null;
        }

        return ['type' => $type, ...$fields, ...($list === null ? [] : ['list' => $list]), ...($look === [] ? [] : ['look' => $look])];
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<array-key, mixed>  $given
     * @return array<string, mixed>
     */
    private static function fields(string $type, array $rules, array $given): array
    {
        $shown = [];
        foreach ($rules as $name => $rule) {
            $value = $given[$name] ?? '';
            if (is_array($rule) && is_array($rule['fields'] ?? null)) {
                $items = array_filter(is_array($value) ? $value : [], static fn (mixed $item): bool => is_array($item) && self::hasContent($rule['fields'], $item));
                $shown[$name] = array_values(array_map(static fn (array $item): array => self::fields($type, $rule['fields'], $item), $items));

                continue;
            }
            $text = is_string($value) ? $value : '';
            $shown[$name] = match (true) {
                $rule === 'image' => SiteLists::image($text),
                // A heading prints its HTML as it is.
                $rule === 'html' && $name === 'title' => $text,
                $rule === 'html' && $name === 'html' && in_array($type, self::IN_PARAGRAPH, true) => RichHtml::inParagraph($text),
                $rule === 'html' => RichHtml::block(trim($text)),
                default => $text,
            };
        }

        return $shown;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<array-key, mixed>  $given
     */
    private static function hasContent(array $rules, array $given): bool
    {
        foreach ($rules as $name => $rule) {
            $value = $given[$name] ?? '';
            if (in_array($name, self::NOT_CONTENT, true)) {
                continue;
            }
            if (is_array($value)) {
                foreach ($value as $item) {
                    if (is_array($rule) && is_array($rule['fields'] ?? null) && is_array($item) && self::hasContent($rule['fields'], $item)) {
                        return true;
                    }
                }
            } elseif (is_string($value) && ($rule === 'html' ? ! Html::isEmpty($value) : $value !== '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * What StructuredData may tell search engines: only what is really on the page.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    private static function facts(array $blocks): array
    {
        $first = static fn (string $type): ?array => array_find($blocks, static fn (array $block): bool => $block['type'] === $type);

        return array_filter([
            'hero' => $first('hero'),
            'banner' => $first('banner'),
            'details' => ['openingHours' => $first('contact')['hours'] ?? null],
            'pages' => $first('locations')['list'] ?? null,
        ]);
    }
}
