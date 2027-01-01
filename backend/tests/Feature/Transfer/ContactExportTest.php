<?php

namespace Tests\Feature\Transfer;

use App\Domains\Contact\ContactRequest;
use App\Domains\Transfer\ContactExport;
use App\Domains\Transfer\TransferExport;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** What visitors asked, for the Hub (Melding: TAK-0635). */
final class ContactExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_request_goes_along_once_with_its_photo_and_the_key_of_the_queue(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('photos/a.jpg', "\xff\xd8beeld");
        $new = $this->request(['created_at' => '2026-12-30 10:00:00', 'photo' => 'photos/a.jpg', 'source' => 'ad', 'campaign' => 'najaar']);
        $sent = $this->request(['created_at' => '2026-12-31 10:00:00', 'photo' => 'photos/weg.jpg', 'hub_key' => '00000000-0000-4000-8000-000000000001']);
        $sent->delete();
        $this->request(['old_id' => 7, 'created_at' => '2024-02-01 09:00:00']);
        $this->request(['old_id' => 8])->forceFill(['created_at' => null])->save();

        [$rows, $contents, $tail] = $this->export();

        self::assertSame(['oud-7', 'oud-8', $new->refresh()->hub_key, '00000000-0000-4000-8000-000000000001'], array_column($rows, 'key'));
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $new->hub_key);
        self::assertSame(['key' => $new->hub_key, 'name' => 'Test Bezoeker', 'email' => 'bezoeker@example.com', 'phone' => '', 'address' => '', 'message' => "Hé \"daar\"\nregel twee",
            'source' => 'ad', 'campaign' => 'najaar', 'sent_at' => '2026-12-30T10:00:00Z', 'dated' => true, 'archived' => false, 'photo' => hash('sha256', "\xff\xd8beeld")], $rows[2]);
        self::assertSame([null, null, base64_encode("\xff\xd8beeld"), null], $contents);
        self::assertSame(['2024-02-01T09:00:00Z', false], [$rows[1]['sent_at'], $rows[1]['dated']], 'without a moment it gets the one before it');
        self::assertSame([true, 'missing'], [$rows[3]['archived'], $rows[3]['photo']]);
        self::assertSame(['count' => 4, 'sum' => TransferExport::sum(array_map(static fn (array $row): string => hash('sha256', TransferExport::json($row)), $rows))], $tail);

        self::assertSame($rows, $this->export()[0], 'a second time gives the same keys');
    }

    public function test_more_than_one_query_and_none_at_all(): void
    {
        self::assertSame(0, $this->export()[2]['count']);
        for ($number = 0; $number < 101; $number++) {
            $this->request([]);
        }

        [$rows] = $this->export();

        self::assertCount(101, array_column($rows, null, 'key'));
    }

    public function test_a_request_that_comes_in_meanwhile_waits_for_the_next_run(): void
    {
        $first = $this->request([]);
        ContactRequest::query()->whereKey($first->id)->update(['hub_key' => null]);
        // Right after the first one got its key.
        $late = null;
        DB::listen(function (QueryExecuted $query) use (&$late): void {
            if ($late === null && str_starts_with($query->sql, 'update "contact_requests"')) {
                $late = false;
                $late = $this->request(['message' => 'Later']);
            }
        });

        self::assertSame([$first->refresh()->message], array_column($this->export()[0], 'message'));
        self::assertCount(2, $this->export()[0]);
    }

    /** @param  array<string, mixed>  $fields */
    private function request(array $fields): ContactRequest
    {
        return ContactRequest::query()->create(['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => "Hé \"daar\"\nregel twee", ...$fields]);
    }

    /** @return array{list<array<string, mixed>>, list<string|null>, array<string, mixed>} */
    private function export(): array
    {
        $lines = [];
        $this->app->make(ContactExport::class)->write(static function (string $line) use (&$lines): void {
            /** @var array<string, mixed> $entry */
            $entry = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $lines[] = $entry;
        });
        self::assertSame(['format' => 1, 'site' => 'aquatechservice', 'kind' => 'aanvragen'], array_shift($lines));
        /** @var array<string, mixed> $tail */
        $tail = array_pop($lines);
        /** @var list<array<string, mixed>> $rows */
        $rows = array_column($lines, 'request');

        return [$rows, array_map(static fn (array $line): ?string => is_string($line['content'] ?? null) ? $line['content'] : null, $lines), $tail];
    }
}
