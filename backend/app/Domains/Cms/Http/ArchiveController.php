<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Archive;
use App\Domains\Cms\OwnerCheck;
use App\Domains\Cms\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What was deleted in the CMS: put it back, or delete it for good.
 *
 * @phpstan-import-type Item from Archive
 */
final readonly class ArchiveController
{
    public const string PATH = '/archief';

    public function __construct(private Archive $archive) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $search = trim($request->string('zoek')->toString());
        $kind = $request->string('soort')->toString();
        $labels = Archive::labels();
        $kind = isset($labels[$kind]) ? $kind : '';
        $items = $this->archive->page($search, $kind);

        return Pager::lastPage($request, $items) ?? Inertia::render('ArchivePage', [
            'path' => self::PATH,
            'search' => $search,
            'filter' => [
                'name' => 'soort',
                'value' => $kind,
                'options' => [
                    ['value' => '', 'label' => 'Alle soorten'],
                    ...array_map(
                        static fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                        array_keys($labels),
                        array_values($labels),
                    ),
                ],
            ],
            'rows' => array_map(fn (array $row): array => [
                'id' => $row['key'],
                'cells' => [
                    'kind' => $labels[$row['kind']],
                    'image' => $this->archive->image($row['item']),
                    'name' => $this->archive->name($row['item']),
                    'details' => $this->archive->details($row['item']),
                    'deleted' => $row['item']->deleted_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i'),
                ],
                'editPath' => null,
                'destroyPath' => null,
            ], array_values($items->items())),
            'pages' => Pager::props($items),
        ]);
    }

    public function restore(Request $request): RedirectResponse
    {
        [$count, $refused, $users] = DB::transaction(function () use ($request): array {
            $count = 0;
            $refused = [];
            $users = false;
            foreach ($this->items($request) as $item) {
                $obstacle = $this->archive->restore($item);
                if ($obstacle === null) {
                    $count++;
                    $users = $users || $item instanceof User;
                } else {
                    $refused[] = "{$this->archive->name($item)}: {$obstacle}";
                }
            }

            return [$count, $refused, $users];
        });
        $done = $this->words($count).' teruggezet.'
            .($users ? ' Een gebruiker kan pas weer inloggen met een nieuw wachtwoord: stel dat in onder Gebruikers.' : '');

        return $refused === []
            ? back()->with('status', $done)
            : back()->withErrors(['session' => ($count === 0 ? '' : "{$done} ").'Niet teruggezet: '.implode(' ', $refused)]);
    }

    public function destroy(Request $request, #[CurrentUser] User $user, OwnerCheck $owner): RedirectResponse
    {
        $this->validateItems($request);
        $owner->check($request, $user);
        $count = DB::transaction(function () use ($request): int {
            $items = $this->items($request);
            array_walk($items, fn ($item) => $this->archive->destroy($item));

            return count($items);
        });

        return back()->with('status', $this->words($count).' definitief verwijderd.');
    }

    /** @return array<string, Item> */
    private function items(Request $request): array
    {
        $this->validateItems($request);

        return $this->archive->find($request->array('items'), lock: true);
    }

    private function validateItems(Request $request): void
    {
        $request->validate([
            'items' => ['required', 'array', 'max:100'],
            'items.*' => ['string', 'max:30'],
        ]);
    }

    private function words(int $count): string
    {
        return $count.($count === 1 ? ' item' : ' items');
    }
}
