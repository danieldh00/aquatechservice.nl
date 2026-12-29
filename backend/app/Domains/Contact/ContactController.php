<?php

namespace App\Domains\Contact;

use App\Domains\Site\DatabasePages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

use function Illuminate\Support\defer;

/** Receives the contact and the quote form, at the address of the old site. Those pages come from the cache, so no session. */
final class ContactController
{
    /** In ten minutes from one address. */
    private const int MAX_PER_VISITOR = 5;

    /** In an hour for the whole site: the copy goes to an address that anyone can fill in. */
    private const int MAX_TOTAL = 60;

    public function __invoke(Request $request, ContactMails $mails): JsonResponse|RedirectResponse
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
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,heic,heif', 'max:10240'],
            'message' => ['required', 'string', 'max:10000'],
        ], attributes: [
            'first_name' => 'voornaam',
            'last_name' => 'achternaam',
            'phone' => 'telefoon',
            'address' => 'adres',
            'photo' => 'foto',
            'message' => 'uw bericht',
        ]);
        if ($validator->fails()) {
            return $this->refuse($request, $validator->errors()->toArray(), 422);
        }
        foreach (["contact:{$request->ip()}" => [self::MAX_PER_VISITOR, 600], 'contact' => [self::MAX_TOTAL, 3600]] as $key => [$most, $seconds]) {
            if (! RateLimiter::attempt($key, $most, static fn (): bool => true, $seconds)) {
                return $this->refuse($request, ['form' => ['Het formulier is te vaak verstuurd. Probeer het later opnieuw of bel ons.']], 429);
            }
        }

        $photo = $request->file('photo');
        $sent = ContactRequest::query()->create([
            'first_name' => $request->string('first_name')->toString(),
            'last_name' => $request->string('last_name')->toString(),
            'email' => $request->string('email')->toString(),
            'phone' => $request->input('phone'),
            'address' => $request->input('address'),
            'message' => $request->string('message')->toString(),
            'photo' => $photo instanceof UploadedFile ? $photo->store('contact', 'local') : null,
        ]);
        // After the answer: the visitor does not wait for Microsoft, and the request is safe when mailing fails.
        defer(static fn (): bool => $mails->send($sent));

        return $this->answer($request, $thanks);
    }

    private function answer(Request $request, string $path): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['redirect' => $path]) : redirect($path);
    }

    /** @param  array<mixed>  $errors */
    private function refuse(Request $request, array $errors, int $status): JsonResponse|RedirectResponse
    {
        // Without JavaScript the browser has checked the required fields; there is no session to keep the rest in.
        return $request->expectsJson() ? response()->json(['errors' => $errors], $status) : redirect('/contact');
    }
}
