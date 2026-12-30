<?php

namespace Tests\Feature\Locations;

use App\Domains\Builder\PageLayout;
use App\Domains\Cms\User;
use App\Domains\Locations\LocationCopies;
use App\Domains\Seo\ContentPages;
use App\Domains\Site\Models\Page;
use App\Domains\Site\PageCache;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class BulkPagesTest extends TestCase
{
    use RefreshDatabase;

    private Page $example;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
        $this->example = $this->page('hvtberegening_nunspeet');
    }

    public function test_the_screen_knows_the_place_of_every_example(): void
    {
        $this->get('/page/bulk')->assertOk()->assertInertia(function (AssertableInertia $page): void {
            $page->component('BulkPages', false)->where('rows', null);
            /** @var array{examples: list<array{value: string, place: string}>} $props */
            $props = $page->toArray()['props'];
            $places = [];
            foreach ($props['examples'] as ['value' => $id, 'place' => $place]) {
                $places[(int) $id] = $place;
            }
            $this->assertSame('Nunspeet', $places[$this->example->id]);
            $this->assertSame("'t Harde", $places[$this->page("hvtberegening_waterbron-laten-maken-'tharde")->id]);
            $this->assertSame("'t Harde", $places[$this->page("hvtberegening_'t harde")->id]);
            $this->assertGreaterThan(80, count(array_filter($places)));
        });
    }

    public function test_checking_makes_nothing_and_tells_what_is_there_already(): void
    {
        $this->draft('Ermelo');
        $before = Page::withDrafts()->count();
        // De Bilt is in the address as "debilt", Maarsbergen has another kind of name and 't Harde a space in it.
        $places = "Putten\r\n\r\n  ermelo \nElburg\nPUTTEN\nde bilt\nMaarsbergen\n’t Harde\nNunspeet\n<script>\n".str_repeat('a', 61);
        $this->check($places)->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->component('BulkPages', false)
            ->where('rows', static fn (Collection $rows): bool => $rows->pluck('state')->all() === ['new', 'draft', 'online', 'double', 'online', 'online', 'online', 'online', 'wrong', 'wrong'])
            ->where('rows.0', ['place' => 'Putten', 'state' => 'new', 'address' => '/beregening/putten']));
        $this->assertSame($before, Page::withDrafts()->count());
    }

    public function test_the_copy_is_the_same_page_with_another_place(): void
    {
        $this->example->update(['image3' => 'images/a.jpg', 'text5' => '<p>8072 GP Nunspeet</p>']);
        $before = $this->all();
        $this->make("Putten\n's-Graveland\nElburg")->assertRedirect('/page/concepten')->assertSessionHas('status', "2 pagina's zijn als concept aangemaakt.");
        $this->assertSame($before, array_intersect_key($this->all(), $before), 'an existing page changed');

        $copy = $this->page('hvtberegening_putten');
        $this->assertTrue($copy->is_draft);
        $this->assertSame('Aqua Tech Service uit Nunspeet uw totaalspecialist op het gebied van tuinberegening. Neem contact op voor meer informatie!', $copy->meta_description);
        $this->assertSame('<p>8072 GP Nunspeet</p>', $copy->text5);
        $own = ['id', 'created_at', 'updated_at', 'is_draft', 'name', 'meta_description', 'text5'];
        foreach (array_diff_key($this->example->refresh()->getAttributes(), array_flip($own)) as $field => $value) {
            $this->assertSame(is_string($value) ? str_replace('Nunspeet', 'Putten', $value) : $value, $copy->getAttribute($field), $field);
        }
        $this->assertSame("Beregening 's-Graveland", $this->page("hvtberegening_'s-graveland")->title);

        // Once more: everything is there now.
        $this->make("Putten\nputten")->assertSessionHas('status', 'Er is niets aangemaakt: alle plaatsen hadden al een pagina.');
    }

    public function test_a_page_of_the_page_builder_is_copied_as_visitors_see_it(): void
    {
        $blocks = [
            ['type' => 'hero', 'title' => 'Bron Nunspeet', 'html' => '<p>In Nunspeet, vanuit Nunspeet</p>', 'button' => 'Contact', 'link' => '/hvtberegening/Nunspeet', 'image' => 'images/Nunspeet.jpg', 'items' => []],
            ['type' => 'faq', 'title' => 'Vragen', 'items' => [['question' => 'Ook in Nunspeet?', 'answer' => 'Ja, Nunspeet']], 'look' => ['bg' => 'grijs']],
        ];
        PageLayout::query()->create(['page_id' => $this->example->id, 'published' => $blocks, 'draft' => [['type' => 'usps']], 'live' => true, 'version' => 1]);
        $this->make('Putten')->assertRedirect();
        $id = $this->page('hvtberegening_putten')->id;
        $layout = PageLayout::query()->where('page_id', $id)->firstOrFail();
        $this->assertTrue($layout->live);
        $this->assertNull($layout->draft);
        $blocks[0] = [...$blocks[0], 'title' => 'Bron Putten', 'html' => '<p>In Putten, vanuit Nunspeet</p>'];
        $blocks[1]['items'] = [['question' => 'Ook in Putten?', 'answer' => 'Ja, Putten']];
        $this->assertEquals($blocks, $layout->published);

        $this->get("/page/concepten/{$id}/voorbeeld")->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page
            ->component('BuiltPage')->where('blocks.0.title', 'Bron Putten')->where('blocks.1.items.0.answer', 'Ja, Putten'));
        $this->preview('Ermelo')->assertOk()->assertJsonFragment(['label' => 'Paginabouwer, blok 2', 'segments' => [
            ['text' => 'Ook in ', 'kind' => ''], ['text' => 'Ermelo', 'kind' => 'new'], ['text' => '?', 'kind' => ''],
        ]]);

        // Off again in the page builder: then visitors see the ordinary page.
        PageLayout::query()->where('page_id', $this->example->id)->update(['live' => false]);
        $this->make('Ermelo');
        $this->assertFalse(PageLayout::query()->where('page_id', $this->page('hvtberegening_ermelo')->id)->exists());
    }

    public function test_the_preview_shows_every_replaced_place(): void
    {
        $this->preview("'t Loo")->assertOk()->assertJsonPath('texts.0', ['label' => 'Webadres', 'segments' => [
            ['text' => '/beregening/', 'kind' => ''], ['text' => 't-loo', 'kind' => 'new'],
        ]])->assertJsonFragment(['label' => 'Meta omschrijving', 'segments' => [
            ['text' => 'Aqua Tech Service uit ', 'kind' => ''], ['text' => 'Nunspeet', 'kind' => 'kept'],
            ['text' => ' uw totaalspecialist op het gebied van tuinberegening. Neem contact op voor meer informatie!', 'kind' => ''],
        ]]);
        $this->preview('<b>x</b>')->assertUnprocessable();
    }

    public function test_a_draft_is_nowhere_on_the_site(): void
    {
        PageCache::store()->forever('mark', 'kept');
        $home = $this->siteWithout();
        $id = $this->draft('Puttershoek')->id;
        $this->assertSame('kept', PageCache::store()->get('mark'), 'a draft changes nothing for visitors');
        $this->assertSame($home, $this->siteWithout());
        $this->app->make('auth')->guard()->logout();
        // By its address, by a part of it, and in every way to write it.
        foreach (['puttershoek', 'Puttershoek', 'putters', '%25hoek', 'hvtberegening_puttershoek', 'putter_hoek'] as $address) {
            $this->get("/beregening/{$address}")->assertNotFound();
            $this->get("/hvtberegening/{$address}")->assertRedirect('/');
        }
        foreach (["/page/concepten/{$id}/voorbeeld", "/page/bouwer/{$id}/voorbeeld", '/page/concepten', '/page/bulk'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
        foreach (['/page/bulk', '/page/bulk/voorbeeld', '/page/bulk/aanmaken', '/page/concepten/online'] as $path) {
            $this->post($path)->assertRedirect('/login');
        }
        foreach (['/sitemap.xml', '/sitemap', '/'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('uttershoek');
        }
    }

    public function test_a_draft_can_be_changed_seen_and_put_online(): void
    {
        $draft = $this->draft('Putten');
        $this->get('/page/content/index?zoek=putten')->assertInertia(static fn (AssertableInertia $page) => $page->where('rows.0.cells.status', 'Concept')
            ->where('actions.1.label', 'Concepten (1)'));
        $this->get("/page/edit/{$draft->id}")->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->where('draft.id', $draft->id)->where('seoTips', null));
        $this->post("/page/update/{$draft->id}", ['title' => 'Eigen titel'])->assertSessionHasNoErrors();
        $this->assertTrue($draft->refresh()->is_draft);
        $this->get("/page/bouwer/{$draft->id}")->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->where('isDraft', true)->where('address', 'beregening/putten'));
        // Publishing in the page builder is about the blocks: the page stays a draft.
        $this->postJson("/page/bouwer/{$draft->id}/concept", ['blocks' => [['type' => 'usps']], 'seen' => null])->assertOk();
        $this->postJson("/page/bouwer/{$draft->id}/publiceren")->assertOk();
        $this->get('/beregening/putten')->assertNotFound();
        $this->postJson("/page/bouwer/{$draft->id}/uitzetten")->assertOk();
        $this->get("/page/concepten/{$draft->id}/voorbeeld")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(static fn (AssertableInertia $page) => $page->component('LocationPage')->where('hero.title', 'Eigen titel'));

        $this->get('/sitemap.xml');
        $this->post('/page/concepten/online', ['ids' => [$draft->id]])->assertSessionHas('status', '1 pagina staat online.');
        $this->get('/beregening/putten')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->where('hero.title', 'Eigen titel'));
        $this->get('/sitemap.xml')->assertSee('/beregening/putten<', false);
        $this->get("/page/concepten/{$draft->id}/voorbeeld")->assertNotFound();
    }

    public function test_putting_many_online_never_takes_the_address_of_a_page(): void
    {
        $ids = [$this->draft('Putten')->id, $this->draft('Ermelo')->id];
        // Somebody made this page by hand in the meantime.
        Page::query()->create(['name' => 'hvtberegening_Putten', 'title' => 'Met de hand']);
        $this->post('/page/concepten/online', ['ids' => [...$ids, $this->example->id, 999999999]])
            ->assertSessionHas('status', '1 pagina staat online.')->assertSessionHasErrors('ids');
        $this->assertTrue(Page::withDrafts()->findOrFail($ids[0])->is_draft);
        $this->get('/beregening/putten')->assertInertia(static fn (AssertableInertia $page) => $page->where('hero.title', 'Met de hand'));
    }

    public function test_a_deleted_draft_goes_to_the_archive_and_comes_back_as_a_draft(): void
    {
        $layout = PageLayout::query()->create(['page_id' => $this->example->id, 'published' => [['type' => 'usps']], 'live' => true, 'version' => 1]);
        $first = $this->draft('Putten');
        $other = $this->draft('Ermelo');
        $layout->delete();
        PageCache::store()->put('mark', 'kept', 60);
        $this->discard([$first->id, $other->id])->assertSessionHas('status', '2 concepten staan nu in het archief.');
        $this->assertSame('kept', PageCache::store()->get('mark'));
        $this->assertSoftDeleted($first);

        // It is nowhere any more, also not for who knows its address in the admin.
        $this->get('/page/concepten')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 0));
        foreach (["/page/edit/{$first->id}", "/page/bouwer/{$first->id}", "/page/concepten/{$first->id}/voorbeeld"] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/page/concepten/online', ['ids' => [$first->id]])->assertSessionHas('status', 'Er is niets online gezet.');
        $this->get('/beregening/putten')->assertNotFound();
        $this->get('/archief?zoek=putten')->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 1)
            ->where('rows.0.id', "concept:{$first->id}")->where('rows.0.cells.kind', 'Concept')->where('rows.0.cells.details', '/beregening/putten'));

        // The place can be made again, and then the old one has to wait.
        $again = $this->draft('Putten');
        $this->assertNotSame($first->id, $again->id);
        $both = ['items' => ["concept:{$first->id}", "concept:{$other->id}"]];
        $this->post('/archief/terugzetten', $both)->assertSessionHasErrors([
            'session' => "1 item teruggezet. Niet teruggezet: {$first->title}: op het adres /beregening/putten staat nu een andere pagina of een ander concept.",
        ]);
        $this->assertNotSoftDeleted($other);
        $this->assertTrue($other->refresh()->is_draft);
        $this->assertSame([['type' => 'usps']], PageLayout::query()->where('page_id', $other->id)->sole()->published);
        $this->discard([$again->id])->assertSessionHas('status', '1 concept staat nu in het archief.');

        // Of two with the same address only one comes back.
        $this->post('/archief/terugzetten', ['items' => ["concept:{$first->id}", "concept:{$again->id}"]])->assertSessionHasErrors('session');
        $this->assertSame(1, Page::withDrafts()->where('name', 'hvtberegening_putten')->count());
    }

    public function test_a_page_that_is_online_can_never_be_deleted(): void
    {
        $before = $this->all();
        $ids = array_slice(array_keys($before), 0, 100);
        $this->discard($ids)->assertSessionHas('status', 'Er is niets verwijderd.');
        $this->post('/archief/verwijderen', ['items' => array_map(static fn (int $id): string => "concept:{$id}", $ids), 'own_password' => 'geheim-wachtwoord'])
            ->assertSessionHas('status', '0 items definitief verwijderd.');
        $this->delete("/page/destroy/{$this->example->id}/destroy")->assertNotFound();
        $this->assertSame($before, $this->all());

        $draft = $this->draft('Putten');
        $this->post('/page/concepten/online', ['ids' => [$draft->id]]);
        $this->discard([$draft->id])->assertSessionHas('status', 'Er is niets verwijderd.');
        $this->get('/beregening/putten')->assertOk();
        // Not even by a mistake in the code.
        $this->expectException(QueryException::class);
        $draft->refresh()->delete();
    }

    public function test_deleting_for_good_takes_only_the_images_of_its_own(): void
    {
        $disk = Storage::fake('public');
        foreach (['eigen', 'blok', 'gedeeld'] as $name) {
            $disk->put("images/{$name}.png", 'x');
        }
        $this->example->update(['image3' => 'images/gedeeld.png']);
        $draft = $this->draft('Putten');
        $draft->update(['image1' => 'images/eigen.png']);
        PageLayout::query()->create(['page_id' => $draft->id, 'draft' => [['type' => 'gallery', 'items' => [['image' => 'images/blok.png']]]], 'version' => 1]);
        $this->discard([$draft->id]);
        $this->assertCount(3, $disk->files('images'));
        $this->post('/archief/verwijderen', ['items' => ["concept:{$draft->id}"], 'own_password' => 'geheim-wachtwoord'])->assertSessionHas('status', '1 item definitief verwijderd.');
        $this->assertModelMissing($draft);
        $this->assertDatabaseMissing('page_layouts', ['page_id' => $draft->id]);
        $this->assertSame(['images/gedeeld.png'], $disk->files('images'));
    }

    public function test_deleting_refuses_wrong_input_and_has_a_limit(): void
    {
        foreach ([[], 'x', ['x'], [[1]], [0], [-1], ['1 or 1=1'], range(1, 101)] as $ids) {
            $this->discard($ids)->assertSessionHasErrors();
        }
        for ($i = 0; $i < 52; $i++) {
            $this->discard([1])->assertSessionHas('status', 'Er is niets verwijderd.');
        }
        $this->discard([1])->assertTooManyRequests();
        auth()->logout();
        $this->flushSession();
        $this->discard([1])->assertRedirect('/login');
    }

    public function test_too_much_or_wrong_input_is_refused(): void
    {
        // More tries than somebody gets in a minute.
        $this->withoutMiddleware(ThrottleRequests::class);
        $before = Page::withDrafts()->count();
        $lines = static fn (int $number): string => implode("\n", array_map(static fn (int $i): string => 'Plaats '.str_repeat('a', $i), range(1, $number)));
        foreach (['/page/bulk', '/page/bulk/aanmaken'] as $path) {
            foreach ([
                'places' => [['places' => ''], ['places' => "\n , \n"], ['places' => $lines(LocationCopies::MAX_PLACES + 1)], ['places' => str_repeat('x', 20001)], ['places' => ['a']]],
                'example' => [['example' => ''], ['example' => '999999999'], ['example' => $this->page('about')->id], ['example' => ['1']], ['example' => '99999999999999999999']],
                'place' => [['place' => ''], ['place' => 'Elburg'], ['place' => '<b>'], ['place' => '.*'], ['place' => ['x']]],
            ] as $field => $wrong) {
                foreach ($wrong as $input) {
                    $this->post($path, [...$this->input('Putten'), ...$input])->assertSessionHasErrors($field);
                }
            }
        }
        $this->post('/page/bulk')->assertSessionHasErrors(['example', 'place', 'places']);
        // An example with images in its texts, many times.
        $this->example->update(['text4' => str_repeat('a', 1_900_000)]);
        $this->make($lines(50))->assertSessionHasErrors('places');
        $this->post('/page/concepten/online', ['ids' => range(1, 101)])->assertSessionHasErrors('ids');
        $this->assertSame($before, Page::withDrafts()->count());
    }

    public function test_a_name_that_makes_a_line_too_long_is_reported(): void
    {
        $this->example->update(['title2' => str_repeat('a', 246).' Nunspeet']);
        $this->check("Putten\nBergen op Zoom")->assertInertia(static fn (AssertableInertia $page) => $page->where('rows.0.state', 'new')->where('rows.1.state', 'long'));
        $this->make("Putten\nBergen op Zoom")->assertSessionHas('status', '1 pagina is als concept aangemaakt.');
    }

    public function test_the_most_places_at_once(): void
    {
        $names = array_map(static fn (int $i): string => 'Plaats '.str_repeat('a', intdiv($i, 26)).chr(97 + $i % 26), range(0, LocationCopies::MAX_PLACES - 1));
        $this->make(implode("\n", $names))->assertSessionHas('status', "100 pagina's zijn als concept aangemaakt.");
        $made = Page::withDrafts()->where('is_draft', true)->pluck('id')->all();
        $this->get('/page/concepten')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->has('rows', 100)->has('made', 100));
        $this->post('/page/concepten/online', ['ids' => $made])->assertSessionHas('status', "100 pagina's staan online.");
    }

    public function test_making_and_publishing_again_and_again_has_a_limit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->make('Elburg')->assertRedirect();
        }
        $this->make('Putten')->assertTooManyRequests();
        for ($i = 0; $i < 20; $i++) {
            $this->post('/page/concepten/online', ['ids' => [1]])->assertRedirect();
        }
        $this->post('/page/concepten/online', ['ids' => [1]])->assertTooManyRequests();
        $this->assertFalse(Page::withDrafts()->where('is_draft', true)->exists());
    }

    /** What the other parts of the site know of the pages. */
    private function siteWithout(): string
    {
        $known = array_map(static fn ($page): string => $page->key, $this->app->make(ContentPages::class)->all());

        return implode(',', $known).$this->get('/sitemap.xml')->getContent();
    }

    /** @return array<int, array<string, mixed>> */
    private function all(): array
    {
        return Page::withDrafts()->get()->mapWithKeys(static fn (Page $page): array => [$page->id => $page->getAttributes()])->all();
    }

    private function draft(string $place): Page
    {
        $this->make($place)->assertSessionHasNoErrors();

        return Page::withDrafts()->orderByDesc('id')->firstOrFail();
    }

    private function page(string $name): Page
    {
        return Page::withDrafts()->where('name', $name)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function input(string $places): array
    {
        return ['example' => (string) $this->example->id, 'place' => 'nunspeet', 'places' => $places];
    }

    /** @return TestResponse<Response> */
    private function check(string $places): TestResponse
    {
        return $this->post('/page/bulk', $this->input($places));
    }

    /** @return TestResponse<Response> */
    private function make(string $places): TestResponse
    {
        return $this->post('/page/bulk/aanmaken', $this->input($places));
    }

    /** @return TestResponse<Response> */
    private function discard(mixed $ids): TestResponse
    {
        return $this->post('/page/concepten/verwijderen', ['ids' => $ids]);
    }

    /** @return TestResponse<Response> */
    private function preview(string $place): TestResponse
    {
        return $this->postJson('/page/bulk/voorbeeld', [...$this->input(''), 'new' => $place]);
    }
}
