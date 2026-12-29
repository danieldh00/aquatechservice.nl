<?php

namespace App\Domains\Cms\Resources;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** For items with an address of their own. */
trait HasSlug
{
    /** @return array<string, list<mixed>> */
    public function extraRules(Request $request, ?Model $item): array
    {
        return ['slug' => [function (string $attribute, mixed $value, Closure $fail) use ($item): void {
            // The site ignores capitals and accents in an address, so they do not make it another one.
            $taken = is_string($value) && $this->query()
                ->whereRaw('lower(unaccent(slug)) = lower(unaccent(?))', [$value])
                ->when($item, static fn ($query, Model $item) => $query->whereKeyNot($item->getKey()))
                ->exists();
            if ($taken) {
                $fail('Deze URL is al in gebruik.');
            }
        }]];
    }
}
