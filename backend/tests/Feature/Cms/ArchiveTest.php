<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\User;
use App\Domains\Contact\ContactRequest;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\Review;
use App\Domains\Site\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    public function test_a_service_leaves_the_site_and_comes_back_at_the_same_address(): void
    {
        $service = Service::query()->firstOrFail();
        $service->photos()->create(['image' => 'images/1_a.png']);
        $path = "/diensten/{$service->slug}";
        $sitemap = $this->get('/sitemap.xml')->assertSee($path)->getContent();
        $page = app(DatabasePages::class)->find(ltrim($path, '/'));

        $this->assertNotNull($page);
        $this->delete("/projecten/destroy/{$service->id}/destroy")->assertSessionHas('status', 'Dienst staat nu in het archief.');
        $this->get($path)->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee($path);
        $this->get('/')->assertDontSee($path);
        // Its photos are away with it, but not in the archive by themselves.
        $this->get('/project/cms/images')->assertInertia(static fn (AssertableInertia $list) => $list
            ->where('photos', static fn (mixed $photos): bool => ! str_contains((string) json_encode($photos), '1_a.png')));
        $this->get('/archief')->assertOk()->assertInertia(static fn (AssertableInertia $list) => $list
            ->component('ArchivePage', false)->has('rows', 1)
            ->where('rows.0.id', "dienst:{$service->id}")->where('rows.0.cells.name', $service->title)->where('rows.0.cells.details', $path));

        $this->post('/archief/terugzetten', ['items' => ["dienst:{$service->id}"]])->assertSessionHas('status', '1 item teruggezet.');
        $this->assertSame($sitemap, $this->get('/sitemap.xml')->getContent());
        $this->get($path)->assertOk();
        $this->assertEquals($page, app(DatabasePages::class)->find(ltrim($path, '/')));
        $this->get('/archief')->assertInertia(static fn (AssertableInertia $list) => $list->has('rows', 0));
    }

    public function test_an_address_that_is_used_again_blocks_putting_back(): void
    {
        $old = Service::query()->create(['title' => 'Oud', 'slug' => 'zelfde-adres']);
        $old->delete();
        $this->post('/projecten/store', ['title' => 'Nieuw', 'slug' => 'Zelfde-Adres'])->assertSessionHasNoErrors();
        $review = Review::query()->create(['name' => 'Voorbeeld', 'text' => 'Prima']);
        $review->delete();

        $this->post('/archief/terugzetten', ['items' => ["dienst:{$old->id}", "review:{$review->id}"]])->assertSessionHasErrors([
            'session' => '1 item teruggezet. Niet teruggezet: Oud: het adres /diensten/zelfde-adres is nu van een andere dienst.',
        ]);
        $this->assertSoftDeleted($old);
        $this->assertNotSoftDeleted($review);
    }

    public function test_a_photo_only_comes_back_when_its_service_is_there(): void
    {
        $service = Service::query()->create(['title' => 'Dienst', 'slug' => 'dienst']);
        $photo = $service->photos()->create(['image' => 'images/1_a.png']);
        $this->delete("/project/cms/images/{$photo->id}/destroy")->assertRedirect();
        $service->delete();
        $this->get('/archief?soort=afbeelding')->assertInertia(static fn (AssertableInertia $list) => $list
            ->has('rows', 1)->where('rows.0.cells.name', 'Foto bij Dienst')->where('rows.0.cells.image', '/storage/images/1_a.png'));

        $this->post('/archief/terugzetten', ['items' => ["afbeelding:{$photo->id}"]])->assertSessionHasErrors('session');
        // Both at once works, whichever comes first.
        $this->post('/archief/terugzetten', ['items' => ["afbeelding:{$photo->id}", "dienst:{$service->id}"]])
            ->assertSessionHasNoErrors()->assertSessionHas('status', '2 items teruggezet.');
        $this->assertNotSoftDeleted($photo);
    }

    public function test_the_files_go_only_when_it_is_deleted_for_good_and_nothing_else_shows_them(): void
    {
        $disk = Storage::disk('public');
        foreach (['banner', 'foto', 'oude-foto', 'gedeeld'] as $name) {
            $disk->put("images/{$name}.png", 'x');
        }
        $project = Project::query()->create(['title' => 'Project', 'slug' => 'weg', 'image' => 'images/banner.png']);
        $project->photos()->create(['image' => 'images/foto.png']);
        $project->photos()->create(['image' => 'images/gedeeld.png']);
        $project->photos()->create(['image' => 'images/oude-foto.png'])->delete();
        Service::query()->create(['title' => 'Ander', 'slug' => 'ander', 'text1' => '<img src="/storage/images/gedeeld.png">']);

        $this->post('/archief/verwijderen', ['items' => ["project:{$project->id}"], 'own_password' => 'geheim-wachtwoord'])->assertSessionHas('status', '0 items definitief verwijderd.');
        $this->assertNotSoftDeleted($project);

        $this->delete("/works/destroy/{$project->id}/destroy");
        $this->assertCount(4, $disk->files('images'));
        $this->post('/archief/verwijderen', ['items' => ["project:{$project->id}"], 'own_password' => 'geheim-wachtwoord'])->assertSessionHas('status', '1 item definitief verwijderd.');
        $this->assertModelMissing($project);
        $this->assertDatabaseMissing('project_photos', ['project_id' => $project->id]);
        $this->assertSame(['images/gedeeld.png'], $disk->files('images'));
    }

    public function test_a_contact_request_keeps_its_photo_and_stays_out_of_an_import(): void
    {
        $form = ['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => 'Hallo'];
        Storage::disk('local')->put('contact/a.png', 'x');
        $request = ContactRequest::query()->create([...$form, 'old_id' => 57, 'photo' => 'contact/a.png']);
        $item = ['items' => ["inzending:{$request->id}"]];
        $import = fn () => $this->postJson('/contact/importeren', [...$form, 'old_id' => 57])->assertExactJson(['added' => false]);
        $lists = fn (array $known, array $deleted) => $this->get('/contact/importeren')->assertInertia(static fn (AssertableInertia $page) => $page
            ->where('known', $known)->where('deleted', $deleted));

        $this->delete("/contact/{$request->id}/destroy")->assertRedirect('/contact/index');
        $this->get("/contact/edit/{$request->id}")->assertNotFound();
        $this->get("/contact/photo/{$request->id}")->assertOk();
        $import();
        $lists([], [57]);

        $this->post('/archief/terugzetten', $item)->assertSessionHasNoErrors();
        $this->get("/contact/edit/{$request->id}")->assertOk();
        $import();
        $lists([57], []);

        $request->refresh()->delete();
        $this->post('/archief/verwijderen', [...$item, 'own_password' => 'geheim-wachtwoord'])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing('contact/a.png');
        $this->assertModelMissing($request);
        $import();
        $lists([], [57]);
    }

    public function test_an_archived_user_has_no_access_until_there_is_a_new_password(): void
    {
        $data = ['name' => 'Collega', 'email' => 'collega@example.com', 'password' => 'een-lang-wachtwoord'];
        $colleague = User::query()->create($data);
        $item = ['items' => ["gebruiker:{$colleague->id}"]];
        $login = fn () => $this->app->make('auth')->guard()->validate(['email' => $data['email'], 'password' => $data['password']]);
        $this->assertTrue($login());

        $this->delete("/gebruikers/{$colleague->id}")->assertRedirect('/gebruikers');
        $this->assertFalse($login());
        // The address is free again, and then the old account cannot come back.
        $this->post('/gebruikers', [...$data, 'own_password' => 'geheim-wachtwoord'])->assertSessionHasNoErrors();
        $this->post('/archief/terugzetten', $item)->assertSessionHasErrors('session');
        User::query()->where('email', $data['email'])->sole()->forceDelete();

        $this->post('/archief/terugzetten', $item)->assertSessionHasNoErrors();
        $this->assertFalse($login());
        $this->post("/gebruikers/{$colleague->id}", [...$data, 'own_password' => 'geheim-wachtwoord'])->assertSessionHasNoErrors();
        $this->assertTrue($login());
    }

    public function test_searching_and_pages(): void
    {
        foreach (range(1, 51) as $number) {
            Review::query()->create(['name' => "Naam {$number}", 'text' => 'Prima'])->delete();
        }
        Service::query()->firstOrFail()->photos()->create(['image' => 'images/1_a.png'])->delete();
        $this->get('/archief')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 50)->where('pages.total', 52));
        $this->get('/archief?zoek=naam+51')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 1)->where('rows.0.cells.kind', 'Review'));
        $this->get('/archief?zoek=%25')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 0));
        $this->get('/archief?zoek=naam&soort=afbeelding')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 0));
        $this->get('/archief?zoek=naam&page=9')->assertRedirect(url('/archief?zoek=naam&page=2'));
        foreach (['terugzetten', 'verwijderen'] as $action) {
            $this->post("/archief/{$action}", [])->assertSessionHasErrors('items');
            $this->post("/archief/{$action}", ['items' => ['pagina:1', "review:1'", 'x'], 'own_password' => 'geheim-wachtwoord'])->assertSessionHas('status');
        }
    }
}
