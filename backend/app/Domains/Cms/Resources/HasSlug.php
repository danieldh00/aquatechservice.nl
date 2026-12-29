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
            if (is_string($value) && $this->slugTaken($value, $item)) {
                $fail('Deze URL is al in gebruik.');
            }
        }]];
    }

    /** Whether another item on the site has this address. */
    public function slugTaken(string $slug, ?Model $item): bool
    {
        // The site ignores capitals and accents in an address, so they do not make it another one.
        return $this->query()
            ->whereRaw('lower(unaccent(slug)) = lower(unaccent(?))', [$slug])
            ->when($item, static fn ($query, Model $item) => $query->whereKeyNot($item->getKey()))
            ->exists();
    }
}
