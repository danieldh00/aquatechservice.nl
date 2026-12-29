<?php

namespace App\Domains\Site\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Unguarded]
class Service extends Model
{
    use SoftDeletes;

    /** @return HasMany<ServicePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ServicePhoto::class)->orderBy('id');
    }
}
