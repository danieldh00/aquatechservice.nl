<?php

namespace App\Domains\Seo;

/** One page as the site shows it, with for every part the field of the CMS it comes from. */
final readonly class ContentPage
{
    /**
     * @param  string  $key  "page:12"
     * @param  string|null  $path  Its address, not encoded; null when no list or menu of the site leads to it
     * @param  string|null  $shows  Name of the other page that its address shows
     * @param  string|null  $title  For the <title>; null when it has none of its own
     * @param  list<array{place: string, html: string}>  $texts
     * @param  list<array{place: string, path: string}>  $images  Path inside /storage/
     * @param  bool|null  $onSitemap  What was chosen for a page that no list has by itself, see SitemapChoiceController
     * @param  string|null  $ownAddress  Where such a page can be seen already
     * @param  list<array{name: string, label: string}>  $textFields  The fields of its form with a text that visitors see
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $editPath,
        public ?string $path,
        public ?string $shows,
        public ?string $title,
        public string $titlePlace,
        public ?string $description,
        public string $heading,
        public array $texts,
        public array $images,
        public ?bool $onSitemap = null,
        public ?string $ownAddress = null,
        public array $textFields = [],
    ) {}
}
