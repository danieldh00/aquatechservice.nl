<?php

namespace App\Domains\Site\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Unguarded]
class Service extends Model
{
    /** @return HasMany<ServicePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ServicePhoto::class)->orderBy('id');
    }
}
