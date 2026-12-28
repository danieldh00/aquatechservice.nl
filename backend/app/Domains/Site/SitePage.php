<?php

namespace App\Domains\Site;

/**
 * One public page, ready to draw: the Vue component, its data and what belongs in <head>.
 *
 * The shape of $props per component is in frontend/src/site/model.ts.
 */
final readonly class SitePage
{
    /**
     * @param  array<string, mixed>  $props
     * @param  array{title: string, description: string|null, keywords: string|null, author: string|null}  $seo
     * @param  array{services: list<array{path: string, label: string}>, locations: list<array{path: string, label: string}>}  $footer
     */
    public function __construct(
        public string $component,
        public array $props,
        public array $seo,
        public array $footer,
    ) {}
}
