<?php

namespace Tests\Feature\Cms;

use App\Domains\Builder\Layouts;
use App\Domains\Builder\PageLayout;
use App\Domains\Cms\TextPhotos;
use App\Domains\Cms\User;
use App\Domains\Seo\SeoTips;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\Service;
use App\Domains\Site\PageCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** The photos inside the texts: as files, on the screen Afbeeldingen, with their alt text. */
final class ImagesTest extends TestCase
{
    use RefreshDatabase;

    /** One pixel. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private const string PHOTO = 'images/1767100000_pomp.png';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::disk('public')->put(self::PHOTO, (string) base64_decode(self::PNG, true));
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    public function test_no_text_of_the_old_site_has_a_photo_inside_it(): void
    {
        $texts = (string) json_encode(Page::query()->get(), JSON_UNESCAPED_SLASHES);
        $this->assertStringNotContainsString('data:image', $texts);
        $this->assertSame(5, substr_count($texts, '<img'));
        $this->assertSame(5, preg_match_all('~src=\\\\"/storage/images/\d+_[a-z-]+-\w{4}\.webp\\\\"~', $texts));
    }

    public function test_a_photo_in_a_text_becomes_a_file(): void
    {
        $inside = 'data:image/png;base64,'.self::PNG;
        $html = '<p class="a">Één &amp; <img style="x: \'y\'" src="%s" width="3"><img src=\'%1$s\'></p>';
        $broken = '<img src="data:image/png;base64,AAAA"><img src="data:image/svg+xml;base64,PHN2Zz4=">data:image/png;base64,'.self::PNG;
        $page = Page::query()->where('name', 'contact')->firstOrFail();
        $archived = Service::query()->create(['title' => 'Weg', 'slug' => 'weg', 'text1' => sprintf($html, $inside)]);
        $archived->delete();
        $page->update(['text5' => sprintf($html, $inside).$broken]);
        $layout = PageLayout::query()->create(['page_id' => $page->id, 'version' => 1, 'live' => true,
            'published' => [['type' => 'text', 'html' => sprintf($html, $inside)]], 'draft' => [['type' => 'text', 'html' => '<p>Geen foto</p>']]]);

        $this->migrate();
        $before = $page->refresh()->getAttributes();
        $this->migrate();

        $this->assertSame($before, $page->refresh()->getAttributes());
        $this->assertSame(1, preg_match('~src="/storage/(images/\d+_contact-\w{4}\.png)"~', $page->text5 ?? '', $found));
        $address = '/storage/'.($found[1] ?? '');
        $this->assertSame(sprintf($html, $address).$broken, $page->text5);
        // The same photo is one file.
        $this->assertSame(sprintf($html, $address), $archived->refresh()->text1);
        $this->assertSame(sprintf($html, $address), data_get($layout->refresh()->published, '0.html'));
        $this->assertSame('<p>Geen foto</p>', data_get($layout->draft, '0.html'));
        $this->assertCount(2, Storage::disk('public')->files('images'));
        $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_the_screen_shows_a_photo_with_the_pages_it_is_on(): void
    {
        $page = $this->page('<p><img src="../../storage/'.self::PHOTO.'"> <img src="https://example.com/storage/images/ander.png"></p>');
        $service = Service::query()->firstOrFail();
        $photo = $service->photos()->create(['image' => self::PHOTO]);

        $this->assertSame([
            ['key' => "pages:{$page->id}", 'label' => $page->shownName(), 'editPath' => "/page/edit/{$page->id}", 'places' => ['Tekst 1'], 'alt' => '', 'noAlt' => true, 'destroyPath' => null],
            ['key' => "services:{$service->id}", 'label' => $service->title, 'editPath' => "/projecten/{$service->id}/bewerken", 'places' => ['Afbeeldingen, foto 1'], 'alt' => null, 'noAlt' => false,
                'destroyPath' => "/project/cms/images/{$photo->id}/destroy"],
        ], $this->pagesOf(self::PHOTO));

        $page->update(['text1' => 'Leeg']);
        $photo->delete();
        $this->assertSame([], $this->pagesOf(self::PHOTO));
        $this->assertNull($this->pagesOf('images/ander.png'));
        $this->getJson('/project/cms/images/lijst')->assertOk()->assertJsonPath('images.0', self::PHOTO)->assertJsonPath('uploadPath', '/page/bouwer/foto');
    }

    public function test_an_alt_text_solves_the_tip_and_shows_on_the_site(): void
    {
        $page = $this->page('<p>Tekst <img src="/storage/'.self::PHOTO.'" alt=""></p>');
        $page->update(['text2' => '<img src="/storage/'.self::PHOTO.'"><img src="/storage/images/ander.png">']);
        $this->assertSame(3, $this->tips($page));

        $this->alt("pages:{$page->id}", self::PHOTO, " Een \"pomp\"\n<b> ")->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('<p>Tekst <img src="/storage/'.self::PHOTO.'" alt="Een &quot;pomp&quot; <b>"></p>', $page->refresh()->text1);
        $this->assertSame(1, $this->tips($page));
        $this->assertSame('Een "pomp" <b>', data_get($this->pagesOf(self::PHOTO), '0.alt'));
        $this->assertSame([['path' => self::PHOTO, 'alt' => 'Een "pomp" <b>']], TextPhotos::in($page->text1 ?? ''));
        $this->get('/over-ons')->assertOk()->assertSee('Een &quot;pomp&quot;', false);
    }

    public function test_an_alt_text_in_the_page_builder_and_with_a_project(): void
    {
        $page = Page::query()->where('name', 'contact')->firstOrFail();
        $blocks = [['type' => 'text', 'html' => '<p><img src="/storage/'.self::PHOTO.'"></p>']];
        $layout = PageLayout::query()->create(['page_id' => $page->id, 'version' => 1, 'live' => true, 'published' => $blocks, 'draft' => $blocks]);
        $project = Project::query()->create(['title' => 'Tuin', 'slug' => 'tuin']);
        $photo = $project->photos()->create(['image' => self::PHOTO, 'text' => '<img src="/storage/'.self::PHOTO.'">']);

        $this->alt("pages:{$page->id}", self::PHOTO, 'Een pomp')->assertSessionHasNoErrors();
        $this->alt("projects:{$project->id}", self::PHOTO, 'Een tuin')->assertSessionHasNoErrors();

        $new = '<p><img src="/storage/'.self::PHOTO.'" alt="Een pomp"></p>';
        $layout->refresh();
        $this->assertSame([$new, $new, null], [data_get($layout->published, '0.html'), data_get($layout->draft, '0.html'), $layout->previous]);
        $this->assertSame('<img src="/storage/'.self::PHOTO.'" alt="Een tuin">', $photo->refresh()->text);
        // An open editor may not put the old text back without asking; nothing changed means no new version.
        $version = $layout->version;
        $this->assertGreaterThan(1, $version);
        Layouts::describePhoto($page, self::PHOTO, 'Een pomp');
        $this->assertSame($version, $layout->refresh()->version);
    }

    public function test_wrong_input_changes_nothing(): void
    {
        $page = $this->page('<img src="/storage/'.self::PHOTO.'">');
        $this->alt('users:1', self::PHOTO, 'a')->assertSessionHasErrors('key');
        $this->alt("pages:{$page->id}\n", '../../.env', 'a')->assertSessionHasErrors('path');
        $this->alt("pages:{$page->id}", self::PHOTO, str_repeat('a', 301))->assertSessionHasErrors('alt');
        $this->alt('pages:999999999', self::PHOTO, 'a')->assertNotFound();
        $this->post('/project/cms/images/alt', ['key' => ['a'], 'path' => ['b'], 'alt' => ['c']])->assertSessionHasErrors(['key', 'path', 'alt']);
        $this->alt("pages:{$page->id}", 'images/niet-hier.png', 'a')->assertSessionHasNoErrors();
        $this->assertSame('<img src="/storage/'.self::PHOTO.'">', $page->refresh()->text1);
    }

    public function test_the_same_alt_text_again_keeps_the_pages_and_there_is_a_limit(): void
    {
        $page = $this->page('<img src="/storage/'.self::PHOTO.'">');
        $first = PageCache::version();
        $this->alt("pages:{$page->id}", self::PHOTO, 'Een pomp')->assertRedirect();
        $changed = PageCache::version();
        $this->assertNotSame($first, $changed);
        for ($i = 2; $i <= 60; $i++) {
            $this->alt("pages:{$page->id}", self::PHOTO, 'Een pomp')->assertRedirect();
        }
        $this->assertSame($changed, PageCache::version());

        $this->alt("pages:{$page->id}", self::PHOTO, 'Te veel')->assertTooManyRequests();
        $this->assertStringContainsString('alt="Een pomp"', $page->refresh()->text1 ?? '');
    }

    public function test_a_visitor_cannot_see_or_change_the_photos(): void
    {
        $page = $this->page('<img src="/storage/'.self::PHOTO.'">');
        auth()->logout();
        $this->get('/project/cms/images')->assertRedirect('/login');
        $this->get('/project/cms/images/lijst')->assertRedirect('/login');
        $this->alt("pages:{$page->id}", self::PHOTO, 'a')->assertRedirect('/login');
        $this->assertStringNotContainsString('alt=', $page->refresh()->text1 ?? '');
    }

    private function page(string $text): Page
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['text1' => $text]);

        return $page;
    }

    private function tips(Page $page): int
    {
        return count(array_filter(app(SeoTips::class)->for($page) ?? [], static fn (array $tip): bool => $tip['check'] === 'missing-alt'));
    }

    /** @return TestResponse<Response> */
    private function alt(string $key, string $path, string $alt): TestResponse
    {
        return $this->post('/project/cms/images/alt', ['key' => $key, 'path' => $path, 'alt' => $alt]);
    }

    /** @return array<mixed>|null Null when the photo is not on the screen */
    private function pagesOf(string $path): ?array
    {
        $photos = [];
        $this->get('/project/cms/images')->assertOk()->assertInertia(static function (AssertableInertia $page) use (&$photos): AssertableInertia {
            $photos = data_get($page->toArray(), 'props.photos');

            return $page->component('ImagesPage', false);
        });
        $found = collect(is_array($photos) ? $photos : [])->firstWhere('path', $path);

        return is_array($found) && is_array($found['pages']) ? $found['pages'] : null;
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_30_000006_make_files_of_photos_in_texts.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        DB::transaction(static fn () => $migration->up());
    }
}
