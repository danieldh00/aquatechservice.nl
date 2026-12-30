<?php

namespace App\Domains\Locations\Http;

use App\Domains\Cms\Resources\Pages;
use App\Domains\Locations\LocationCopies;
use App\Domains\Locations\PlaceSwap;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Bulk aanmaken: choose an example and type the places, check the list, and then make the drafts. */
final class BulkPagesController
{
    public const string PATH = '/page/bulk';

    public function show(): Response
    {
        return $this->screen(null);
    }

    /** The list of step 2. It is only a look: store() checks everything again. */
    public function check(Request $request): Response
    {
        [$example, $old, $places] = $this->input($request);

        return $this->screen(LocationCopies::check($example, $old, $places));
    }

    public function preview(Request $request): JsonResponse
    {
        [$example, $old] = $this->example($request, ['new' => ['required', 'string', 'regex:'.LocationCopies::PLACE]]);

        return new JsonResponse(['texts' => LocationCopies::preview($example, $old, $request->string('new')->toString())]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$example, $old, $places] = $this->input($request);
        $userId = Auth::id();
        $made = LocationCopies::make($example, $old, $places, is_int($userId) ? $userId : 0);
        $count = count($made);

        return redirect(DraftsController::PATH)->with('made', $made)->with('status', match ($count) {
            0 => 'Er is niets aangemaakt: alle plaatsen hadden al een pagina.',
            1 => '1 pagina is als concept aangemaakt.',
            default => "{$count} pagina's zijn als concept aangemaakt.",
        });
    }

    /** @param  list<array{place: string, state: string, address: string}>|null  $rows */
    private function screen(?array $rows): Response
    {
        return Inertia::render('BulkPages', [
            'path' => self::PATH,
            'indexPath' => (new Pages)->indexPath(),
            'maxPlaces' => LocationCopies::MAX_PLACES,
            'examples' => array_values(LocationCopies::examples()->get(['id', 'name', 'title', 'title2', 'meta_title', 'is_draft'])
                ->map(static fn (Page $page): array => [
                    'value' => (string) $page->id,
                    'label' => ($page->title ?? $page->shownName()).' ('.LocationAddress::of($page->name).')'.($page->is_draft ? ', concept' : ''),
                    'place' => LocationCopies::guess($page),
                ])->all()),
            'rows' => $rows,
        ]);
    }

    /** @return array{Page, string, list<string>} */
    private function input(Request $request): array
    {
        [$example, $old] = $this->example($request, ['places' => ['required', 'string', 'max:20000']]);
        $places = array_values(array_filter(
            preg_split('/\R/', $request->string('places')->toString()) ?: [],
            static fn (string $line): bool => LocationCopies::place($line) !== '',
        ));
        $error = match (true) {
            $places === [] => 'Vul minstens één plaatsnaam in.',
            count($places) > LocationCopies::MAX_PLACES => 'Vul hoogstens '.LocationCopies::MAX_PLACES.' plaatsnamen tegelijk in.',
            LocationCopies::isTooMuch($example, count($places)) => 'De voorbeeldpagina is te groot voor zoveel kopieën tegelijk. Vul minder plaatsnamen in.',
            default => null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages(['places' => $error]);
        }

        return [$example, $old, $places];
    }

    /**
     * @param  array<string, list<string>>  $rules  For the other fields, so that all errors show at once
     * @return array{Page, string} The example, and its place name as it is written there
     */
    private function example(Request $request, array $rules): array
    {
        $request->validate([
            ...$rules,
            'example' => ['required', 'integer', 'between:1,999999999'],
            'place' => ['required', 'string', 'max:60'],
        ], attributes: ['example' => 'voorbeeldpagina', 'place' => 'te vervangen plaatsnaam', 'places' => 'nieuwe plaatsnamen']);
        $example = LocationCopies::examples()->whereKey($request->integer('example'))->first()
            ?? throw ValidationException::withMessages(['example' => 'Deze voorbeeldpagina bestaat niet meer.']);
        $old = LocationCopies::place($request->string('place')->toString());
        if (preg_match(LocationCopies::PLACE, $old) !== 1 || PlaceSwap::key($old) === '') {
            throw ValidationException::withMessages(['place' => 'Dit is geen plaatsnaam.']);
        }
        if ((new PlaceSwap($old, 'x'))->name($example->name) === null) {
            throw ValidationException::withMessages(['place' => 'Deze plaatsnaam staat niet in het webadres van de voorbeeldpagina.']);
        }

        return [$example, PlaceSwap::asWritten($old, "{$example->title} {$example->title2} {$example->meta_title}")];
    }
}
