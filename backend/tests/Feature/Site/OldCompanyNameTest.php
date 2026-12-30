<?php

namespace Tests\Feature\Site;

use App\Domains\Builder\PageLayout;
use App\Domains\Settings\Settings;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Review;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OldCompanyNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_name_changes_in_texts_and_not_in_links_and_files(): void
    {
        $old = "<p>HVT Beregening en hvt&nbsp;beregening, of HVT\u{A0}Beregening. <a href=\"/hvtberegening/elburg\">x</a> <a href=\"/pdf/Privacyverklaring HVT Beregening.pdf\">y</a> info@hvtberegening.nl</p>";
        $new = '<p>Aquatech Service en Aquatech Service, of Aquatech Service. <a href="/hvtberegening/elburg">x</a> <a href="/pdf/Privacyverklaring HVT Beregening.pdf">y</a> info@hvtberegening.nl</p>';
        $full = str_pad('HVT Beregening', 255, '.');
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['text1' => $old, 'title2' => 'Wij zijn HVT Beregening', 'title3' => $full, 'image1' => 'images/1_HVT Beregening.webp']);
        $name = Page::query()->create(['name' => 'Samen met HVT Beregening']);
        $layout = PageLayout::query()->create(['page_id' => $page->id, 'published' => [['type' => 'text', 'html' => $old]], 'live' => true, 'version' => 1]);
        $review = Review::query()->firstOrFail();
        $review->update(['text' => 'Ik vond HVT, en HVT Beregening kwam. Zie hvtberegening.nl.']);
        app(Settings::class)->save([Settings::COPY_TEXT => 'Groet, HVT Beregening', Settings::RECIPIENTS => 'a@example.com']);

        $migration = require database_path('migrations/2026_12_30_000004_replace_the_old_company_name.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
        $migration->up();

        $page->refresh();
        $this->assertSame([$new, 'Wij zijn Aquatech Service', $full, 'images/1_HVT Beregening.webp'], [$page->text1, $page->title2, $page->title3, $page->image1]);
        $this->assertSame('Samen met HVT Beregening', $name->refresh()->name);
        $this->assertSame($new, data_get($layout->refresh()->published, '0.html'));
        $this->assertSame('Ik vond [Aquatech Service], en [Aquatech Service] kwam. Zie hvtberegening.nl.', $review->refresh()->text);
        $settings = app(Settings::class);
        $settings->reload();
        $this->assertSame('Groet, Aquatech Service', $settings->get(Settings::COPY_TEXT));
    }
}
