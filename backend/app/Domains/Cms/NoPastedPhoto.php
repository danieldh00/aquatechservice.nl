<?php

namespace App\Domains\Cms;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A photo inside a text is a part of the page itself: every visit loads all of it again, and it keeps the place where it was made
 * (PhotoMetadata). The editor uploads a pasted photo, so this stops what gets past it. One that is in the text already may stay.
 */
final readonly class NoPastedPhoto implements ValidationRule
{
    public function __construct(private ?string $current) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // The editor writes the same photo with other spaces.
        $squeeze = static fn (string $html): string => (string) preg_replace('/\s++/', '', $html);
        $current = $squeeze($this->current ?? '');
        preg_match_all('~data:image/[^"\'>)]++~i', $squeeze(is_string($value) ? $value : ''), $photos);
        foreach ($photos[0] as $photo) {
            if (! str_contains($current, $photo)) {
                $fail('Er staat een geplakte foto in de tekst. Haal hem weg en voeg hem toe met de knop Afbeelding.');

                return;
            }
        }
    }
}
