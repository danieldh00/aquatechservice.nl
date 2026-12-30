<?php

namespace Tests\Feature\Cms;

use App\Domains\Builder\ImageLibrary;
use App\Domains\Builder\PageLayout;
use App\Domains\Cms\LighterPhoto;
use App\Domains\Cms\User;
use App\Domains\Seo\SeoTips;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** A heavy photo gets a lighter WebP that every page shows in its place, and the original can come back. */
final class LighterPhotoTest extends TestCase
{
    use RefreshDatabase;

    /** One pixel. */
    private const string WEBP = 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=';

    private const string HEAVY = 'images/1767100000_tuin.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::disk('public')->put(self::HEAVY, str_repeat('x', 412_000));
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    public function test_every_place_gets_the_lighter_photo_and_the_original_can_come_back(): void
    {
        $html = '<p>Tekst <img src="/storage/images/1767100000_tuin.jpg" alt="Een tuin"></p>';
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['image1' => self::HEAVY, 'text1' => $html]);
        $other = $page->image2;
        $draft = Page::query()->create(['name' => 'hvtberegening_ergens', 'title' => 'Ergens', 'image1' => self::HEAVY, 'is_draft' => true]);
        $service = Service::query()->create(['title' => 'Pomp', 'slug' => 'pomp', 'image' => self::HEAVY]);
        $added = $service->photos()->create(['image' => self::HEAVY]);
        $project = Project::query()->create(['title' => 'Tuin', 'slug' => 'tuin', 'image' => self::HEAVY]);
        $photo = $project->photos()->create(['image' => self::HEAVY, 'text' => $html]);
        $blocks = [['type' => 'gallery', 'items' => [['image' => self::HEAVY, 'alt' => 'Een tuin']]], ['type' => 'text', 'html' => $html]];
        $layout = PageLayout::query()->create(['page_id' => Page::query()->where('name', 'contact')->value('id'), 'version' => 1, 'live' => true, 'published' => $blocks, 'draft' => $blocks]);
        // It has a heavy photo of its own.
        $this->assertSame(3, $this->tips($page));
        $this->assertTrue($this->photo(self::HEAVY)['heavy'] ?? null);

        $new = $this->lighten(self::HEAVY)->assertOk()->json('path');
        $this->assertIsString($new);
        $this->assertMatchesRegularExpression('~^images/\d+_tuin-\w{4}\.webp$~', $new);
        $inText = '<p>Tekst <img src="/storage/'.$new.'" alt="Een tuin"></p>';
        $places = static fn (): array => [
            $page->refresh()->image1, $page->text1, Page::withDrafts()->findOrFail($draft->id)->image1, $service->refresh()->image, $added->refresh()->image,
            $project->refresh()->image, $photo->refresh()->image, $photo->text,
            data_get($layout->refresh()->published, '0.items.0.image'), data_get($layout->published, '1.html'), data_get($layout->draft, '0.items.0.image'),
        ];
        $this->assertSame([$new, $inText, $new, $new, $new, $new, $new, $inText, $new, $inText, $new], $places());
        $this->assertSame($other, $page->image2);
        // An open editor may not put the old photo back without asking.
        $this->assertGreaterThan(1, $layout->version);
        $this->assertSame(1, $this->tips($page));
        $this->get('/over-ons')->assertOk()->assertSee($new, false)->assertDontSee('1767100000_tuin', false);
        $this->assertSame([412_000, false], [$this->photo($new)['originalSize'] ?? null, $this->photo($new)['heavy'] ?? null]);
        $this->assertNull($this->photo(self::HEAVY));
        $this->assertNotContains(self::HEAVY, app(ImageLibrary::class)->paths());
        // Other sites can link to it.
        $this->get('/storage/images/1767100000_tuin.jpg')->assertOk();

        $this->post('/project/cms/images/origineel', ['path' => $new])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame([self::HEAVY, self::HEAVY, self::HEAVY], [$places()[0], $places()[2], $places()[8]]);
        $this->assertSame(3, $this->tips($page));
        $this->assertNull($this->photo($new));

        // Once more takes the same file.
        $this->assertSame($new, $this->lighten(self::HEAVY)->assertOk()->json('path'));
        $this->assertSame($new, $places()[0]);
        $this->assertCount(2, Storage::disk('public')->files('images'));
    }

    public function test_a_photo_of_the_old_site(): void
    {
        $old = 'images/1720618509_onderhoud-aan-een-beregeningsysteem.webp';
        $this->assertTrue($this->photo($old)['heavy'] ?? null);
        $new = $this->lighten($old)->assertOk()->json('path');
        $this->assertIsString($new);
        $this->assertNull($this->photo($old));
        $this->assertSame(550_186, $this->photo($new)['originalSize'] ?? null);
    }

    public function test_wrong_input_changes_nothing(): void
    {
        $this->lighten('images/niet-hier.jpg')->assertNotFound();
        $this->lighten('../../.env')->assertUnprocessable();
        $this->lighten(self::HEAVY, 'geen foto')->assertUnprocessable();
        // Damaged, and no WebP.
        $this->lighten(self::HEAVY, substr((string) base64_decode(self::WEBP, true), 0, 30))->assertUnprocessable();
        $this->lighten(self::HEAVY, (string) base64_decode('R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==', true))->assertUnprocessable();
        $this->postJson('/project/cms/images/lichter', ['path' => [self::HEAVY], 'photo' => 'x'])->assertUnprocessable();
        // Not lighter than it was.
        Storage::disk('public')->put('images/1_klein.jpg', 'x');
        $this->lighten('images/1_klein.jpg')->assertUnprocessable();
        $this->post('/project/cms/images/origineel', ['path' => self::HEAVY])->assertNotFound();
        $this->assertSame(0, LighterPhoto::query()->count());
        $this->assertCount(2, Storage::disk('public')->files('images'));

        // A lighter one is not made lighter again.
        $new = $this->lighten(self::HEAVY)->assertOk()->json('path');
        $this->assertIsString($new);
        $this->lighten($new)->assertUnprocessable();
    }

    public function test_there_is_a_limit_and_a_visitor_cannot_do_it(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->post('/project/cms/images/origineel', ['path' => self::HEAVY])->assertNotFound();
        }
        $this->lighten(self::HEAVY)->assertTooManyRequests();
        auth()->logout();
        $this->lighten(self::HEAVY)->assertUnauthorized();
        $this->post('/project/cms/images/origineel', ['path' => self::HEAVY])->assertRedirect('/login');
        $this->assertSame(0, LighterPhoto::query()->count());
    }

    /** @return TestResponse<Response> */
    private function lighten(string $path, ?string $photo = null): TestResponse
    {
        // A fake file has the kind of its name, a real one that of its content.
        $file = (string) tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($file, $photo ?? (string) base64_decode(self::WEBP, true));

        return $this->post('/project/cms/images/lichter', ['path' => $path, 'photo' => new UploadedFile($file, 'foto.webp', test: true)], ['Accept' => 'application/json']);
    }

    private function tips(Page $page): int
    {
        return count(array_filter(app(SeoTips::class)->for($page) ?? [], static fn (array $tip): bool => $tip['check'] === 'large-image'));
    }

    /** @return array<mixed>|null Null when the photo is not on the screen */
    private function photo(string $path): ?array
    {
        $photos = [];
        $this->get('/project/cms/images')->assertOk()->assertInertia(static function (AssertableInertia $page) use (&$photos): AssertableInertia {
            $photos = data_get($page->toArray(), 'props.photos');

            return $page->component('ImagesPage', false);
        });
        $found = collect(is_array($photos) ? $photos : [])->firstWhere('path', $path);

        return is_array($found) ? $found : null;
    }
}
