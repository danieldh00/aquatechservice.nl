<?php

namespace Tests\Feature\Site;

use App\Domains\Site\DatabasePages;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Service;
use App\Http\Middleware\RemoveTrailingSlash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** The location pages went from /hvtberegening/ to /beregening/ on 2026-12-30. Everything that knows the old address must keep working. */
final class OldAddressTest extends TestCase
{
    use RefreshDatabase;

    /** Search engines know these. One step, or they follow it less well. */
    public function test_every_old_address_goes_to_its_page_in_one_step(): void
    {
        preg_match_all('~<loc>https://aquatechservice\.nl(/hvtberegening/[^<]*)</loc>~', (string) file_get_contents(base_path('../old-site/sitemap.xml')), $found);
        $this->assertGreaterThan(100, count($found[1]));
        $titles = [];
        foreach (Page::query()->get(['name', 'title']) as $page) {
            $titles[mb_strtolower($page->name)] = $page->title;
        }
        $targets = $wrong = [];
        foreach ($found[1] as $address) {
            $old = html_entity_decode($address, ENT_QUOTES);
            $answer = $this->get("https://www.aquatechservice.nl{$old}?gclid=a%20b&x=1");
            $target = (string) $answer->headers->get('Location');
            $path = substr($target, 0, -strlen('?gclid=a%20b&x=1'));
            if ($answer->getStatusCode() !== 301 || preg_match('~^/beregening/[a-z0-9]+(-[a-z0-9]+)*\?gclid=a%20b&x=1$~D', $target) !== 1) {
                $wrong[] = "{$answer->getStatusCode()} {$old} {$target}";

                continue;
            }
            $targets[] = $path;
            // The page itself, and not another one that has the text in its name.
            $name = mb_strtolower('hvtberegening_'.substr($old, strlen('/hvtberegening/')));
            $this->assertSame($titles[$name] ?? null, data_get($this->get($path)->assertOk()->inertiaProps(), 'hero.title'), $old);
        }
        $this->assertSame([], $wrong);
        $this->assertSame($targets, array_unique($targets));
        $this->assertSame([], array_diff($targets, app(DatabasePages::class)->sitemapPaths()));
    }

    #[TestWith(["/hvtberegening/'t%20harde", '/beregening/t-harde'])]
    #[TestWith(["/hvtberegening/waterbron-laten-maken-'tharde", '/beregening/waterbron-laten-maken-t-harde'])]
    #[TestWith(['/hvtberegening/Zwolle', '/beregening/zwolle'])]
    #[TestWith(['/hvtberegening/%C3%89lburg', '/beregening/elburg'])]
    #[TestWith(['/hvtberegening/elburg%20', '/beregening/elburg'])]
    #[TestWith(['/hvtberegening/waterbron%20in%20Nunspeet%20laten%20maken', '/beregening/waterbron-in-nunspeet-laten-maken'])]
    #[TestWith(['/hvtberegening/maarsbergen', '/beregening/maarsbergen'])]
    // The old site showed Apeldoorn and Voorthuizen for the first two, see DatabasePages.
    #[TestWith(['/hvtberegening/doorn', '/beregening/doorn'])]
    #[TestWith(['/hvtberegening/huizen', '/beregening/huizen'])]
    #[TestWith(['/hvtberegening/waterbron-laten-maken-nunspeet', '/beregening/waterbron-laten-maken-nunspeet'])]
    // A part of a name shows the oldest page that has it.
    #[TestWith(['/hvtberegening/tuinsproeiers', '/beregening/tuinsproeiers-laten-aanleggen'])]
    #[TestWith(['/hvtberegening/oorn', '/beregening/apeldoorn'])]
    #[TestWith(['/hvtberegening/_', '/'])]
    #[TestWith(['/hvtberegening/contact', '/contact'])]
    // The other ways to write a new address.
    #[TestWith(['/beregening/Zwolle', '/beregening/zwolle'])]
    #[TestWith(["/beregening/'t%20harde", '/beregening/t-harde'])]
    #[TestWith(['/beregening/tharde', '/beregening/t-harde'])]
    public function test_other_ways_to_write_it(string $address, string $target): void
    {
        $answer = $this->get("{$address}?a=b%20c")->assertStatus(301);
        $this->assertSame("{$target}?a=b%20c", $answer->headers->get('Location'));
        $this->get($target)->assertOk();
    }

    #[TestWith(['bestaat-niet'])]
    #[TestWith(['google-site-verification'])]
    #[TestWith(['&'])]
    #[TestWith(['%5C'])]
    #[TestWith(['%00'])]
    #[TestWith(['..'])]
    public function test_an_unknown_old_address_goes_to_the_homepage_and_an_unknown_new_one_is_not_found(string $last): void
    {
        $answer = $this->get("/hvtberegening/{$last}?gclid=1")->assertStatus(302);
        $this->assertSame('/?gclid=1', $answer->headers->get('Location'));
        $this->get("/beregening/{$last}")->assertNotFound();
    }

    /** Only in the new folder: a page of the menu has one address. */
    #[TestWith(['home'])]
    #[TestWith(['contact'])]
    #[TestWith(['zwoll'])]
    #[TestWith(['%25'])]
    #[TestWith(['_'])]
    public function test_a_new_address_is_the_whole_name_of_a_location_page(string $last): void
    {
        $this->get("/beregening/{$last}")->assertNotFound();
    }

    /** That would be two redirects in a row. */
    public function test_a_slash_at_the_end_of_an_old_address_is_not_a_step_of_its_own(): void
    {
        $request = Request::create('/');
        $request->server->set('REQUEST_URI', '/hvtberegening/zwolle/?a=b');
        $passed = false;
        (new RemoveTrailingSlash)->handle($request, static function () use (&$passed): Response {
            $passed = true;

            return new Response;
        });
        $this->assertTrue($passed);
    }

    /** Also in the texts of the admin, that still link to the old addresses. */
    public function test_no_page_says_or_links_to_the_old_name(): void
    {
        $service = Service::query()->firstOrFail();
        $service->update(['text2' => '<a href=\'https://www.aquatechservice.nl/hvtberegening/zwolle?a=b#c\'>Zwolle</a>', 'text3' => '<a href="/hvtberegening/%27t%20harde">\'t Harde</a> <a href="/hvtberegening/bestaat-niet">weg</a>']);
        $props = $this->get("/diensten/{$service->slug}")->assertOk()->inertiaProps();
        $this->assertSame('<a href=\'/beregening/zwolle?a=b#c\'>Zwolle</a>', data_get($props, 'blocksTitle'));
        $block = data_get($props, 'blocks.0.text.html');
        $this->assertIsString($block);
        $this->assertStringContainsString('<a href="/beregening/t-harde">\'t Harde</a> <a href="/hvtberegening/bestaat-niet">weg</a>', $block);
        $service->update(['text2' => null, 'text3' => null]);

        $left = [];
        foreach (app(DatabasePages::class)->sitemapPaths() as $path) {
            $answer = $this->get($path === '' ? '/' : $path);
            // The account at Instagram still has this name; images keep the name of their file.
            $html = str_replace(['instagram.com/hvtberegening', 'instagram.com\/hvtberegening'], '', (string) $answer->getContent());
            if (preg_match('~.{0,40}(?:hvtberegening|\bHVT\b(?!-beregening)).{0,40}~i', (string) preg_replace('~base64,[^"\\\\&]+~', '', $html), $found) === 1) {
                $left[$path] = $found[0];
            }
        }
        $this->assertSame([], $left);
    }

    /** A visitor who had the old page open, or a link inside it, gets the new one without a reload. */
    public function test_a_visit_from_a_page_follows_it(): void
    {
        $this->get('/hvtberegening/zwolle', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'oud'])->assertStatus(301);
    }

    public function test_a_new_page_is_at_the_new_address_at_once(): void
    {
        Page::query()->create(['name' => 'beregening_lage-vuursche', 'title' => 'Beregening Lage Vuursche']);
        $this->get('/beregening/lage-vuursche')->assertInertia(static fn (AssertableInertia $page) => $page->where('hero.title', 'Beregening Lage Vuursche'));
        $this->get('/hvtberegening/lage-vuursche')->assertStatus(301);
        $this->get('/sitemap.xml')->assertSee('/beregening/lage-vuursche<', false);
    }

    #[TestWith(["hvtberegening_'t harde", 't-harde'])]
    #[TestWith(["hvtberegening_'t-loo-oldebroek", 't-loo-oldebroek'])]
    #[TestWith(["hvtberegening_'s-graveland", 's-graveland'])]
    #[TestWith(["hvtberegening_waterbron-laten-maken-'tharde", 'waterbron-laten-maken-t-harde'])]
    #[TestWith(['hvtberegening_Súdwest  Fryslân (Oost)', 'sudwest-fryslan-oost'])]
    #[TestWith(['hvtberegening_', ''])]
    #[TestWith(["\xFF//evil.example", 'evil-example'])]
    public function test_the_last_part_of_an_address(string $name, string $slug): void
    {
        $this->assertSame($slug, LocationAddress::slug($name));
    }
}
