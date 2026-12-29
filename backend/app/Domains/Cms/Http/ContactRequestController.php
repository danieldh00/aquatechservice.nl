<?php

namespace App\Domains\Cms\Http;

use App\Domains\Contact\ContactMails;
use App\Domains\Contact\ContactRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What the CMS can do with a sent form besides the usual list and form. */
final class ContactRequestController
{
    public function photo(int $id): StreamedResponse
    {
        // The archive shows it too.
        $path = ContactRequest::withTrashed()->findOrFail($id)->photo;
        $disk = Storage::disk('local');
        if ($path === null || ! $disk->exists($path)) {
            abort(404);
        }

        // From a stranger: the browser may show it as an image and nothing else.
        return $disk->response($path, headers: [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function mail(int $id, ContactMails $mails): RedirectResponse
    {
        $request = ContactRequest::query()->findOrFail($id);
        if ($request->mail_due_at !== null) {
            // So that the background does not send it at the same time.
            $request->update(['mail_due_at' => now()->addMinutes(5)]);
        }

        return $mails->send($request)
            ? back()->with('status', 'De mail is verstuurd.')
            : back()->withErrors(['session' => "De mail is niet verstuurd. {$request->mail_error}"]);
    }
}
