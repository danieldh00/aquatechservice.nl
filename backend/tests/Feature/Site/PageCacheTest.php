<?php

namespace Tests\Feature\Site;

use App\Domains\Site\Models\Page;
use App\Domains\Site\PageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    public function test_another_way_to_write_an_address_uses_the_kept_page_and_is_not_kept_itself(): void
    {
        $visit = fn (string $path) => $this->get($path, ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->inertiaVersion()]);

        $visit('/%6fver-ons')->assertHeader('X-Page-Cache', 'miss');
        $visit('/over-ons')->assertHeader('X-Page-Cache', 'miss')->assertJsonPath('url', '/over-ons');
        $visit('/o%76er-ons')->assertHeader('X-Page-Cache', 'hit')->assertJsonPath('url', '/over-ons');

        // With a port in the address.
        $visit('http://localhost:1234/diensten')->assertHeader('X-Page-Cache', 'miss');
        $visit('http://localhost/diensten')->assertHeader('X-Page-Cache', 'miss');
        $visit('http://localhost:1235/diensten')->assertHeader('X-Page-Cache', 'hit');
        $visit('http://localhost/diensten')->assertHeader('X-Page-Cache', 'hit');

        Page::query()->where('name', 'like', Page::LOCATION.'%')->firstOrFail()->update(['name' => Page::LOCATION.'nieuwe één']);
        $visit('/hvtberegening/nieuwe%20%C3%A9%C3%A9n')->assertHeader('X-Page-Cache', 'miss');
        $visit('/hvtberegening/nieuwe%20%C3%A9%C3%A9n')->assertHeader('X-Page-Cache', 'hit');
        $visit('/diensten/water-&-pomptechniek')->assertHeader('X-Page-Cache', 'miss');
        $visit('/diensten/water-&-pomptechniek')->assertHeader('X-Page-Cache', 'hit');
    }

    public function test_a_question_for_only_the_headers_leaves_no_empty_page(): void
    {
        $this->call('HEAD', '/sitemap.xml')->assertOk()->assertHeader('X-Page-Cache', 'miss');
        $this->get('/sitemap.xml')->assertHeader('X-Page-Cache', 'miss')->assertSee('/diensten', false);
        $this->call('HEAD', '/sitemap.xml')->assertOk()->assertHeader('X-Page-Cache', 'hit');
        $this->get('/sitemap.xml')->assertHeader('X-Page-Cache', 'hit')->assertSee('/diensten', false);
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

    public function test_the_pages_are_cleared_when_the_content_is_really_saved(): void
    {
        $before = PageCache::version();
        DB::transaction(function () use ($before): void {
            Page::query()->firstOrFail()->update(['title' => 'Nieuw']);
            $this->assertSame($before, PageCache::version());
        });
        $this->assertNotSame($before, PageCache::version());
    }

    public function test_a_cache_that_cannot_be_written_is_no_reason_for_an_error(): void
    {
        // A file where a folder should be: every write and the clearing fail.
        $file = (string) tempnam(sys_get_temp_dir(), 'pages');
        config(['cache.stores.pages' => ['driver' => 'file', 'path' => $file]]);
        Cache::forgetDriver('pages');
        $this->get('/sitemap.xml')->assertOk()->assertHeader('X-Page-Cache', 'miss');
        Page::query()->firstOrFail()->update(['title' => 'Nieuw']);
        $this->get('/sitemap.xml')->assertOk();
        unlink($file);
    }
}
