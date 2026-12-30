<?php

namespace App\Domains\Site;

/**
 * The company and the page for search engines and AI assistants, as JSON-LD of schema.org. It is in <head> of the document
 * only, visitors see nothing of it.
 *
 * Google wants only what a visitor can read on the same page, so nothing here may come from anywhere else. The company
 * facts are those of the footer (CompanyDetails).
 * The reviews stay out: Google does not accept reviews of a company on its own site.
 */
final class StructuredData
{
    private const string NAME = 'Aquatech Service';

    private const string OTHER_NAME = 'Aqua Tech Service';

    private const array DAYS = [
        'ma' => 'Monday',
        'di' => 'Tuesday',
        'wo' => 'Wednesday',
        'do' => 'Thursday',
        'vr' => 'Friday',
        'za' => 'Saturday',
        'zo' => 'Sunday',
    ];

    /**
     * Safe to print inside a <script>.
     *
     * @param  string  $url  The canonical address of the page.
     */
    public static function json(SitePage $page, string $origin, string $url): string
    {
        return json_encode(
            ['@context' => 'https://schema.org', '@graph' => self::graph($page, $origin, $url)],
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /** @return list<array<string, mixed>> */
    private static function graph(SitePage $page, string $origin, string $url): array
    {
        $company = [
            '@id' => "{$origin}/#bedrijf",
            ...self::company($page),
            'url' => $origin,
            'logo' => "{$origin}/img/logo.png",
            'makesOffer' => array_map(static fn (array $service): array => [
                '@type' => 'Offer',
                'itemOffered' => ['@type' => 'Service', 'name' => $service['label'], 'url' => $origin.$service['path']],
            ], $page->footer['services']),
        ];
        $provider = ['@id' => $company['@id']];
        $title = self::text($page, 'hero.title') ?: self::text($page, 'banner.title');
        $service = array_filter([
            '@type' => 'Service',
            'name' => $title,
            'description' => $page->seo['description'],
            'url' => $url,
            'provider' => $provider,
        ]);

        switch ($page->kind ?? $page->component) {
            case 'HomePage':
                return [$company, [
                    '@type' => 'WebSite',
                    '@id' => "{$origin}/#website",
                    'name' => self::NAME,
                    'alternateName' => self::OTHER_NAME,
                    'url' => $origin,
                    'inLanguage' => 'nl',
                    'publisher' => $provider,
                ]];
            case 'ServicePage':
                $image = self::text($page, 'banner.image');

                return [$company, $image === '' ? $service : [...$service, 'image' => $origin.$image]];
            case 'LocationPage':
                $place = self::place($title);

                return [$company, $place === null ? $service : [...$service, 'areaServed' => $place]];
            case 'SitemapPage':
                $places = array_filter(array_map(self::place(...), self::titles($page)));

                return [[...$company, 'areaServed' => array_values(array_unique($places, SORT_REGULAR))]];
            case 'ContactPage':
                $text = data_get($page->facts ?? $page->props, 'details.openingHours');
                $hours = $text instanceof RichHtml ? self::openingHours($text->html) : [];

                return [$hours === [] ? $company : [...$company, 'openingHoursSpecification' => $hours]];
            default:
                return [$company];
        }
    }

    /** @return array<string, mixed> */
    private static function company(SitePage $page): array
    {
        $company = $page->footer['company'];
        // WhatsApp is a phone number, not a page about the company.
        $accounts = array_filter($company['social'], static fn (array $account): bool => $account['name'] !== 'WhatsApp');

        return array_filter([
            // An installer of irrigation has no type of its own.
            '@type' => 'HomeAndConstructionBusiness',
            'name' => self::NAME,
            'alternateName' => self::OTHER_NAME,
            'telephone' => CompanyDetails::international($company['phone']),
            'email' => $company['email'],
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $company['street'],
                'postalCode' => $company['postcode'],
                'addressLocality' => $company['city'],
                'addressCountry' => 'NL',
            ],
            'identifier' => ['@type' => 'PropertyValue', 'propertyID' => 'KvK', 'value' => $company['kvk']],
            'sameAs' => array_column($accounts, 'url'),
        ]);
    }

    private static function text(SitePage $page, string $key): string
    {
        $value = data_get($page->facts ?? $page->props, $key);

        return is_string($value) ? $value : '';
    }

    /** @return list<string> */
    private static function titles(SitePage $page): array
    {
        $titles = data_get($page->facts ?? $page->props, 'pages.*.title');

        return is_array($titles) ? array_values(array_filter($titles, is_string(...))) : [];
    }

    /**
     * The place in the title of a location page, such as "Beregening 't Harde" or "Waterbron Epe en omgeving". Null for a
     * page about something else ("Bronpomp laten aanleggen?").
     *
     * @return array{'@type': string, name: string}|null
     */
    private static function place(string $title): ?array
    {
        return preg_match("/^(?:Beregening|Waterbron) ((?:'t )?\p{Lu}.*?)(?: en omgeving)?$/u", trim($title), $match) === 1
            ? ['@type' => 'Place', 'name' => $match[1]]
            : null;
    }

    /**
     * The opening hours are free text in the admin, with lines such as "Op ma t/m vr zijn we open van 07:00 uur tot 17:00
     * uur." Wrong hours are worse than none: a line with a time that does not look like this gives nothing at all.
     *
     * @return list<array<string, mixed>>
     */
    private static function openingHours(string $html): array
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('~<br[^>]*>|</p>~i', "\n", $html)));
        $names = implode('|', array_keys(self::DAYS));
        $day = "({$names})(?:\p{L}*dag)?";
        $hours = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', $line));
            if (preg_match('/\d/', $line) !== 1) {
                continue;
            }
            $pattern = "~^(?:op )?{$day}(?: t/m {$day})? (?:zijn we open )?van (\d\d:\d\d)(?: uur)? tot (\d\d:\d\d)(?: uur)?\.?$~iu";
            if (preg_match($pattern, $line, $match) !== 1) {
                return [];
            }
            $order = array_keys(self::DAYS);
            $first = (int) array_search(mb_strtolower($match[1]), $order, true);
            $last = $match[2] === '' ? $first : (int) array_search(mb_strtolower($match[2]), $order, true);
            if ($last < $first) {
                return [];
            }
            $hours[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_slice(array_values(self::DAYS), $first, $last - $first + 1),
                'opens' => $match[3],
                'closes' => $match[4],
            ];
        }

        return $hours;
    }
}
