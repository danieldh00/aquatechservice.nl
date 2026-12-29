<?php

namespace Tests\Feature\Site;

use App\Domains\Site\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PageCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_comes_from_the_cache_until_the_content_changes(): void
    {
        $this->get('/sitemap.xml')->assertHeader('X-Page-Cache', 'miss');
        $this->get('/sitemap.xml')->assertHeader('X-Page-Cache', 'hit')
            ->assertHeader('Content-Type', 'text/xml; charset=UTF-8')
            ->assertSee('/diensten', false);

        Page::query()->where('name', 'like', Page::LOCATION.'%')->firstOrFail()->update(['name' => Page::LOCATION.'nieuwstad']);
        $this->get('/sitemap.xml')->assertHeader('X-Page-Cache', 'miss')->assertSee('/hvtberegening/nieuwstad', false);
    }

    public function test_a_visit_from_the_page_and_a_document_are_kept_apart(): void
    {
        $version = $this->inertiaVersion();
        $visit = fn () => $this->get('/contact', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version]);

        $visit()->assertHeader('X-Page-Cache', 'miss')->assertJsonPath('component', 'ContactPage');
        $visit()->assertHeader('X-Page-Cache', 'hit')->assertHeader('X-Inertia', 'true')->assertJsonPath('component', 'ContactPage');
        $this->flushHeaders()->get('/contact')->assertHeader('X-Page-Cache', 'miss')->assertSee('<!DOCTYPE html>', false);
    }

    public function test_two_releases_do_not_use_each_others_pages(): void
    {
        $this->get('/sitemap.xml');
        config(['app.release' => 'next']);
        $this->get('/sitemap.xml')->assertHeader('X-Page-Cache', 'miss');
        config(['app.release' => 'local']);
        $this->get('/sitemap.xml')->assertHeader('X-Page-Cache', 'hit');
    }

    public function test_a_page_that_was_not_rendered_on_the_server_is_not_kept(): void
    {
        $this->get('/contact')->assertOk();
        $this->get('/contact')->assertHeader('X-Page-Cache', 'miss');
    }

    public function test_other_addresses_and_questions_are_not_kept(): void
    {
        $this->get('/hvtberegening/_')->assertOk()->assertHeader('X-Page-Cache', 'bypass');
        $this->get('/contact?a=b')->assertOk()->assertHeader('X-Page-Cache', 'bypass');
        $this->get('/bestaat-niet')->assertNotFound();
    }

    public function test_a_browser_with_the_previous_build_is_told_to_load_the_page_again(): void
    {
        $this->get('/contact', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'oud'])->assertStatus(409);
    }

    public function test_the_browser_gets_an_empty_answer_when_nothing_changed(): void
    {
        $etag = (string) $this->get('/sitemap.xml')->headers->get('ETag');
        $this->get('/sitemap.xml', ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_the_public_site_sets_no_cookies(): void
    {
        $this->assertSame([], $this->get('/')->assertOk()->headers->getCookies());
    }

    private function inertiaVersion(): string
    {
        $manifest = public_path('build/manifest.json');

        return file_exists($manifest) ? (string) hash_file('xxh128', $manifest) : '';
    }
}
