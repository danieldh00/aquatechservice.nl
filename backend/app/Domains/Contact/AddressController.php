<?php

namespace App\Domains\Contact;

use App\Support\VisitorNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** The address of a postcode and house number, for the contact form. Only a help: the form can always be sent without. */
final class AddressController
{
    /** In a minute from one visitor. */
    private const int MAX_PER_VISITOR = 30;

    /** In an hour for the whole site, so that nobody uses it to empty the BAG or to fill the cache. */
    private const int MAX_TOTAL = 600;

    public function __invoke(Request $request, AddressLookup $lookup): JsonResponse
    {
        $allowed = RateLimiter::attempt('address:'.VisitorNetwork::of($request), self::MAX_PER_VISITOR, static fn (): bool => true)
            && RateLimiter::attempt('address', self::MAX_TOTAL, static fn (): bool => true, 3600);
        if (! $allowed) {
            return response()->json(['address' => null, 'message' => 'Er is te vaak gezocht. U kunt het formulier gewoon versturen.'], 429);
        }

        return response()->json($lookup->find(...array_map(
            static fn (string $name): string => is_string($value = $request->query($name)) ? $value : '',
            ['postcode', 'house_number', 'suffix'],
        )))->header('Cache-Control', 'no-store');
    }
}
