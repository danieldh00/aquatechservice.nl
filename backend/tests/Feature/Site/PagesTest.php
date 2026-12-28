<?php

namespace Tests\Feature\Site;

use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @return iterable<string, array{string, string}> */
    public static function pages(): iterable
    {
        yield 'home' => ['/', 'HomePage'];
        yield 'about' => ['/over-ons', 'AboutPage'];
        yield 'services' => ['/diensten', 'ServicesPage'];
        yield 'service with & in the address' => ['/diensten/water-&-pomptechniek', 'ServicePage'];
        yield 'projects' => ['/projecten', 'ProjectsPage'];
        yield 'project' => ['/project/beregeningsproject-in-zwolle', 'ProjectPage'];
        yield 'products' => ['/levering-producten', 'ProductsPage'];
        yield 'contact' => ['/contact', 'ContactPage'];
        yield 'quote' => ['/offerte-aanvragen', 'ContactPage'];
        yield 'sitemap' => ['/sitemap', 'SitemapPage'];
        yield 'location' => ['/hvtberegening/elburg', 'LocationPage'];
        yield "location with ' and a space" => ["/hvtberegening/'t%20harde", 'LocationPage'];
    }

    #[DataProvider('pages')]
    public function test_page_shows_its_component(string $address, string $component): void
    {
        $this->get($address)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component($component)->has('seo.title')->has('footer.services', 4),
        );
    }

    /** Every address in the sitemap of the old site keeps working: search engines know them. */
    public function test_every_address_of_the_old_sitemap_answers(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertIsString($xml);
        preg_match_all('~<loc>https://aquatechservice\.nl([^<]*)</loc>~', $xml, $matches);
        $addresses = array_map(html_entity_decode(...), $matches[1]);
        $this->assertGreaterThan(100, count($addresses));

        $broken = [];
        // Not built yet: the login of the CMS and the page after sending the form.
        $later = ['/login', '/bedankt/voor/het/indienen/van/het/contactformulier'];
        foreach (array_diff($addresses, $later) as $address) {
            $status = $this->get($address === '' ? '/' : $address)->getStatusCode();
            if (! in_array($status, [200, 301, 302], true)) {
                $broken[] = "{$status} {$address}";
            }
        }
        $this->assertSame([], $broken);
    }

    public function test_head_data_and_own_address_as_canonical(): void
    {
        $this->get('/over-ons')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('seo.title', 'Over Aquatech Service')
            ->where('seo.author', 'Aquatech Service')
            ->where('seo.canonical', url('/over-ons')));
    }

    public function test_old_addresses_redirect(): void
    {
        $this->get('/quotation')->assertRedirect('/offerte-aanvragen')->assertStatus(301);
        $this->get('/levering/producten')->assertRedirect('/levering-producten')->assertStatus(301);
        $this->get('/hvtberegening/&')->assertRedirect('/');
    }

    public function test_unknown_pages_are_not_found(): void
    {
        $this->get('/diensten/bestaat-niet')->assertNotFound();
        $this->get('/bestaat-niet')->assertNotFound();
    }

    public function test_an_address_cannot_leave_its_folder(): void
    {
        $this->get('/hvtberegening/..')->assertNotFound();
        $this->get('/diensten/%2e%2e')->assertNotFound();
    }

    public function test_measuring_is_off_without_settings(): void
    {
        config(['site.google_analytics_id' => null, 'site.leadinfo_id' => null]);
        $this->get('/')->assertDontSee('googletagmanager')->assertDontSee('leadinfo');

        config(['site.google_analytics_id' => 'G-TEST', 'site.leadinfo_id' => 'LI-TEST']);
        $this->get('/')->assertSee('gtag/js?id=G-TEST', false)->assertSee('LI-TEST');
    }
}
