<?php

namespace App\Domains\Contact;

use App\Domains\Site\DatabasePages;
use App\Domains\Statistics\Source;
use App\Support\VisitorNetwork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

/** Receives the contact and the quote form, at the address of the old site. Those pages come from the cache, so no session. */
final class ContactController
{
    /** In ten minutes from one visitor. */
    private const int MAX_PER_VISITOR = 5;

    /** In an hour for the whole site. The photos have their own limit, because they stay on the disk. */
    private const int MAX_TOTAL = 300;

    private const int MAX_PHOTOS = 60;

    private const string NOT_CHECKED = 'Uw bericht is niet verstuurd: de controle tegen spam is niet gelukt. Probeer het nog eens of bel ons.';

    public function __invoke(Request $request, AddressLookup $lookup, Turnstile $turnstile): JsonResponse|RedirectResponse|Response
    {
        $thanks = '/'.DatabasePages::THANKS;
        // Nobody sees this field, so only a program fills it in. It gets the same answer as a person.
        if ($request->string('my_name')->toString() !== '') {
            return $this->answer($request, $thanks);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'postcode' => ['nullable', 'string', 'max:10'],
            'house_number' => ['nullable', 'string', 'max:10'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,heic,heif', 'max:10240'],
            'message' => ['required', 'string', 'max:10000'],
        ], attributes: [
            'first_name' => 'voornaam',
            'last_name' => 'achternaam',
            'phone' => 'telefoon',
            'address' => 'adres',
            'house_number' => 'huisnummer',
            'suffix' => 'toevoeging',
            'photo' => 'foto',
            'message' => 'uw bericht',
        ]);
        if ($validator->fails()) {
            return $this->refuse($request, $validator->errors()->toArray(), 422);
        }
        if (! $this->allows('contact:'.VisitorNetwork::of($request), self::MAX_PER_VISITOR, 600)) {
            return $this->tooMany($request);
        }
        // Before the limit of the whole site, so that programs cannot use that up for the visitors.
        if (! $turnstile->passes($request)) {
            // Turnstile needs JavaScript. Who has none must hear that the form did not arrive.
            return $request->expectsJson()
                ? $this->refuse($request, ['form' => [self::NOT_CHECKED]], 422)
                : response(self::NOT_CHECKED.' Dit formulier heeft JavaScript nodig.', 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (! $this->allows('contact', self::MAX_TOTAL, 3600)) {
            return $this->tooMany($request);
        }
        $photo = $request->file('photo');
        if ($photo !== null && ! $this->allows('contact-photo', self::MAX_PHOTOS, 3600)) {
            return $this->refuse($request, ['photo' => ['Op dit moment kan er geen foto mee. Verstuur het formulier zonder foto.']], 429);
        }

        $source = Source::fromRequest($request);
        $path = $photo instanceof UploadedFile ? $photo->store('contact', 'local') : null;
        $fields = [
            'first_name' => $request->string('first_name')->toString(),
            'last_name' => $request->string('last_name')->toString(),
            'email' => $request->string('email')->toString(),
            'phone' => $request->input('phone'),
            'address' => $this->address($request, $lookup),
            'message' => $request->string('message')->toString(),
            'photo' => $path,
            'source' => $source?->value,
            'campaign' => $source === Source::Ad ? $this->campaign($request) : null,
            // MailCommand mails it: the visitor does not wait for Microsoft, and the request is safe when mailing fails.
            'mail_due_at' => now(),
        ];
        try {
            ContactRequest::query()->create($fields);
        } catch (Throwable $failed) {
            // Nobody would find it any more.
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }
            throw $failed;
        }

        return $this->answer($request, $thanks);
    }

    private function allows(string $key, int $most, int $seconds): bool
    {
        return (bool) RateLimiter::attempt($key, $most, static fn (): bool => true, $seconds);
    }

    /** What the visitor typed as an address, or else the one of the postcode. Never a reason to refuse the form. */
    private function address(Request $request, AddressLookup $lookup): ?string
    {
        if ($request->filled('address')) {
            return $request->string('address')->toString();
        }
        $typed = array_map(static fn (string $name): string => $request->string($name)->toString(), ['postcode', 'house_number', 'suffix']);
        if ($typed[0] !== '' && $typed[1] !== '') {
            $found = $lookup->find(...$typed)['address'];
        }

        return $found ?? (implode(' ', array_filter($typed, static fn (string $part): bool => $part !== '')) ?: null);
    }

    /** From the address of the advertisement. Never a reason to refuse the form. */
    private function campaign(Request $request): ?string
    {
        $campaign = $request->string('campaign')->trim()->toString();

        return preg_match('/^[\pL\pN _.,:+|()-]{1,100}$/Du', $campaign) === 1 ? $campaign : null;
    }

    private function answer(Request $request, string $path): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['redirect' => $path]) : redirect($path);
    }

    private function tooMany(Request $request): JsonResponse|RedirectResponse
    {
        return $this->refuse($request, ['form' => ['Het formulier is te vaak verstuurd. Probeer het later opnieuw of bel ons.']], 429);
    }

    /** @param  array<mixed>  $errors */
    private function refuse(Request $request, array $errors, int $status): JsonResponse|RedirectResponse
    {
        // Without JavaScript the browser has checked the required fields; there is no session to keep the rest in.
        return $request->expectsJson() ? response()->json(['errors' => $errors], $status) : redirect('/contact');
    }
}
