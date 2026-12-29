<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Images;
use App\Domains\Cms\Resources\ContactRequests;
use App\Domains\Contact\ContactRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Takes over the requests of the old CMS. The browser reads the file with all of them and sends them here one by one, so
 * the file itself never comes to the server. Nothing is mailed.
 */
final class ContactImportController
{
    public function show(): Response
    {
        return Inertia::render('ContactImportPage', [
            'path' => ContactRequests::IMPORT,
            'indexPath' => (new ContactRequests)->indexPath(),
            'known' => ContactRequest::query()->whereNotNull('old_id')->pluck('old_id'),
            'deleted' => DB::table(ContactRequest::DELETED_OLD)->pluck('old_id')
                ->merge(ContactRequest::onlyTrashed()->whereNotNull('old_id')->pluck('old_id')),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'old_id' => ['required', 'integer', 'between:1,2000000000'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:20000'],
            'photo' => ['nullable', ...Images::rules()],
            'sent_at' => ['nullable', 'date', 'before_or_equal:now'],
        ], attributes: [
            'old_id' => 'nummer', 'first_name' => 'voornaam', 'last_name' => 'achternaam', 'email' => 'e-mailadres',
            'phone' => 'telefoon', 'address' => 'adres', 'message' => 'bericht', 'photo' => 'foto', 'sent_at' => 'datum',
        ]);
        $oldId = $request->integer('old_id');
        if (ContactRequest::withTrashed()->where('old_id', $oldId)->exists()
            || DB::table(ContactRequest::DELETED_OLD)->where('old_id', $oldId)->exists()) {
            return response()->json(['added' => false]);
        }

        $photo = $request->file('photo');
        $path = $photo instanceof UploadedFile ? $photo->store('contact', 'local') : null;
        abort_if($path === false, 500);
        $item = new ContactRequest([
            'old_id' => $oldId,
            'first_name' => $request->string('first_name')->toString(),
            'last_name' => $request->string('last_name')->toString(),
            'email' => $request->string('email')->toString(),
            'phone' => $request->input('phone'),
            'address' => $request->input('address'),
            'message' => $request->string('message')->toString(),
            'photo' => $path,
        ]);
        // The old CMS did not keep when a form was sent. Unknown stays unknown.
        $sentAt = $request->string('sent_at')->toString();
        $item->setCreatedAt($sentAt === '' ? null : Date::parse($sentAt)->utc());
        $item->setUpdatedAt(now());
        $item->timestamps = false;
        try {
            $item->save();
        } catch (UniqueConstraintViolationException) {
            // Another window was just ahead with the same one.
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            return response()->json(['added' => false]);
        }

        return response()->json(['added' => true]);
    }
}
