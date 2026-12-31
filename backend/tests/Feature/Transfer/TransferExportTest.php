<?php

namespace Tests\Feature\Transfer;

use App\Domains\Builder\PageLayout;
use App\Domains\Clarity\ClarityDay;
use App\Domains\Contact\ContactRequest;
use App\Domains\Settings\Setting;
use App\Domains\Settings\Settings;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Review;
use App\Domains\Statistics\PageView;
use App\Domains\Transfer\TransferExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Everything of this site for the Hub (Melding: TAK-0635). */
final class TransferExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_content_drafts_archive_figures_settings_and_images_go_along(): void
    {
        $draft = Page::query()->create(['name' => 'Concept', 'text1' => 'Hé "daar"', 'is_draft' => true]);
        PageLayout::query()->create(['page_id' => $draft->id, 'draft' => [['type' => 'usps']], 'version' => 3]);
        $review = Review::query()->firstOrFail();
        $review->delete();
        PageView::query()->insert(['day' => '2026-12-30', 'path' => '/', 'source' => 'google', 'views' => 4]);
        ClarityDay::query()->insert(['day' => '2026-12-30', 'path' => '/', 'sessions' => 1, 'scroll' => 61.37, 'seconds' => 2, 'dead_clicks' => 0, 'rage_clicks' => 0, 'quick_backs' => 0, 'errors' => 0]);
        $this->app->make(Settings::class)->save([Settings::AI_KEY => 'sk-test', Settings::CITY => 'Ermelo', Settings::HUB_TOKEN => 'token-van-de-hub']);
        Storage::disk('public')->put('images/a.png', "\x00\xffbeeld");
        Storage::disk('public')->put('images/.gitignore', '*');

        [$rows, $tail] = $this->export();

        $pages = array_column($rows['pages'], null, 'id');
        self::assertSame('Hé "daar"', $pages[(string) $draft->id]['text1']);
        self::assertSame('true', $pages[(string) $draft->id]['is_draft']);
        self::assertSame((string) $draft->id, $rows['page_layouts'][0]['page_id']);
        self::assertNotNull(array_column($rows['reviews'], 'deleted_at', 'id')[(string) $review->id]);
        self::assertSame('61.37', $rows['clarity_days'][0]['scroll']);
        self::assertContains(['name' => Settings::AI_KEY, 'value' => 'sk-test', 'secret' => 'true'], $rows['settings']);
        self::assertContains(['name' => Settings::CITY, 'value' => 'Ermelo', 'secret' => 'false'], $rows['settings']);
        self::assertNotContains(Settings::HUB_TOKEN, array_column($rows['settings'], 'name'));
        self::assertSame([['path' => 'images/a.png', 'sha256' => hash('sha256', "\x00\xffbeeld"), 'size' => '7']], $rows['files']);
        foreach (array_keys(TransferExport::TABLES) as $table) {
            self::assertSame(DB::table($table)->count(), $tail['counts'][$table], $table);
        }
    }

    public function test_nothing_about_visitors_or_users_goes_along(): void
    {
        ContactRequest::query()->create(['first_name' => 'Voornaam', 'last_name' => 'Zq7Merk', 'email' => 'zq7merk@example.com', 'message' => 'Hallo']);

        self::assertStringNotContainsStringIgnoringCase('zq7merk', implode("\n", $this->lines()));
    }

    public function test_every_table_and_column_goes_along_or_stays_on_purpose(): void
    {
        $tables = array_column(Schema::getTables(DB::getSchemaBuilder()->getCurrentSchemaName()), 'name');
        self::assertEqualsCanonicalizing($tables, [...array_keys(TransferExport::TABLES), ...TransferExport::LEFT]);
        foreach (TransferExport::TABLES as $table => $columns) {
            // The users stay behind, so who saved a page last does too.
            self::assertEqualsCanonicalizing(array_values(array_diff(Schema::getColumnListing($table), ['updated_by'])), $columns, $table);
        }
    }

    public function test_a_key_that_cannot_be_opened_stops_it(): void
    {
        Setting::query()->create(['name' => Settings::AI_KEY, 'value' => 'from-another-app-key']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(Settings::AI_KEY);
        $this->lines();
    }

    /** @return list<string> */
    private function lines(): array
    {
        $lines = [];
        $this->app->make(TransferExport::class)->write(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        return $lines;
    }

    /** @return array{array<string, list<array<string, string|null>>>, array{counts: array<string, int>, sums: array<string, string>}} */
    private function export(): array
    {
        $lines = $this->lines();
        self::assertSame('{"format":1,"site":"aquatechservice"}', array_shift($lines));
        /** @var array{counts: array<string, int>, sums: array<string, string>} $tail */
        $tail = json_decode((string) array_pop($lines), true, flags: JSON_THROW_ON_ERROR);
        $rows = [];
        foreach ($lines as $line) {
            /** @var array{table: string, row: array<string, string|null>} $entry */
            $entry = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $rows[$entry['table']][] = $entry['row'];
        }

        return [$rows, $tail];
    }
}
