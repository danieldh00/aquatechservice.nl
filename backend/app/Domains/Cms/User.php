<?php

namespace App\Domains\Cms;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/**
 * Someone who can sign in to the CMS. The first one is made with `php artisan cms:gebruiker`, the others in the CMS.
 *
 * @property list<string>|null $mfa_recovery_codes
 */
#[Unguarded]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes'])]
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
        self::saved(static function (self $user): void {
            if ($user->wasChanged('password')) {
                Mfa::clearLimits($user);
            }
        });
        // Taking someone out of the archive must not give access by itself: that takes a new password.
        self::deleting(static function (self $user): void {
            if (! $user->isForceDeleting()) {
                $user->unlinkMicrosoft();
                $user->removeMfa();
                $user->update(['password' => Str::random(60)]);
            }
        });
    }

    public function hasMfa(): bool
    {
        // Not decrypted, so that a wrong key of the app never looks like no MFA.
        return $this->getRawOriginal('mfa_secret') !== null;
    }

    /** Stands for the MFA the user has now, without giving anything away; null without MFA. */
    public function mfaMark(): ?string
    {
        $secret = $this->getRawOriginal('mfa_secret');

        return is_string($secret) ? hash('sha256', $secret) : null;
    }

    public function recoveryCodesLeft(): int
    {
        return count($this->mfa_recovery_codes ?? []);
    }

    public function removeMfa(): void
    {
        $this->mfa_secret = null;
        $this->mfa_recovery_codes = null;
        $this->mfa_last_step = null;
    }

    public function unlinkMicrosoft(): void
    {
        $this->microsoft_tenant_id = null;
        $this->microsoft_id = null;
        $this->microsoft_name = null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed', 'mfa_secret' => 'encrypted', 'mfa_recovery_codes' => 'encrypted:array'];
    }
}
