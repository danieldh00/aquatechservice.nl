<?php

namespace App\Domains\Cms;

use App\Domains\Cms\Resources\Field;
use App\Domains\Seo\Links;
use App\Domains\Settings\Settings;
use App\Domains\Site\CompanyDetails;
use Closure;

/** The screen for App\Domains\Site\CompanyDetails: its fields, and what they accept. Everything ends up on every page. */
final readonly class CompanyForm
{
    private const int MAX_LINKS = 12;

    /** The hosts where an account can be. */
    private const array HOSTS = [
        Settings::INSTAGRAM => 'instagram.com',
        Settings::FACEBOOK => 'facebook.com',
        Settings::LINKEDIN => 'linkedin.com',
    ];

    public function __construct(private Links $links) {}

    /** @return list<Field> */
    public static function fields(): array
    {
        $contact = 'Contact';
        $company = 'Bedrijf';
        $social = 'Social media';
        $links = 'Links in de footer';

        return [
            Field::text(Settings::PHONE, 'Telefoon', required: true, section: $contact, hint: 'Ook bovenaan elke pagina en bij het contactformulier.'),
            Field::text(Settings::EMAIL, 'E-mailadres', required: true, section: $contact, hint: 'Alleen wat bezoekers zien. Wie de aanvragen krijgt, staat onder Contactformulier.'),
            Field::text(Settings::STREET, 'Straat en huisnummer', required: true, section: $company),
            Field::text(Settings::POSTCODE, 'Postcode', required: true, section: $company),
            Field::text(Settings::CITY, 'Plaats', required: true, section: $company),
            Field::text(Settings::KVK, 'KvK-nummer', required: true, section: $company),
            Field::text(Settings::INSTAGRAM, 'Instagram', section: $social, hint: 'Het hele adres, zoals https://www.instagram.com/naam/. Leeg: het icoon staat niet in de footer.'),
            Field::text(Settings::FACEBOOK, 'Facebook', section: $social, hint: 'Het hele adres, zoals https://www.facebook.com/naam.'),
            Field::text(Settings::LINKEDIN, 'LinkedIn', section: $social, hint: 'Het hele adres, zoals https://www.linkedin.com/company/naam.'),
            Field::text(Settings::WHATSAPP, 'WhatsApp', section: $social, hint: 'Het telefoonnummer. Wie op het icoon klikt, begint een gesprek.'),
            Field::links(Settings::FOOTER_PAGES, "Onder Pagina's", section: $links, hint: 'Een adres op deze site begint met /, zoals /contact.'),
            Field::links(Settings::FOOTER_DOCUMENTS, 'Onder Bedrijf', section: $links, hint: 'De cookiemelding gebruikt de link met privacy in de tekst.'),
        ];
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            Settings::PHONE => ['required', self::phone(...)],
            Settings::EMAIL => ['required', 'email:filter'],
            Settings::STREET => ['required', 'max:100'],
            Settings::POSTCODE => ['required', 'regex:/^[1-9]\d{3} ?[A-Z]{2}$/'],
            Settings::CITY => ['required', 'max:100'],
            Settings::KVK => ['required', 'regex:/^\d{8}$/'],
            Settings::INSTAGRAM => [self::account(...)],
            Settings::FACEBOOK => [self::account(...)],
            Settings::LINKEDIN => [self::account(...)],
            Settings::WHATSAPP => [self::phone(...)],
            Settings::FOOTER_PAGES => ['required', $this->linkList(...)],
            Settings::FOOTER_DOCUMENTS => ['required', $this->linkList(...), self::privacy(...)],
        ];
    }

    private static function phone(string $name, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\+?[\d ()-]+$/', $value) !== 1 || preg_match('/^(0\d{9}|\+\d{8,15})$/', CompanyDetails::digits($value)) !== 1) {
            $fail('Vul een telefoonnummer van tien cijfers in, zoals 06-12345678.');
        }
    }

    private static function account(string $name, mixed $value, Closure $fail): void
    {
        $host = self::HOSTS[$name];
        if (! is_string($value) || preg_match('~^https://([a-z]+\.)?'.preg_quote($host, '~').'/[^\s/"<>\\\\][^\s"<>\\\\]*$~', $value) !== 1) {
            $fail("Vul het hele adres in, zoals https://www.{$host}/naam.");
        }
    }

    private function linkList(string $name, mixed $value, Closure $fail): void
    {
        $links = CompanyDetails::links(is_string($value) ? $value : '');
        if (count($links) > self::MAX_LINKS) {
            $fail('Er passen hoogstens '.self::MAX_LINKS.' links in.');

            return;
        }
        $seen = [];
        foreach ($links as ['label' => $label, 'path' => $path]) {
            $problem = match (true) {
                $label === '' || $path === '' => 'Vul bij elke link een tekst en een adres in.',
                mb_strlen($label) > 60 => "De tekst \"{$label}\" is te lang (hoogstens 60 tekens).",
                // No other site with "//", no script, and nothing that a browser reads in another way.
                preg_match('~^(/(?![/\\\\])|https://[a-z0-9])[^\s"<>\\\\]*$~i', $path) !== 1 => "Het adres van \"{$label}\" klopt niet. Begin met / voor deze site of met https:// voor een andere.",
                isset($seen[$path]) => "Het adres {$path} staat er twee keer in.",
                ($this->links->target($path, '/')['state'] ?? 'ok') === 'broken' => "Op deze site is niets te vinden op {$path}.",
                default => null,
            };
            if ($problem !== null) {
                $fail($problem);

                return;
            }
            $seen[$path] = true;
        }
    }

    /** The notice about cookies links to it (frontend/src/components/CookieNotice.vue). */
    private static function privacy(string $name, mixed $value, Closure $fail): void
    {
        if (! array_any(CompanyDetails::links(is_string($value) ? $value : ''), static fn (array $link): bool => mb_stripos($link['label'], 'privacy') !== false)) {
            $fail('Laat de link naar de privacyverklaring staan: de cookiemelding gebruikt hem.');
        }
    }
}
