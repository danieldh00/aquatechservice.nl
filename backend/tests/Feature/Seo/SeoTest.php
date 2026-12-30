<?php

namespace Tests\Feature\Seo;

use App\Domains\Cms\User;
use App\Domains\Seo\Check;
use App\Domains\Seo\ContentPages;
use App\Domains\Seo\Links;
use App\Domains\Seo\SeoTips;
use App\Domains\Seo\SiteFiles;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\Service;
use App\Domains\Site\RichHtml;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class SeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_tips_look_at_exactly_the_texts_and_images_that_the_site_shows(): void
    {
        $site = app(DatabasePages::class);
        foreach (app(ContentPages::class)->all() as $page) {
            if ($page->path === null || $page->shows !== null) {
                continue;
            }
            $shown = $site->find(ltrim($page->path, '/'));
            $this->assertNotNull($shown, $page->path);
            // Shared parts, fixed words of a template and the images of the homepage on a location page.
            $props = array_diff_key($shown->props, array_flip(['services', 'projects', 'reviews', 'steps', 'pages', 'formTitle']));
            if (is_array($props['specialities'] ?? null)) {
                unset($props['specialities']['title']);
            }
            [$texts, $images] = $this->flatten($props);

            $ownTexts = [$this->plain($page->heading), ...array_map(fn (array $text): string => $this->plain($text['html']), $page->texts)];
            $this->assertSame($this->sorted($texts), $this->sorted($ownTexts), $page->path);
            $ownImages = array_map(static fn (array $image): string => "/storage/{$image['path']}", $page->images);
            if ($shown->component !== 'LocationPage') {
                $this->assertSame($this->sorted(array_unique($images)), $this->sorted(array_unique($ownImages)), $page->path);
            }
            $this->assertSame($shown->seo['title'], $page->title ?? DatabasePages::DEFAULT_TITLE);
            $this->assertSame($shown->seo['description'], $page->description);
        }
    }

    public function test_the_list_of_files_is_that_of_the_repository(): void
    {
        $sizes = [];
        foreach (['img', 'pdf', 'storage'] as $folder) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path("../{$folder}"), \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $this->assertInstanceOf(\SplFileInfo::class, $file);
                $sizes[substr($file->getPathname(), strlen(base_path('../')))] = $file->getSize();
            }
        }
        $listed = (new SiteFiles)->old();
        ksort($sizes);
        ksort($listed);
        $this->assertSame($sizes, $listed);
    }

    #[TestWith(['../../contact', 'ok', '/contact'])]
    #[TestWith(['https://www.aquatechservice.nl/over-ons?x=1#team', 'ok', '/over-ons'])]
    #[TestWith(['../../quotation', 'redirect', '/offerte-aanvragen'])]
    #[TestWith(['/diensten/water-&-pomptechniek', 'ok', '/diensten/water-&-pomptechniek'])]
    #[TestWith(['/diensten/bestaat-niet', 'broken', '/diensten/bestaat-niet'])]
    #[TestWith(['/hvtberegening/bestaat-niet', 'broken', '/hvtberegening/bestaat-niet'])]
    #[TestWith(['/beregening/bestaat-niet', 'broken', '/beregening/bestaat-niet'])]
    #[TestWith(['/beregening/elburg', 'ok', '/beregening/elburg'])]
    #[TestWith(["/hvtberegening/'t%20harde", 'ok', "/hvtberegening/'t harde"])]
    #[TestWith(['/bestaat-niet', 'broken', '/bestaat-niet'])]
    #[TestWith(['/pdf/privacyverklaring-aquatech-service.pdf', 'ok', '/pdf/privacyverklaring-aquatech-service.pdf'])]
    #[TestWith(['/storage/images/../../.env', 'broken', '/.env'])]
    #[TestWith(['/diensten/%00', 'broken', "/diensten/\0"])]
    public function test_where_a_link_goes(string $href, string $state, string $to): void
    {
        $target = app(Links::class)->target($href, '/hvtberegening/elburg');
        $this->assertNotNull($target);
        $this->assertSame([$state, $to], [$target['state'], $target['to']]);
    }

    #[TestWith(['mailto:info@example.com'])]
    #[TestWith(['tel:0612345678'])]
    #[TestWith(['https://example.com/x'])]
    #[TestWith(['#boven'])]
    #[TestWith([''])]
    public function test_a_link_to_elsewhere_is_not_checked(string $href): void
    {
        $this->assertNull(app(Links::class)->target($href, '/'));
    }

    #[TestWith(['/diensten/aanleg-onderhoud-&amp;amp;-service', ' Bedoeld is waarschijnlijk /diensten/aanleg-onderhoud-&-service.'])]
    #[TestWith(['/over-on', ' Bedoeld is waarschijnlijk /over-ons.'])]
    #[TestWith(['/x', ''])]
    public function test_a_broken_link_names_the_page_it_was_meant_for(string $href, string $meant): void
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['text1' => "<p><a href=\"{$href}\">onderhoud</a></p>"]);

        $tip = array_find(app(SeoTips::class)->for($page) ?? [], static fn (array $tip): bool => $tip['check'] === 'broken-link');
        $this->assertNotNull($tip);
        $this->assertStringEndsWith("en dat bestaat niet.{$meant}", $tip['detail']);
    }

    public function test_no_text_of_the_site_has_a_broken_link(): void
    {
        $this->assertNotContains('broken-link', array_column(array_merge(...array_column(app(SeoTips::class)->all(), 'tips')), 'check'));
    }

    public function test_tips_follow_the_content(): void
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['meta_title' => 'Over ons', 'meta_description' => str_repeat('Over ons bedrijf. ', 5), 'image3' => null, 'text1' => 'Een eigen tekst over ons bedrijf.']);
        $this->assertSame([], $this->checks($page));

        $page->update([
            'meta_title' => str_repeat('lang ', 13), 'meta_description' => null, 'image1' => 'images/weg.jpg',
            'text1' => '<p><a href="/weg">Lees meer</a> <a href="/quotation">offerte</a><img src="data:image/png;base64,'.str_repeat('A', 30000).'"></p>',
        ]);
        $this->assertSame([
            'broken-link', 'missing-image', 'missing-description', 'missing-alt', 'vague-link', 'inline-image', 'redirected-link', 'long-title',
        ], $this->checks($page));

        $page->update(['meta_title' => 'contact', 'meta_description' => 'Kort', 'title' => '', 'text1' => '', 'image1' => null]);
        Page::query()->where('name', 'contact')->firstOrFail()->update(['meta_title' => 'Contact']);
        $this->assertSame(['duplicate-title', 'missing-heading', 'short-description'], $this->checks($page));

        $page->update(['meta_title' => ' ', ...array_fill_keys(['title2', 'title3', 'text1', 'text2', 'text3'], '')]);
        $this->assertSame(['missing-title', 'empty-page', 'missing-heading', 'short-description'], $this->checks($page));
    }

    public function test_pages_that_only_differ_in_the_name_of_a_place(): void
    {
        $page = Page::query()->where('name', 'hvtberegening_soest')->firstOrFail();
        $this->assertSame(['same-text', 'duplicate-description', 'fixed-title'], $this->checks($page));

        $page->update([
            'title2' => 'Een eigen zin over de zandgrond hier.', 'meta_title' => 'Tuin sproeien op zandgrond',
            'meta_description' => 'In deze plaats legden wij vorig jaar drie bronnen aan in droge zandgrond.',
            ...array_fill_keys(['text1', 'text2', 'text3', 'text4'], '<p>Het grondwater staat hier dieper dan in de polder.</p>'),
        ]);
        $this->assertSame([], $this->checks($page));
    }

    public function test_an_address_that_shows_another_page_and_a_page_without_links(): void
    {
        $this->assertSame(['other-page'], $this->checks($this->hiddenPage()));

        $alone = Page::query()->where('name', 'hvtberegening-maarsbergen')->firstOrFail();
        $this->assertSame(['no-links'], $this->checks($alone));
        Page::query()->where('name', 'about')->firstOrFail()->update(['text1' => '<a href="/hvtberegening/maarsbergen">beregening in Maarsbergen</a>']);
        $this->assertSame([], $this->checks($alone));
    }

    public function test_a_page_without_links_goes_on_the_sitemap_or_is_ignored(): void
    {
        $page = Page::query()->where('name', 'hvtberegening-maarsbergen')->firstOrFail();
        $choose = fn (Page $page, string $choice) => $this->from('/seo-tips')->post('/seo-tips/sitemap', ['id' => $page->id, 'choice' => $choice]);
        $choose($page, 'show')->assertRedirect('/login');
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));

        $this->get('/sitemap.xml')->assertDontSee('maarsbergen');
        $choose($page, 'show')->assertRedirect('/seo-tips')->assertSessionHasNoErrors();
        $this->assertNotContains('no-links', $this->checks($page));
        $this->get('/sitemap.xml')->assertSee('/beregening/maarsbergen<', false);
        $this->get('/sitemap')->assertSee('Beregening Maarsbergen');
        $this->get('/beregening/maarsbergen')->assertOk()->assertSee('Beregening Maarsbergen');
        $this->get('/seo-tips')->assertInertia(static fn (AssertableInertia $screen) => $screen->where('chosen.0.id', $page->id)->where('chosen.0.shown', true));

        $choose($page, 'ignore')->assertSessionHasNoErrors();
        $this->assertSame([], $this->checks($page));
        $this->get('/sitemap.xml')->assertDontSee('maarsbergen');
        $choose($page, 'undo')->assertSessionHasNoErrors();
        $this->assertSame(['no-links'], $this->checks($page));

        // The address of this one shows the location page with that name.
        $double = Page::query()->where('name', 'waterbron-laten-maken-nunspeet')->firstOrFail();
        $choose($double, 'show')->assertSessionHasErrors('id');
        $choose($double, 'ignore')->assertSessionHasNoErrors();
        $this->assertSame([], $this->checks($double));

        $choose(Page::query()->where('name', 'contact')->firstOrFail(), 'ignore')->assertSessionHasErrors('id');
        $choose($page, 'weg')->assertSessionHasErrors('choice');
    }

    public function test_a_heavy_upload(): void
    {
        Storage::fake('public');
        $service = Service::query()->firstOrFail();
        $service->photos()->delete();
        $service->update(['image' => $this->upload('zwaar.jpg', 400)]);
        $this->assertContains('large-image', $this->checks($service));
        $service->update(['image' => $this->upload('licht.jpg', 100)]);
        $this->assertNotContains('large-image', $this->checks($service));
    }

    public function test_the_screens(): void
    {
        $this->get('/seo-tips')->assertRedirect('/login');
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));

        $this->hiddenPage();
        $this->get('/seo-tips')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page
            ->component('SeoPage', false)
            ->where('groups.0.check', 'other-page')
            ->has('groups.0.pages.0.tips.0.detail')
            ->has('total'));

        $about = Page::query()->where('name', 'about')->firstOrFail();
        $about->update(['meta_description' => null]);
        $this->get("/page/edit/{$about->id}")->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('seoTips.0.check', 'missing-description')->where('seoTips.0.place', 'Meta omschrijving'));
        $project = Project::query()->firstOrFail();
        $this->get("/works/{$project->id}/bewerken")->assertInertia(static fn (AssertableInertia $page) => $page->has('seoTips'));
        // Content without a page of its own.
        $this->get('/step/aanmaken')->assertInertia(static fn (AssertableInertia $page) => $page->where('seoTips', null));
    }

    public function test_no_tip_is_about_changing_an_address(): void
    {
        foreach (Check::cases() as $check) {
            $this->assertDoesNotMatchRegularExpression('~(wijzig|verander|hernoem|pas)\w* (de|het) (url|adres|paginanaam|naam)~i', $check->advice());
            $this->assertStringStartsWith('https://developers.google.com/', $check->source() ?? 'https://developers.google.com/');
        }
    }

    /** Capitals do not matter in an address, so the older page with this name is shown. */
    private function hiddenPage(): Page
    {
        return Page::query()->create(['name' => 'hvtberegening_DOORN', 'title' => 'Beregening']);
    }

    /** @return string Its path, as in an image column */
    private function upload(string $name, int $kilobytes): string
    {
        Storage::disk('public')->put("images/{$name}", str_repeat('x', $kilobytes * 1000));

        return "images/{$name}";
    }

    /** @return list<string> */
    private function checks(Model $item): array
    {
        $tips = app(SeoTips::class)->for($item);
        $this->assertNotNull($tips);

        return array_values(array_unique(array_map(static fn (array $tip): string => $tip['check'], $tips)));
    }

    /**
     * @param  array<mixed>  $props
     * @return array{list<string>, list<string>} Texts and images
     */
    private function flatten(array $props): array
    {
        $texts = $images = [];
        array_walk_recursive($props, function (mixed $value) use (&$texts, &$images): void {
            if ($value instanceof RichHtml) {
                $texts[] = $this->plain($value->html);
            } elseif (is_string($value) && str_starts_with($value, '/storage/')) {
                $images[] = $value;
            } elseif (is_string($value)) {
                $texts[] = $this->plain($value);
            }
        });

        return [$texts, $images];
    }

    private function plain(string $html): string
    {
        return trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * @param  array<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        $values = array_values(array_filter($values, static fn (string $value): bool => $value !== ''));
        sort($values);

        return $values;
    }
}
