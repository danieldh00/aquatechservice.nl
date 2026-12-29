<?php

namespace App\Domains\Builder;

use App\Domains\Site\Models\Page;

/**
 * The blocks that the page builder starts with: an ordinary page as it looks now. DatabasePages and the pages in
 * frontend/src/pages/ say what is on it; PageBuilderTest checks that the texts and images are the same.
 */
final class StartBlocks
{
    /** @return list<array<string, mixed>> */
    public static function of(Page $page): array
    {
        $banner = ['type' => 'banner', 'title' => $page->title, 'image' => $page->image1];
        $intro = ['type' => 'intro', 'title' => e($page->title2), 'html' => $page->text1];

        return Blocks::clean(match ($page->name) {
            'about' => [
                $banner,
                [
                    'type' => 'photo-text', 'subtitle' => $page->title2, 'title' => $page->title3, 'html' => $page->text1,
                    'image' => $page->image2, 'alt' => 'Over ons', 'button' => 'Onze diensten', 'link' => '/diensten',
                ],
                ['type' => 'intro', 'title' => $page->text2, 'html' => $page->text3, 'image' => $page->image3, 'alt' => 'Over AquaTech Service'],
            ],
            'services' => [
                $banner,
                [...$intro, 'button' => 'Meer over ons', 'link' => '/over-ons'],
                ['type' => 'services'],
                ['type' => 'steps'],
                self::contactForm(),
            ],
            'projects' => [$banner, [...$intro, 'button' => 'Contact opnemen', 'link' => '/contact'], ['type' => 'projects']],
            'delivery_products' => [
                $banner,
                [...$intro, 'button' => 'Bekijk onze diensten', 'link' => '/diensten'],
                ['type' => 'heading', 'title' => $page->text2],
                ['type' => 'photo-blocks', 'items' => array_map(
                    static fn (array $item): array => ['image' => $item[0], 'alt' => 'Service blok', 'html' => $item[1]],
                    [[$page->image1, $page->text3], [$page->image2, $page->text4], [$page->image3, $page->text5]],
                )],
            ],
            'sitemap' => [$banner, ['type' => 'locations']],
            'contact', 'quotation' => [$banner, [
                'type' => 'contact', 'title' => $page->text2, 'html' => $page->text3, 'address' => $page->text4, 'contact' => $page->text5,
                'hours' => $page->text6,
                'formTitle' => $page->name === 'contact' ? 'Vul het contacformulier in' : 'Vul het offerte aanvraag formulier in',
            ]],
            default => self::landing($page),
        });
    }

    /**
     * The homepage and the location pages: texts of their own, images of the homepage.
     *
     * @return list<array<string, mixed>>
     */
    private static function landing(Page $page): array
    {
        $home = $page->name === Page::HOME ? $page : Page::query()->where('name', Page::HOME)->firstOrFail();

        return [
            [
                'type' => 'hero', 'title' => $page->title, 'html' => $page->text1, 'button' => 'Contact opnemen', 'link' => '/contact',
                'image' => $home->image1, 'items' => array_map(static fn (?string $image): array => ['image' => $image], [$home->image2, $home->image3, $home->image4]),
            ],
            ['type' => 'intro', 'title' => e($page->title2), 'html' => $page->text2, 'button' => 'Meer over ons', 'link' => '/over-ons'],
            [
                'type' => 'between', 'title' => $page->title3, 'html' => $page->text3, 'image' => $home->image5,
                'button' => 'Meer informatie?', 'link' => '/contact',
            ],
            ['type' => 'heading', 'title' => 'Waar wij gespecialiseerd in zijn', 'html' => $page->text4],
            ['type' => 'services'],
            ['type' => 'reviews', 'title' => 'Tevreden klanten'],
            ['type' => 'usps'],
            ['type' => 'steps'],
            ...($page->name === Page::HOME ? [['type' => 'project-slider', 'title' => 'Bekijk onze projecten!']] : []),
            self::contactForm(),
        ];
    }

    /** @return array<string, mixed> */
    private static function contactForm(): array
    {
        return ['type' => 'contact-form', 'subtitle' => 'Contact', 'title' => 'Laat je gegevens achter voor een vrijblijvend advies gesprek'];
    }
}
