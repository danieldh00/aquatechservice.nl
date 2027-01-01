<?php

namespace App\Domains\Transfer;

use App\Domains\Contact\ContactRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Writes what visitors asked, with their photos, for `website:aanvragen-inlezen` of the Hub: one JSON object per line, with a head and a
 * tail that has the number of requests and a checksum. It holds personal data, so it only goes straight into the Hub, never to a file or a
 * screen. The archive comes along, marked as such.
 *
 * Every request has a key that the Hub takes only once, so this can run again for what came in later. It is the key with which HubQueue
 * sends a request. So a request without one gets it here, and that is the only thing that changes on this side.
 */
final class ContactExport
{
    public const int FORMAT = 1;

    /** In front of the number in the old CMS. The Hub leaves these out of its figures, as Kpis does here. */
    private const string OLD = 'oud-';

    private const int ROWS_PER_QUERY = 100;

    /**
     * @param  callable(string): void  $write  gets every line, without its line end
     * @return int the number of requests
     */
    public function write(callable $write): int
    {
        // One statement per request, with the condition again: HubQueue can be giving the same request a key.
        foreach (ContactRequest::withTrashed()->whereNull('hub_key')->whereNull('old_id')->pluck('id') as $id) {
            ContactRequest::withTrashed()->whereKey($id)->whereNull('hub_key')->toBase()->update(['hub_key' => (string) Str::uuid()]);
        }

        return DB::transaction(function () use ($write): int {
            // Not inside the transaction of a test.
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }
            $write(TransferExport::json(['format' => self::FORMAT, 'site' => 'aquatechservice', 'kind' => 'aanvragen']));
            $sums = [];
            // Requests of the old CMS can be without a moment. Then the one before it gives the nearest.
            $last = ContactRequest::withTrashed()->whereNotNull('created_at')->oldest()->first()?->created_at;
            // From the old site first, so that the numbers in the Hub follow the order in which they came in.
            // One that came in after the keys above has none yet: the next run takes it.
            $query = ContactRequest::withTrashed()->where(static fn (Builder $keyed) => $keyed->whereNotNull('hub_key')->orWhereNotNull('old_id'))->orderByRaw('old_id is null')->orderBy('old_id')->orderBy('id');
            for ($page = 0; ; $page++) {
                $requests = $query->clone()->offset($page * self::ROWS_PER_QUERY)->limit(self::ROWS_PER_QUERY)->get();
                foreach ($requests as $request) {
                    $last = $request->created_at ?? $last;
                    $photo = $request->photo === null ? null : Storage::disk('local')->get($request->photo);
                    $row = self::row($request, $last, $photo);
                    $sums[] = hash('sha256', TransferExport::json($row));
                    $write(TransferExport::json(['request' => $row, ...($photo === null ? [] : ['content' => base64_encode($photo)])]));
                }
                if ($requests->count() < self::ROWS_PER_QUERY) {
                    break;
                }
            }
            $write(TransferExport::json(['count' => count($sums), 'sum' => TransferExport::sum($sums)]));

            return count($sums);
        });
    }

    /** @return array<string, string|bool|null> */
    private static function row(ContactRequest $request, ?CarbonInterface $moment, ?string $photo): array
    {
        return [
            'key' => $request->old_id === null ? (string) $request->hub_key : self::OLD.$request->old_id,
            'name' => $request->fullName(),
            'email' => (string) $request->email,
            'phone' => (string) $request->phone,
            'address' => (string) $request->address,
            'message' => (string) $request->message,
            'source' => $request->source,
            'campaign' => $request->campaign,
            'sent_at' => $moment?->toIso8601ZuluString(),
            'dated' => $request->created_at !== null,
            'archived' => $request->trashed(),
            // The Hub tells in the request when the site lost a photo.
            'photo' => $photo === null ? ($request->photo === null ? null : 'missing') : hash('sha256', $photo),
        ];
    }
}
