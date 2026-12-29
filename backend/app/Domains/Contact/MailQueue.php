<?php

namespace App\Domains\Contact;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The requests that still have to be mailed. The table of the requests is the queue itself (`mail_due_at`), so a request that is
 * kept is also in the queue. When the process stops halfway, the next attempt simply comes later: a mail can then arrive twice,
 * but never not at all.
 */
final class MailQueue
{
    /** Minutes until the next attempt, by the number of attempts so far; after that the last one. Each is longer than sending takes. */
    private const array WAIT = [5, 15, 60, 180, 360, 720, 1440];

    /** Days after which it stops trying; the dashboard keeps showing the request. */
    private const int DAYS = 14;

    /** Minutes in which a new request has normally been mailed. */
    private const int NORMAL = 10;

    /** The next request to mail, for this process only; its next attempt is already set for when this one fails. */
    public function take(): ?ContactRequest
    {
        return DB::transaction(static function (): ?ContactRequest {
            $request = self::waiting()->where('mail_due_at', '<=', now())->orderBy('mail_due_at')->orderBy('id')
                ->lock('for update skip locked')->first();
            $request?->update([
                'mail_attempts' => $request->mail_attempts + 1,
                'mail_due_at' => now()->addMinutes(self::WAIT[min($request->mail_attempts, count(self::WAIT) - 1)]),
            ]);

            return $request;
        });
    }

    /** After a change of the settings, which can be what was wrong. */
    public function retryNow(): void
    {
        self::waiting()->whereNotNull('mail_error')->update(['mail_due_at' => now(), 'mail_attempts' => 0]);
    }

    /** Whether a request has been waiting for more than an hour, so that somebody has to look. */
    public function isStuck(): bool
    {
        return self::waiting()->where('created_at', '<', now()->subHour())->exists();
    }

    /** @return Builder<ContactRequest> Requests that the company did not get, or not again when somebody asked for that. */
    public static function notSent(): Builder
    {
        return ContactRequest::query()->where(static fn (Builder $query) => $query->whereNotNull('mail_error')
            ->orWhere(static fn (Builder $query) => $query->whereNull('mailed_at')->whereNull('old_id')
                ->where('created_at', '<', now()->subMinutes(self::NORMAL))));
    }

    /** @return Builder<ContactRequest> Not those in the archive. */
    private static function waiting(): Builder
    {
        return ContactRequest::query()->whereNotNull('mail_due_at')->whereNull('mailed_at')
            ->where('created_at', '>', now()->subDays(self::DAYS));
    }
}
