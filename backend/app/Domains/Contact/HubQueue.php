<?php

namespace App\Domains\Contact;

use App\Domains\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The requests that the Hub does not have yet. As with the mails the table of the requests is the queue itself: every request
 * since the connection was made without a number of the Hub. A request can be sent twice, but never not at all, and the Hub
 * takes the same key only once. While the Hub is away or restarts they simply wait here.
 */
final readonly class HubQueue
{
    /** Minutes until the next attempt, by the number of attempts so far; after that the last one. Each is longer than sending takes. */
    private const array WAIT = [2, 2, 5, 10, 30, 60];

    /** Days after which it stops trying. The Hub takes the moment of sending from the last 60 days. */
    private const int DAYS = 45;

    public function __construct(private Hub $hub, private Settings $settings) {}

    /** The next request to pass on, for this process only; its next attempt is already set for when this one fails. */
    public function take(): ?ContactRequest
    {
        if (! $this->hub->isOn()) {
            return null;
        }

        return DB::transaction(function (): ?ContactRequest {
            $request = $this->waiting()->where(static fn (Builder $query) => $query->whereNull('hub_due_at')->orWhere('hub_due_at', '<=', now()))
                ->orderBy('id')->lock('for update skip locked')->first();
            $request?->update([
                'hub_key' => $request->hub_key ?? (string) Str::uuid(),
                'hub_attempts' => $request->hub_attempts + 1,
                'hub_due_at' => now()->addMinutes(self::WAIT[min($request->hub_attempts, count(self::WAIT) - 1)]),
            ]);

            return $request;
        });
    }

    /** After a new connection, which can be what was wrong. */
    public function retryNow(): void
    {
        $this->waiting()->update(['hub_due_at' => null, 'hub_attempts' => 0]);
    }

    /** How many requests have been waiting for more than an hour, so that somebody has to look. A refused one says so itself and would hide the next problem. */
    public function late(): int
    {
        return $this->hub->isOn() ? $this->waiting()->where('created_at', '<', now()->subHour())
            ->where(static fn (Builder $query) => $query->whereNull('hub_error')->orWhere('hub_error', '!=', Hub::REFUSED))->count() : 0;
    }

    /** @return Builder<ContactRequest> Not those in the archive, from the old site or from before the connection. */
    private function waiting(): Builder
    {
        $since = $this->settings->get(Settings::HUB_SINCE);
        $first = now()->subDays(self::DAYS);

        return ContactRequest::query()->whereNull('hub_number')->whereNull('old_id')
            ->where('created_at', '>=', $since === '' ? now() : Carbon::parse($since)->max($first));
    }
}
