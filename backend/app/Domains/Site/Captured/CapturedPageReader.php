<?php

namespace App\Domains\Site\Captured;

use App\Domains\Site\RichHtml;
use App\Domains\Site\SitePage;
use LogicException;

/** Turns a captured page into the data of its Vue page. */
final readonly class CapturedPageReader
{
    private const string BACKGROUND = "~url\\('([^']*)'\\)~";

    private const string HEADING = '~<h1[^>]*><b>(.*?)</b></h1>~s';

    private const string LINK = '~<a href="([^"]*)"~';

    public function read(string $path, Source $page): SitePage
    {
        [$component, $props] = match (true) {
            $path === '' => ['HomePage', [...$this->landing($page), 'projects' => $this->tiles($page, 'service_block_inner works_inner')]],
            $path === 'over-ons' => ['AboutPage', $this->about($page)],
            $path === 'diensten' => ['ServicesPage', [
                ...$this->banner($page),
                'intro' => $this->intro($page),
                'services' => $this->tiles($page, 'service_block_inner'),
                'steps' => $this->steps($page),
            ]],
            $path === 'projecten' => ['ProjectsPage', [
                ...$this->banner($page),
                'intro' => $this->intro($page),
                'projects' => $this->tiles($page, 'service_block_inner'),
            ]],
            $path === 'levering-producten' => ['ProductsPage', [
                ...$this->banner($page),
                'intro' => $this->intro($page),
                ...$this->blocks($page),
            ]],
            $path === 'contact', $path === 'offerte-aanvragen' => ['ContactPage', [
                ...$this->banner($page),
                'intro' => $this->intro($page),
                'details' => $this->contactDetails($page),
                'formTitle' => $page->text('~fa-address-book"></i>(.*?)</h5>~s'),
            ]],
            $path === 'sitemap' => ['SitemapPage', [...$this->banner($page), 'pages' => $this->sitemap($page)]],
            str_starts_with($path, 'diensten/') => ['ServicePage', [
                ...$this->banner($page),
                'intro' => $this->intro($page),
                ...$this->blocks($page),
            ]],
            str_starts_with($path, 'project/') => ['ProjectPage', [
                ...$this->banner($page),
                'intro' => $this->intro($page),
                'photos' => $this->photos($page),
            ]],
            str_starts_with($path, 'hvtberegening/') => ['LocationPage', $this->landing($page)],
            default => throw new LogicException("No page type for /{$path}"),
        };

        return new SitePage($component, $props, $this->seo($page), $this->footer($page));
    }

    /** @return array{title: string, description: string|null, keywords: string|null, author: string|null} */
    private function seo(Source $page): array
    {
        return [
            'title' => $page->text('~<title>(.*?)</title>~s'),
            'description' => $page->optionalText('~<meta name="description" content="([^"]*)"~'),
            'keywords' => $page->optionalText('~<meta name="keywords" content="([^"]*)"~'),
            'author' => $page->optionalText('~<meta name="author" content="([^"]*)"~'),
        ];
    }

    /** @return array{services: list<array{path: string, label: string}>, locations: list<array{path: string, label: string}>} */
    private function footer(Source $page): array
    {
        $links = ['services' => [], 'locations' => []];
        foreach ($page->part('~<h5>Diensten</h5>(.*?)</div>~s')->parts('~(<a .*?</a>)~s') as $link) {
            $path = $link->path(self::LINK);
            $kind = str_starts_with($path, '/diensten/') ? 'services' : 'locations';
            $links[$kind][] = ['path' => $path, 'label' => $link->text('~>(.*)</a>~s')];
        }

        return $links;
    }

    /**
     * The homepage and the location pages.
     *
     * @return array<string, mixed>
     */
    private function landing(Source $page): array
    {
        $hero = $page->part('~<div class="banner_inner">(.*?)<script>~s');
        $between = $page->part('~(<div class="between_block".*?<a [^>]*class="button">)~s');
        $specialities = $page->part('~<div class="service_title_inner">(.*?)</div>\s*</div>~s');

        return [
            'hero' => [
                'title' => $hero->text('~<h1[^>]*>(.*?)</h1>~s'),
                'text' => RichHtml::inParagraph($hero->required('~</h1>\s*<p>(.*)</p>\s*<a ~s')),
                'image' => $hero->path(self::BACKGROUND),
                'slides' => array_map(
                    static fn (Source $slide): string => $slide->path(self::BACKGROUND),
                    $hero->parts('~<div class="right" (style="[^"]*")~'),
                ),
            ],
            'intro' => $this->intro($page),
            'between' => [
                'title' => $between->text('~<h1>(.*?)</h1>~s'),
                'text' => RichHtml::block(trim($between->required('~</h1>(.*)<a ~s'))),
                'image' => $between->path(self::BACKGROUND),
            ],
            'specialities' => [
                'title' => $specialities->text('~<h1>(.*?)</h1>~s'),
                'text' => RichHtml::block(trim($specialities->required('~</h1>(.*)~s'))),
            ],
            'services' => $this->tiles($page, 'service_block_inner'),
            'reviews' => array_map(static fn (Source $review): array => [
                'text' => $review->text('~<h1>(.*?)</h1>~s'),
                'author' => $review->text('~<p>(.*?)</p>~s'),
            ], $page->parts('~<div class="review">(.*?)</div>~s')),
            'steps' => $this->steps($page),
        ];
    }

    /** @return array{banner: array{title: string, image: string}} */
    private function banner(Source $page): array
    {
        $banner = $page->part('~(<div class="page_banner".*?</h1>)~s');

        return ['banner' => [
            'title' => $banner->text('~<h1>(.*?)</h1>~s'),
            'image' => $banner->path(self::BACKGROUND),
        ]];
    }

    /** @return array{title: string, text: RichHtml} */
    private function intro(Source $page): array
    {
        $block = $page->part('~<div class="text_block2_inner">(.*?)(?:<br>\s*<(?:a|img) |<div class="contact_items">)~s');

        return [
            'title' => $block->required(self::HEADING),
            'text' => RichHtml::inParagraph($block->required('~<div class="right">\s*<p>(.*)</p>~s')),
        ];
    }

    /** @return array<string, mixed> */
    private function about(Source $page): array
    {
        $about = $page->part('~<div class="home_about_inner">(.*?)<br>\s*<a ~s');

        return [
            ...$this->banner($page),
            'about' => [
                'subtitle' => $about->text('~<h5>(.*?)</h5>~s'),
                'title' => $about->text('~<h1>(.*?)</h1>~s'),
                'text' => RichHtml::inParagraph($about->required('~</h1>\s*<p>(.*)</p>~s')),
                'image' => $about->path('~<img src="([^"]*)"~'),
            ],
            'intro' => $this->intro($page),
            'image' => $page->path('~<br>\s*<img src="([^"]*)" alt="Over AquaTech Service"~'),
        ];
    }

    /** @return list<array{path: string, image: string, title: string}> */
    private function tiles(Source $page, string $class): array
    {
        return array_map(static fn (Source $tile): array => [
            'path' => $tile->path(self::LINK),
            'image' => $tile->path(self::BACKGROUND),
            'title' => $tile->text('~<h1>(.*?)</h1>~s'),
        ], $page->part("~<div class=\"{$class}\">(.*?</a>)\\s*</div>~s")->parts('~(<a .*?</a>)~s'));
    }

    /** @return list<array{title: string, text: string}> */
    private function steps(Source $page): array
    {
        return array_map(static fn (Source $step): array => [
            'title' => $step->text('~<div class="title">(.*?)</div>~s'),
            'text' => $step->text('~<div class="desc">(.*?)</div>~s'),
        ], $page->parts('~<div class="step">(.*?<div class="desc">.*?</div>)~s'));
    }

    /**
     * The image blocks at the bottom of a service page, with their heading.
     *
     * @return array{blocksTitle: string, blocks: list<array{image: string, text: RichHtml}>}
     */
    private function blocks(Source $page): array
    {
        return [
            'blocksTitle' => $page->required('~<div class="service_title_inner">\s*<h1>(.*?)</h1>\s*</div>~s'),
            'blocks' => array_map(static fn (Source $block): array => [
                'image' => $block->path('~<img src="([^"]*)"~'),
                'text' => RichHtml::inParagraph($block->required('~<p>(.*)</p>~s')),
            ], $page->parts('~<div class="service_blocks_bottom_inner_item">(.*?)</div>~s')),
        ];
    }

    /** @return list<array{image: string, text: RichHtml}> */
    private function photos(Source $page): array
    {
        return array_map(
            static fn (Source $photo): array => [
                'image' => $photo->path('~<img src="([^"]*)"~'),
                'text' => RichHtml::inParagraph($photo->required('~<p>(.*)</p>~s')),
            ],
            $page->parts('~data-lightbox="project-gallery"[^>]*>(.*?)</a>~s'),
        );
    }

    /** @return array{address: RichHtml, contact: RichHtml, openingHours: RichHtml} */
    private function contactDetails(Source $page): array
    {
        $detail = static fn (string $icon): RichHtml => RichHtml::block(
            trim($page->required("~{$icon}\"></i>[^<]*</h5>(.*?)</div>~s")),
        );

        return [
            'address' => $detail('fa-location-dot'),
            'contact' => $detail('fa-phone'),
            'openingHours' => $detail('fa-clock'),
        ];
    }

    /** @return list<array{path: string, title: string, text: string}> */
    private function sitemap(Source $page): array
    {
        return array_map(static fn (Source $link): array => [
            'path' => $link->path(self::LINK),
            'title' => $link->text('~<b>(.*?)</b>~s'),
            'text' => $link->text('~<p>(.*?)</p>~s'),
        ], $page->part('~<div class="sitemap_inner">(.*?)</div>~s')->parts('~(<a .*?</a>)~s'));
    }
}
