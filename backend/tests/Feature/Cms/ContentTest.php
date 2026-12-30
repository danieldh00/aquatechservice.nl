<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\Resources\Resource;
use App\Domains\Cms\User;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use App\Domains\Site\Models\Review;
use App\Domains\Site\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ContentTest extends TestCase
{
    use RefreshDatabase;

    /** One pixel. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    public function test_every_list_and_form_opens(): void
    {
        User::query()->create(['name' => 'Collega', 'email' => 'collega@example.com', 'password' => 'geheim-wachtwoord']);
        $this->get('/dashboard')->assertOk();
        foreach (Resource::all() as $resource) {
            $this->get($resource->indexPath())->assertOk()->assertInertia(static fn (AssertableInertia $page) => $resource->hasOwnList()
                ? $page->component('ImagesPage', false) : $page->component('ResourceIndex', false)->has('rows')->has('columns.0'));
            if ($resource->createPath() !== null) {
                $this->get($resource->createPath())->assertOk();
            }
            $id = $resource->query()->max('id');
            $path = $resource->editPath(is_int($id) ? $id : 0);
            if ($path !== null && $id !== null) {
                $this->get($path)->assertOk()
                    ->assertInertia(static fn (AssertableInertia $page) => $page->component('ResourceForm', false)->has('fields.0'));
            }
        }
    }

    public function test_searching(): void
    {
        $this->get('/page/content/index?zoek=contact')->assertInertia(static fn (AssertableInertia $page) => $page
            ->has('rows.0')->where('pages.total', static fn (int $total): bool => $total < 10));
        $this->get('/page/content/index?zoek=%25')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 0));
    }

    public function test_saving_a_form_that_was_not_changed_changes_nothing(): void
    {
        foreach (Resource::all() as $resource) {
            foreach ($resource->query()->limit(15)->get() as $item) {
                $id = $item->getKey();
                $path = $resource->updatePath(is_int($id) ? $id : 0);
                if ($path === null) {
                    continue;
                }
                $before = $item->getAttributes();
                $data = [];
                foreach ($resource->fields() as $field) {
                    $data[$field->name] = $field->type === 'image' ? null : ($before[$field->name] ?? '');
                }
                $this->post($path, $data)->assertSessionHasNoErrors()->assertRedirect();
                $after = $item->refresh()->getAttributes();
                unset($before['updated_at'], $after['updated_at']);
                $this->assertSame($before, $after, $path);
            }
        }
    }

    public function test_a_changed_page_shows_on_the_site(): void
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $data = array_map(static fn (mixed $value): mixed => $value ?? '', $page->only([
            'name', 'meta_title', 'title', 'title2', 'title3', 'text1', 'text2', 'text3', 'text4', 'text5', 'text6',
        ]));
        $image = $this->file('Nieuwe foto.png', self::PNG);

        // The site finds this page by its name, so that stays.
        $this->post("/page/update/{$page->id}", [...$data, 'name' => 'iets-anders', 'title' => 'Andere titel', 'image1' => $image])
            ->assertSessionHasNoErrors();

        $page->refresh();
        $this->assertSame('about', $page->name);
        $this->assertMatchesRegularExpression('#^images/\d+_nieuwe-foto-\w{4}\.png$#', (string) $page->image1);
        Storage::disk('public')->assertExists((string) $page->image1);
        $this->get('/over-ons')->assertOk()->assertSee('Andere titel');
        $this->get("/storage/{$page->image1}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/storage/images/bestaat-niet.jpg')->assertNotFound();
    }

    /** Its name is its address, which search engines know. */
    public function test_the_name_of_a_location_page_stays(): void
    {
        $page = Page::query()->where('name', 'hvtberegening_elburg')->firstOrFail();
        $this->get("/page/edit/{$page->id}")->assertInertia(fn (AssertableInertia $form) => $form->where('fields.0.locked', true)->where('fields.0.value', 'beregening_elburg'));

        $this->post("/page/update/{$page->id}", ['name' => 'hvtberegening_anders', 'title' => 'Andere titel'])->assertSessionHasNoErrors();

        $this->assertSame(['hvtberegening_elburg', 'Andere titel'], [$page->refresh()->name, $page->title]);
    }

    /** Visitors would only see the first of two pages with one address. */
    public function test_a_new_page_gets_an_address_of_its_own(): void
    {
        foreach (['beregening_zwolle', 'hvtberegening_Zwolle', 'zwolle', 'beregening_tharde', '-?-'] as $name) {
            $this->post('/page/content/store', ['name' => $name])->assertSessionHasErrors('name');
        }
        $this->post('/page/content/store', ['name' => 'beregening_lage-vuursche', 'title' => 'Lage Vuursche'])->assertSessionHasNoErrors();
        $this->get('/beregening/lage-vuursche')->assertOk();
        // As it is shown, a page from before the change too.
        $this->get('/page/content/index?zoek=beregening_lage')->assertInertia(fn (AssertableInertia $list) => $list->has('rows', 1)->where('rows.0.cells.name', 'beregening_lage-vuursche'));
        $this->get('/page/content/index?zoek=beregening_elburg')->assertInertia(fn (AssertableInertia $list) => $list->where('rows.0.cells.name', 'beregening_elburg'));
    }

    public function test_only_images_can_be_uploaded(): void
    {
        $page = Page::query()->firstOrFail();
        $this->post("/page/update/{$page->id}", ['image1' => $this->file('x.jpg', '<?php echo 1;')])
            ->assertSessionHasErrors('image1');
        $this->post("/page/update/{$page->id}", ['image1' => $this->file('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])
            ->assertSessionHasErrors('image1');
    }

    public function test_adding_and_deleting_a_service(): void
    {
        $taken = Service::query()->firstOrFail();
        $data = ['title' => 'Nieuwe dienst', 'slug' => $taken->slug, 'intro' => 'Kort', 'text1' => '<p>Tekst</p>', 'image' => $this->file('a.png', self::PNG)];
        $this->post('/projecten/store', $data)->assertSessionHasErrors('slug');
        $this->post('/projecten/store', [...$data, 'slug' => 'nieuwe-dienst'])->assertSessionHasNoErrors();
        $this->get('/diensten/nieuwe-dienst')->assertOk();

        $service = Service::query()->where('slug', 'nieuwe-dienst')->firstOrFail();
        $this->delete("/projecten/destroy/{$service->id}/destroy")->assertRedirect('/projecten/beheren');
        $this->get('/diensten/nieuwe-dienst')->assertNotFound();
        $this->get('/projecten/999999/bewerken')->assertNotFound();
    }

    public function test_photos_of_a_project(): void
    {
        $project = Project::query()->firstOrFail();
        $before = $project->photos()->count();
        $this->post("/works/{$project->id}/photos", ['text' => 'zonder foto'])->assertSessionHasErrors('image');
        $this->post("/works/{$project->id}/photos", ['image' => $this->file('b.png', self::PNG), 'text' => '<p>Eerst</p>'])->assertSessionHasNoErrors();
        $this->assertSame($before + 1, $project->photos()->count());

        $photo = ProjectPhoto::query()->latest('id')->firstOrFail();
        $this->post("/workImage/update/{$photo->id}", ['text' => '<p>Daarna</p>'])->assertSessionHasNoErrors();
        $this->assertSame('<p>Daarna</p>', $photo->refresh()->text);
        $this->delete("/workImage/destroy/{$photo->id}")->assertRedirect();
        $this->assertSame($before, $project->photos()->count());
    }

    public function test_a_review_needs_its_fields(): void
    {
        $this->post('/review/store', [])->assertSessionHasErrors('name');
        $this->post('/review/store', ['name' => 'Voorbeeld', 'text' => 'Prima'])->assertSessionHasNoErrors();
        $this->assertTrue(Review::query()->where('name', 'Voorbeeld')->exists());
    }

    public function test_the_sitemap_button_answers(): void
    {
        $this->post('/sitemap/generate')->assertSessionHas('status');
    }

    /** A real file, so that the check looks at what is in it: fake() only looks at the name. */
    private function file(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $content === self::PNG ? base64_decode(self::PNG, true) : $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}
