<?php

namespace App\Domains\Site;

/**
 * One public page, ready to draw: the Vue component, its data and what belongs in <head>.
 *
 * The shape of $props per component is in frontend/src/site/model.ts.
 *
 * @phpstan-import-type Company from CompanyDetails
 */
final readonly class SitePage
{
    /**
     * @param  array<string, mixed>  $props
     * @param  array{title: string, description: string|null, keywords: string|null, author: string|null}  $seo
     * @param  array{company: Company, services: list<array{path: string, label: string}>, locations: list<array{path: string, label: string}>}  $footer
     */
    public function __construct(
        public string $component,
        public array $props,
        public array $seo,
        public array $footer,
        /** The component of the ordinary page; other than $component for a page of the page builder. */
        public ?string $kind = null,
        /** @var array<string, mixed>|null What search engines may know of it, in the shape of the $props of $kind; null: $props */
        public ?array $facts = null,
    ) {}

    /** The large photo at the top. */
    public function photo(): ?string
    {
        $photo = data_get($this->props, 'hero.image') ?? data_get($this->props, 'banner.image') ?? data_get($this->props, 'blocks.0.image');

        return is_string($photo) && $photo !== '' ? $photo : null;
    }
}
