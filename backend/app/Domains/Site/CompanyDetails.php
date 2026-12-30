<?php

namespace App\Domains\Site;

use App\Domains\Settings\Settings;

/**
 * The facts of the company that every page shows, from Instellingen, Footer en bedrijfsgegevens. The header, the footer, the
 * contact block and the structured data all use these.
 *
 * @phpstan-type Company array{phone: string, tel: string, email: string, street: string, postcode: string, city: string, kvk: string, social: list<array{icon: string, name: string, url: string}>, pages: list<array{path: string, label: string}>, documents: list<array{path: string, label: string}>}
 */
final readonly class CompanyDetails
{
    /** @return Company */
    public static function shown(): array
    {
        $settings = app(Settings::class);
        $whatsApp = ltrim(self::international($settings->get(Settings::WHATSAPP)), '+');
        $social = [
            ['icon' => 'fa-instagram', 'name' => 'Instagram', 'url' => $settings->get(Settings::INSTAGRAM)],
            ['icon' => 'fa-facebook-f', 'name' => 'Facebook', 'url' => $settings->get(Settings::FACEBOOK)],
            ['icon' => 'fa-linkedin-in', 'name' => 'LinkedIn', 'url' => $settings->get(Settings::LINKEDIN)],
            ['icon' => 'fa-whatsapp', 'name' => 'WhatsApp', 'url' => $whatsApp === '' ? '' : "https://wa.me/{$whatsApp}"],
        ];

        return [
            'phone' => $settings->get(Settings::PHONE),
            'tel' => self::digits($settings->get(Settings::PHONE)),
            'email' => $settings->get(Settings::EMAIL),
            'street' => $settings->get(Settings::STREET),
            'postcode' => $settings->get(Settings::POSTCODE),
            'city' => $settings->get(Settings::CITY),
            'kvk' => $settings->get(Settings::KVK),
            'social' => array_values(array_filter($social, static fn (array $account): bool => $account['url'] !== '')),
            'pages' => self::links($settings->get(Settings::FOOTER_PAGES)),
            'documents' => self::links($settings->get(Settings::FOOTER_DOCUMENTS)),
        ];
    }

    /**
     * One link per line: "text | address".
     *
     * @return list<array{path: string, label: string}>
     */
    public static function links(string $lines): array
    {
        $links = [];
        foreach (explode("\n", $lines) as $line) {
            if (trim($line) !== '') {
                [$label, $path] = [...explode('|', $line, 2), ''];
                $links[] = ['path' => trim($path), 'label' => trim($label)];
            }
        }

        return $links;
    }

    /** What a phone dials: only digits, with a plus in front when it was there. */
    public static function digits(string $phone): string
    {
        return (string) preg_replace('/(?!^\+)\D/', '', trim($phone));
    }

    /** A Dutch number with +31. */
    public static function international(string $phone): string
    {
        return (string) preg_replace('/^0/', '+31', self::digits($phone));
    }
}
