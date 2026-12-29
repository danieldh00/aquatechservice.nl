<?php

namespace App\Domains\Cms;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Someone who can sign in to the CMS. Made with `php artisan cms:gebruiker`. */
#[Unguarded]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
