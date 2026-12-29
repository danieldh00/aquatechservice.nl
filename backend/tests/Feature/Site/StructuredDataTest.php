<?php

namespace Tests\Feature\Site;

use App\Domains\Cms\User;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StructuredDataTest extends TestCase
{
    use RefreshDatabase;

    private const string SITE = 'https://aquatechservice.nl';

    public function test_every_page_names_the_company_of_the_footer(): void
    {
        [$company, $website] = $this->graph('/');

        $this->assertSame('Aquatech Service', $company['name']);
        $this->assertSame(self::SITE, $company['url']);
        $this->assertSame(['Beregening voor tuin', 'Water & pomptechniek', 'Aanleg, Onderhoud & Service', 'Levering producten'],
            data_get($company, 'makesOffer.*.itemOffered.name'));
        $this->assertSame('WebSite', $website['@type']);
        $this->assertSame($company, $this->graph('/over-ons')[0]);

        // The same facts as the visitor sees.
        $footer = file_get_contents(base_path('../frontend/src/components/SiteFooter.vue'))
            .file_get_contents(base_path('../frontend/src/site/company.ts'));
        foreach (['address.streetAddress', 'address.postalCode', 'address.addressLocality', 'identifier.value', 'email', 'sameAs.0'] as $key) {
            $value = data_get($company, $key);
            $this->assertIsString($value);
            $this->assertStringContainsString($value, $footer);
        }
        $this->assertIsString($company['telephone']);
        $this->assertStringContainsString(str_replace('+31', '0', $company['telephone']), $footer);
    }

    public function test_a_service_and_a_place(): void
    {
        $service = $this->graph('/diensten/water-&-pomptechniek')[1];
        $this->assertSame('Water & pomptechniek', $service['name']);
        $this->assertSame(self::SITE.'/diensten/water-&-pomptechniek', $service['url']);
        $this->assertSame(['@id' => self::SITE.'/#bedrijf'], $service['provider']);

        $this->assertSame("'t Harde", data_get($this->graph("/hvtberegening/'t%20harde"), '1.areaServed.name'));
        $this->assertSame('Epe', data_get($this->graph('/hvtberegening/waterbron-laten-maken-epe'), '1.areaServed.name'));
        $this->assertArrayNotHasKey('areaServed', $this->graph('/hvtberegening/druppelirrigatie')[1]);
    }

    public function test_the_overview_of_locations_gives_every_place_once(): void
    {
        $places = data_get($this->graph('/sitemap'), '0.areaServed.*.name');
        $this->assertIsArray($places);
        $this->assertContains('Bosch en Duin', $places);
        $this->assertContains('Hilversum', $places);
        $this->assertCount(count($places), array_flip(array_filter($places, is_string(...))));
        $this->assertNotContains('Tuinberegening laten aanleggen', $places);
    }

    #[TestWith(['/contact'])]
    #[TestWith(['/offerte-aanvragen'])]
    public function test_opening_hours_are_on_the_pages_that_show_them(string $address): void
    {
        $this->assertSame([
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'opens' => '07:00', 'closes' => '17:00'],
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Saturday'], 'opens' => '07:00', 'closes' => '12:00'],
        ], $this->graph($address)[0]['openingHoursSpecification']);
        $this->assertArrayNotHasKey('openingHoursSpecification', $this->graph('/')[0]);
    }

    /** @param list<string>|null $days */
    #[TestWith(['<p>Op maandag van 08:00 tot 16:30 uur.</p><p>Zondag gesloten.</p>', ['Monday']])]
    #[TestWith(['<p>Op ma t/m vr van 07:00 tot 17:00 uur, in de winter tot 16:00 uur.</p>', null])]
    #[TestWith(['<p>Op ma van 07:00 tot 17:00 uur.<br>25 december gesloten.</p>', null])]
    #[TestWith(['<p>Bel ons gerust.</p>', null])]
    public function test_opening_hours_follow_the_text_or_are_left_out(string $text, ?array $days): void
    {
        Page::query()->where('name', 'contact')->sole()->update(['text6' => $text]);

        $this->assertSame($days, data_get($this->graph('/contact'), '0.openingHoursSpecification.0.dayOfWeek'));
    }

    public function test_content_cannot_end_the_script(): void
    {
        Service::query()->where('slug', 'beregening-voor-tuin')->sole()->update(['title' => '</script><b>x']);

        $this->assertSame('</script><b>x', $this->graph('/diensten/beregening-voor-tuin')[1]['name']);
    }

    public function test_a_test_address_uses_its_own_address_and_the_admin_has_none(): void
    {
        $this->assertSame('https://test.example.com', $this->graph('/', 'https://test.example.com')[0]['url']);

        $user = User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']);
        $this->actingAs($user)->get(self::SITE.'/dashboard')->assertOk()->assertDontSee('ld+json');
    }

    /** @return list<array<string, mixed>> */
    private function graph(string $address, string $origin = self::SITE): array
    {
        $html = (string) $this->get($origin.$address)->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match));
        /** @var array{'@graph': list<array<string, mixed>>} $data */
        $data = json_decode($match[1][0], true, flags: JSON_THROW_ON_ERROR);

        return $data['@graph'];
    }
}
