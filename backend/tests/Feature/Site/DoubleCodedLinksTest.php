<?php

namespace Tests\Feature\Site;

use App\Domains\Builder\PageLayout;
use App\Domains\Site\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DoubleCodedLinksTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD = '<p>Eigen tekst &amp;amp; meer <a href="../../diensten/a-&amp;amp;-b">a &amp;amp; b</a> <a href="/diensten/c-&amp;-d">c</a> <a href="https://example.com/?a=1&amp;amp;b">e</a></p>';

    private const string NEW = '<p>Eigen tekst &amp;amp; meer <a href="../../diensten/a-&amp;-b">a &amp;amp; b</a> <a href="/diensten/c-&amp;-d">c</a> <a href="https://example.com/?a=1&amp;amp;b">e</a></p>';

    public function test_only_the_address_of_the_link_changes(): void
    {
        $page = Page::query()->where('name', 'contact')->firstOrFail();
        $page->update(['text5' => self::OLD]);
        $blocks = [['type' => 'text', 'html' => self::OLD]];
        $layout = PageLayout::query()->create(['page_id' => $page->id, 'published' => $blocks, 'live' => true, 'version' => 1]);

        $this->migrate();
        $this->migrate();

        $this->assertSame(self::NEW, $page->refresh()->text5);
        $this->assertSame([self::NEW, null], [data_get($layout->refresh()->published, '0.html'), $layout->draft]);
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_30_000002_repair_double_coded_links.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
    }
}
