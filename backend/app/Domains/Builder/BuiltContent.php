<?php

namespace App\Domains\Builder;

/**
 * The texts and images of a built page for the SEO tips, with the place where to change them.
 *
 * @phpstan-import-type Rules from Blocks
 */
final class BuiltContent
{
    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array{texts: list<array{place: string, html: string}>, images: list<array{place: string, path: string}>}
     */
    public static function of(array $blocks): array
    {
        $texts = $images = [];
        foreach (Blocks::clean($blocks) as $number => $block) {
            $place = 'Paginabouwer, blok '.($number + 1);
            $rules = Blocks::KINDS[is_string($block['type']) ? $block['type'] : ''] ?? [];
            foreach (self::values($rules, $block) as [$rule, $value]) {
                if ($rule === 'image') {
                    $images[] = ['place' => $place, 'path' => $value];
                } elseif ($rule === 'html' || is_int($rule)) {
                    $texts[] = ['place' => $place, 'html' => $rule === 'html' ? $value : e($value)];
                }
            }
        }

        return ['texts' => $texts, 'images' => $images];
    }

    /**
     * @param  Rules  $rules
     * @param  array<array-key, mixed>  $given
     * @return list<array{mixed, string}> What is filled in, each with its rule
     */
    private static function values(array $rules, array $given): array
    {
        $values = [];
        foreach ($rules as $name => $rule) {
            $value = $given[$name] ?? null;
            if (is_string($value) && $value !== '' && $name !== 'alt') {
                $values[] = [$rule, $value];
            }
            if (is_array($rule) && is_array($value)) {
                foreach ($value as $item) {
                    array_push($values, ...self::values($rule['fields'], is_array($item) ? $item : []));
                }
            }
        }

        return $values;
    }
}
