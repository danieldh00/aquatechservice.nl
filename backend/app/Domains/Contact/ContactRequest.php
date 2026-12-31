<?php

namespace App\Domains\Contact;

use App\Domains\Statistics\Source;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** One sent contact or quote form. The photo is on the private disk: only the CMS shows it. */
#[Unguarded]
class ContactRequest extends Model
{
    use SoftDeletes;

    /** The numbers in the old CMS of imported requests that were deleted for good: a new import leaves them out. */
    public const string DELETED_OLD = 'deleted_old_contact_requests';

    protected $casts = ['mailed_at' => 'datetime', 'mail_due_at' => 'datetime', 'mail_attempts' => 'integer', 'hub_due_at' => 'datetime', 'hub_attempts' => 'integer'];

    protected static function booted(): void
    {
        // In the archive it still has its photo.
        static::forceDeleted(static function (self $request): void {
            if ($request->old_id !== null) {
                DB::table(self::DELETED_OLD)->insertOrIgnore(['old_id' => $request->old_id]);
            }
            if ($request->photo !== null) {
                $photo = $request->photo;
                DB::afterCommit(static fn (): bool => Storage::disk('local')->delete($photo));
            }
        });
    }

    public function fullName(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /** For the CMS: where the visitor came from, with the campaign of an advertisement; null when that is not known. */
    public function origin(): ?string
    {
        $source = Source::tryFrom((string) $this->source)?->label();

        return $source === null || $this->campaign === null ? $source : "{$source}, campagne {$this->campaign}";
    }

    /** For the CMS: why the mail failed and when the next attempt is; null when it did not fail. */
    public function mailProblem(): ?string
    {
        return $this->mail_error === null || $this->mailed_at !== null || $this->mail_due_at?->isFuture() !== true
            ? $this->mail_error
            : "{$this->mail_error} Volgende poging: {$this->mail_due_at->timezone('Europe/Amsterdam')->format('d-m-Y H:i')}.";
    }

    /** For the CMS: the number in the Hub, or why it is not there yet; null when there is nothing to say. */
    public function hubStatus(): ?string
    {
        return match (true) {
            $this->hub_number !== null => "In de Hub als {$this->hub_number}.",
            $this->hub_error !== null => "Nog niet in de Hub. {$this->hub_error}",
            default => null,
        };
    }

    /** For the CMS: whether the mail about this request went out. */
    public function mailStatus(): string
    {
        return match (true) {
            $this->mail_error !== null => 'Mislukt',
            $this->mailed_at !== null => 'Verstuurd',
            $this->old_id !== null => 'Geïmporteerd',
            default => 'Nog niet verstuurd',
        };
    }
}
