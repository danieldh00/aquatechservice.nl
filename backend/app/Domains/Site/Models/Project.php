<?php

namespace App\Domains\Site\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Unguarded]
class Project extends Model
{
    /** @return HasMany<ProjectPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ProjectPhoto::class)->orderBy('id');
    }
}
