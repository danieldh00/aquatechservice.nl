<?php

namespace App\Domains\Contact;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Finds the street and town of a postcode and house number in the BAG, through the PDOK Locatieserver (free, no key), as
 * the Aquatech project does. The browser asks this server, never PDOK itself.
 */
final class AddressLookup
{
    private const string URL = 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free';

    private const int DAY = 86400;

    /** Seconds that "nothing found" is kept: a new building must not wait a day. */
    private const int EMPTY = 600;

    /** @return array{address: ?string, message: ?string} The address on one line, or why there is none. */
    public function find(string $postcode, string $number, string $suffix): array
    {
        $postcode = strtoupper((string) preg_replace('/\s+/', '', $postcode));
        // Many people type the addition with the number: "12a" or "12-2".
        $known = preg_match('/^\s*0*([1-9]\d{0,4})(?!\d)(.*)$/s', $number, $parts) === 1;
        if (! $known || preg_match('/^[1-9]\d{3}(?!SA|SD|SS)[A-Z]{2}$/D', $postcode) !== 1) {
            return $this->nothing('Vul een geldige postcode (1234 AB) en een huisnummer in.');
        }
        $number = $parts[1];
        $suffix = $this->suffix($parts[2].$suffix);

        $addresses = $this->addresses($postcode, $number);
        if ($addresses === null) {
            return $this->nothing('Het adres kan nu niet worden opgezocht. U kunt het formulier gewoon versturen.');
        }
        if ($addresses === []) {
            return $this->nothing('Geen adres gevonden. Controleer de postcode en het huisnummer, of vul het adres zelf in.');
        }
        if (! isset($addresses[$suffix])) {
            return $this->nothing($suffix === ''
                ? 'Bij dit huisnummer hoort een toevoeging, bijvoorbeeld A.'
                : 'Deze toevoeging is niet bekend bij dit huisnummer. Controleer de toevoeging, of vul het adres zelf in.');
        }
        [$street, $town] = $addresses[$suffix];

        return ['address' => "{$street} {$number}{$suffix}, ".substr($postcode, 0, 4).' '.substr($postcode, 4)." {$town}", 'message' => null];
    }

    /** @return array{address: null, message: string} */
    private function nothing(string $message): array
    {
        return ['address' => null, 'message' => $message];
    }

    /** Letter and addition together, in capitals, without spaces and dashes. */
    private function suffix(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    /** @return array<array-key, array{string, string}>|null Street and town per addition; null when PDOK does not answer. */
    private function addresses(string $postcode, string $number): ?array
    {
        $key = "address.{$postcode}.{$number}";
        $kept = Cache::get($key);
        if (is_array($kept)) {
            /** @var array<array-key, array{string, string}> $kept */
            return $kept;
        }

        // PDOK wants `fq` more than once, which http_build_query cannot do.
        $query = http_build_query(['q' => "{$postcode} {$number}", 'rows' => 100, 'fl' => 'straatnaam,huisletter,huisnummertoevoeging,woonplaatsnaam']);
        foreach (['type:adres', "postcode:{$postcode}", "huisnummer:{$number}"] as $filter) {
            $query .= '&fq='.rawurlencode($filter);
        }
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(4)->get(self::URL.'?'.$query);
        } catch (ConnectionException) {
            return null;
        }
        $found = $response->json('response.docs');
        if (! $response->successful() || ! is_array($found)) {
            return null;
        }

        $addresses = [];
        foreach ($found as $one) {
            $text = static fn (string $field): string => is_scalar($value = data_get($one, $field)) ? trim((string) $value) : '';
            if ($text('straatnaam') !== '' && $text('woonplaatsnaam') !== '') {
                $addresses[$this->suffix($text('huisletter').$text('huisnummertoevoeging'))] ??= [$text('straatnaam'), $text('woonplaatsnaam')];
            }
        }
        Cache::put($key, $addresses, $addresses === [] ? self::EMPTY : self::DAY);

        return $addresses;
    }
}
