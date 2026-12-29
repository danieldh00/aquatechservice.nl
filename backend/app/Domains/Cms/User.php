<?php

namespace App\Domains\Cms;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/** Someone who can sign in to the CMS. The first one is made with `php artisan cms:gebruiker`, the others in the CMS. */
#[Unguarded]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use SoftDeletes;

    protected static function booted(): void
    {
        // Signs out browsers that were remembered with the old password; AuthenticateSession ends the open sessions.
        self::saving(static function (self $user): void {
            if ($user->isDirty('password')) {
                $user->setRememberToken(Str::random(60));
            }
        });
        // Taking someone out of the archive must not give access by itself: that takes a new password.
        self::deleting(static function (self $user): void {
            if (! $user->isForceDeleting()) {
                $user->update(['password' => Str::random(60)]);
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
