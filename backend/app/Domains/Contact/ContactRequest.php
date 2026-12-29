<?php

namespace App\Domains\Contact;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** One sent contact or quote form. The photo is on the private disk: only the CMS shows it. */
#[Unguarded]
class ContactRequest extends Model
{
    protected $casts = ['mailed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(static function (self $request): void {
            if ($request->photo !== null) {
                Storage::disk('local')->delete($request->photo);
            }
        });
    }

    public function fullName(): string
    {
        return "{$this->first_name} {$this->last_name}";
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
