<?php

namespace Tests\Feature\Site;

use App\Domains\Cms\User;
use App\Domains\Settings\Settings;
use App\Domains\Site\Models\Service;
use App\Http\Middleware\RemoveTrailingSlash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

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
        yield 'thanks' => ['/bedankt/voor/het/indienen/van/het/contactformulier', 'ThanksPage'];
        yield 'location by a part of its name' => ['/hvtberegening/maarsbergen', 'LocationPage'];
        yield 'location with other capitals and an accent' => ['/hvtberegening/%C3%89lburg', 'LocationPage'];
        yield 'service with other capitals' => ['/diensten/Beregening-Voor-Tuin', 'ServicePage'];
        yield "location with ' and a space" => ["/hvtberegening/'t%20harde", 'LocationPage'];
    }

    #[DataProvider('pages')]
    public function test_page_shows_its_component(string $address, string $component): void
    {
        $this->get($address)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component($component)->has('seo.title')->has('footer.services', 4),
        );
    }

    /** Otherwise a phone finds it only after all stylesheets and scripts. */
    #[TestWith(['/', 'hero.image'])]
    #[TestWith(['/diensten/beregening-voor-tuin', 'banner.image'])]
    public function test_the_large_photo_at_the_top_is_loaded_first(string $address, string $photo): void
    {
        $page = $this->get($address)->assertOk();
        $image = data_get($page->inertiaProps(), $photo);
        $this->assertIsString($image);
        $page->assertSeeInOrder(['<link rel="preload" as="image" href="'.$image.'"', 'rel="stylesheet"'], false);
        $this->get('/login')->assertDontSee('rel="preload" as="image"', false);
    }

    #[TestWith(['/'])]
    #[TestWith(['/login'])]
    public function test_a_phone_cannot_zoom_out_past_the_page(string $address): void
    {
        $this->get($address)->assertOk()->assertSee('initial-scale=1.0, minimum-scale=1.0"', false);
    }

    /** Every address in the sitemap of the old site keeps working: search engines know them. */
    public function test_every_address_of_the_old_sitemap_answers(): void
    {
        $xml = file_get_contents(base_path('../old-site/sitemap.xml'));
        $this->assertIsString($xml);
        $new = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'text/xml; charset=UTF-8')->getContent();
        $this->assertIsString($new);
        preg_match_all('~<loc>https://aquatechservice\.nl([^<]*)</loc>~', $xml, $matches);
        $addresses = array_map(html_entity_decode(...), $matches[1]);
        $this->assertGreaterThan(100, count($addresses));
        foreach ($matches[0] as $location) {
            $this->assertStringContainsStringIgnoringCase($location, $new);
        }

        $broken = [];
        // Not built yet: the login of the CMS.
        $later = ['/login'];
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

    /** As on the old site www answers too, without a redirect; search engines get the address of the sitemap. */
    #[TestWith(['https://www.aquatechservice.nl/contact', 'https://aquatechservice.nl/contact'])]
    #[TestWith(['https://www.aquatechservice.nl/', 'https://aquatechservice.nl'])]
    #[TestWith(['https://test.example.com/contact', 'https://test.example.com/contact'])]
    public function test_the_canonical_of_the_real_site_has_no_www(string $address, string $canonical): void
    {
        $this->get($address)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('seo.canonical', $canonical));
    }

    public function test_old_addresses_redirect(): void
    {
        $this->get('/quotation')->assertRedirect('/offerte-aanvragen')->assertStatus(302);
        $this->get('/levering/producten')->assertRedirect('/levering-producten')->assertStatus(302);
        $this->get('/hvtberegening/&')->assertRedirect('/');
        $this->get('/hvtberegening/bestaat-niet')->assertRedirect('/');
    }

    public function test_unknown_pages_are_not_found(): void
    {
        $this->get('/diensten/bestaat-niet')->assertNotFound();
        $this->get('/bestaat-niet')->assertNotFound();
    }

    public function test_an_address_cannot_leave_its_folder(): void
    {
        $this->get('/hvtberegening/..')->assertRedirect('/');
        $this->get('/diensten/%2e%2e')->assertNotFound();
    }

    public function test_strange_characters_do_not_break_the_search(): void
    {
        $this->get('/hvtberegening/%5C')->assertRedirect('/');
        $this->get('/hvtberegening/%00')->assertRedirect('/');
        $this->get('/diensten/%00')->assertNotFound();
        $this->get('/hvtberegening/elburg%20')->assertOk();
    }

    /** The old site showed Apeldoorn, Voorthuizen and another page about Nunspeet here. */
    #[TestWith(['doorn', 'Beregening Doorn'])]
    #[TestWith(['Huizen', 'Beregening Huizen'])]
    #[TestWith(['waterbron-laten-maken-nunspeet', 'Waterbron Nunspeet en omgeving'])]
    public function test_a_page_with_exactly_this_name_goes_first(string $name, string $title): void
    {
        $this->get("/hvtberegening/{$name}")->assertInertia(static fn (AssertableInertia $page) => $page->where('hero.title', $title));
    }

    /** Several names can have the text; the old site showed the oldest page. */
    public function test_the_first_page_with_the_text_in_its_name_is_shown(): void
    {
        $this->get('/hvtberegening/oorn')->assertInertia(
            fn (AssertableInertia $page) => $page->where('hero.title', 'Beregening Apeldoorn'),
        );
        $this->get('/hvtberegening/_')->assertInertia(
            fn (AssertableInertia $page) => $page->where('hero.title', 'Specialist in beregeningstechniek!'),
        );
    }

    #[TestWith(['/contact/?a=b%20c', '/contact?a=b%20c'])]
    #[TestWith(['/diensten/water-&-pomptechniek/', '/diensten/water-&-pomptechniek'])]
    #[TestWith(['//example.com/', '/example.com'])]
    #[TestWith(['/contact', null])]
    #[TestWith(['/', null])]
    public function test_a_slash_at_the_end_is_removed(string $address, ?string $target): void
    {
        // The get() of the tests removes the slash itself.
        $request = Request::create('/');
        $request->server->set('REQUEST_URI', $address);
        $response = (new RemoveTrailingSlash)->handle($request, static fn (): Response => new Response);

        $this->assertSame($target === null ? 200 : 301, $response->getStatusCode());
        $this->assertSame($target, $response->headers->get('Location'));
    }

    public function test_photos_of_a_service_are_shown(): void
    {
        $service = Service::query()->where('slug', 'beregening-voor-tuin')->sole();
        $service->photos()->create(['image' => 'images/1_foto.webp']);

        $this->get('/diensten/beregening-voor-tuin')->assertInertia(
            fn (AssertableInertia $page) => $page->where('photos', ['/storage/images/1_foto.webp']),
        );
    }

    public function test_only_the_real_site_measures(): void
    {
        $this->get('https://test.example.com/')->assertDontSee('measure-live');
        // The browser loads nothing of Google before the visitor agreed, so the page has only the ID.
        $this->get('https://aquatechservice.nl/')->assertSee('measure-live')->assertSee('<meta name="measure-google-analytics" content="G-2NH9WDVCWF">', false)
            ->assertDontSee('googletagmanager')->assertDontSee('leadinfo')->assertDontSee('measure-clarity');

        app(Settings::class)->save([Settings::ANALYTICS_ID => 'G-ANDERS']);
        $this->get('https://aquatechservice.nl/')->assertSee('content="G-ANDERS"', false);

        app(Settings::class)->save([Settings::ANALYTICS_ID => '', Settings::CLARITY_ID => 'abc123defg']);
        $this->get('https://aquatechservice.nl/')->assertDontSee('measure-google-analytics')
            ->assertSee('<meta name="measure-clarity" content="abc123defg">', false)->assertDontSee('clarity.ms');
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']))
            ->get('https://aquatechservice.nl/dashboard')->assertOk()->assertDontSee('measure-');
    }
}
