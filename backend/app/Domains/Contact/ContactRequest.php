<?php

namespace App\Domains\Contact;

use App\Domains\Statistics\Source;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** One sent contact or quote form. The photo is on the private disk: only the CMS shows it. */
#[Unguarded]
class ContactRequest extends Model
{
    /** The numbers in the old CMS of imported requests that were deleted here: a new import leaves them out. */
    public const string DELETED_OLD = 'deleted_old_contact_requests';

    protected $casts = ['mailed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(static function (self $request): void {
            if ($request->old_id !== null) {
                DB::table(self::DELETED_OLD)->insertOrIgnore(['old_id' => $request->old_id]);
            }
            if ($request->photo !== null) {
                Storage::disk('local')->delete($request->photo);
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
