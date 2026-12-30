<?php

namespace App\Domains\Statistics;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The browser tells here that somebody clicked on the phone number or on WhatsApp (frontend/src/site/count-contact.ts). */
final readonly class ContactClickController
{
    /** Without the word click: ad blockers stop such addresses. */
    public const string PATH = '/contactwijze';

    /** In a minute from one visitor. */
    private const int MAX_PER_VISITOR = 10;

    public function __construct(private Visitors $visitors) {}

    public function __invoke(Request $request): Response
    {
        if ($this->visitors->counts($request, 'contact-click', self::MAX_PER_VISITOR)) {
            $way = ContactWay::tryFrom($request->string('event')->toString());
            if ($way !== null) {
                ContactClick::add($way);
            }
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
