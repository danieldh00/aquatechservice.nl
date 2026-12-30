<?php

namespace Tests\Feature\Site;

use App\Domains\Builder\PageLayout;
use App\Domains\Settings\Settings;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Review;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OldMailDomainTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD = '<p>Eigen tekst <a href="tel:+310647212019">06-47212019</a> <a href="mailto:Info@HVTberegening.nl">info@hvtberegening.nl</a>, zie <a href="/hvtberegening/elburg">hvtberegening.nl</a></p>';

    private const string NEW = '<p>Eigen tekst <a href="tel:+31647212019">06-47212019</a> <a href="mailto:Info@aquatechservice.nl">info@aquatechservice.nl</a>, zie <a href="/hvtberegening/elburg">hvtberegening.nl</a></p>';

    #[TestWith(['/contact'])]
    #[TestWith(['/offerte-aanvragen'])]
    public function test_the_page_links_to_the_mailbox_and_phone_of_now(string $address): void
    {
        $this->get($address)->assertOk()
            ->assertSee('mailto:info@aquatechservice.nl')->assertDontSee('@hvtberegening.nl')
            ->assertSee('tel:+31647212019')->assertDontSee('tel:+310647212019');
    }

    public function test_only_the_address_changes_in_texts_of_the_admin(): void
    {
        $page = Page::query()->where('name', 'contact')->firstOrFail();
        $page->update(['text5' => self::OLD, 'title2' => 'mail@hvtberegening.nl', 'title3' => str_pad('a@hvtberegening.nl', 255, '.')]);
        $draft = Page::query()->create(['name' => 'hvtberegening_test', 'is_draft' => true, 'text1' => 'mailto:info%40hvtberegening.nl']);
        $draft->delete();
        $review = Review::query()->firstOrFail();
        $review->update(['text' => self::OLD]);
        $blocks = [['type' => 'text', 'html' => self::OLD]];
        $layout = PageLayout::query()->create(['page_id' => $page->id, 'published' => $blocks, 'previous' => $blocks, 'live' => true, 'version' => 1]);

        $this->migrate();
        $this->migrate();

        $page->refresh();
        $this->assertSame([self::NEW, 'mail@aquatechservice.nl'], [$page->text5, $page->title2]);
        $this->assertSame(str_pad('a@hvtberegening.nl', 255, '.'), $page->title3);
        $this->assertSame(['hvtberegening_test', 'mailto:info%40aquatechservice.nl'], array_values((array) DB::table('pages')->where('id', $draft->id)->first(['name', 'text1'])));
        $this->assertSame(self::NEW, $review->refresh()->text);
        $layout->refresh();
        $this->assertSame([self::NEW, self::NEW, null], [data_get($layout->published, '0.html'), data_get($layout->previous, '0.html'), $layout->draft]);
    }

    public function test_the_mailbox_and_receivers_of_the_form_stay(): void
    {
        $settings = app(Settings::class);
        $settings->save([Settings::RECIPIENTS => 'a@hvtberegening.nl', Settings::SENDER => 'b@hvtberegening.nl', Settings::COPY_TEXT => 'Mail info@hvtberegening.nl.']);

        $this->migrate();

        $settings->reload();
        $this->assertSame(['a@hvtberegening.nl', 'b@hvtberegening.nl', 'Mail info@aquatechservice.nl.'], array_map($settings->get(...), [Settings::RECIPIENTS, Settings::SENDER, Settings::COPY_TEXT]));
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_30_000001_replace_the_old_mail_domain.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
    }
}
