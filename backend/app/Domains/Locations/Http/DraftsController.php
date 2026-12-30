<?php

namespace App\Domains\Locations\Http;

use App\Domains\Cms\Http\PagePreview;
use App\Domains\Cms\Http\Pager;
use App\Domains\Cms\Resources\Pages;
use App\Domains\Locations\LocationCopies;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The pages that visitors do not see yet: look at them, put them online or delete them, one or many at once. */
final class DraftsController
{
    public const string PATH = '/page/concepten';

    public const string PUBLISH = self::PATH.'/online';

    public const string DISCARD = self::PATH.'/verwijderen';

    public static function previewPath(int $id): string
    {
        return self::PATH."/{$id}/voorbeeld";
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $pages = Page::withDrafts()->where('is_draft', true)->orderByDesc('id')->paginate(LocationCopies::MAX_PLACES, ['id', 'name', 'title', 'created_at']);
        $resource = new Pages;

        return Pager::lastPage($request, $pages) ?? Inertia::render('DraftPages', [
            'path' => self::PATH,
            'publishPath' => self::PUBLISH,
            'discardPath' => self::DISCARD,
            'indexPath' => $resource->indexPath(),
            // What was made just now is ticked already.
            'made' => $request->session()->get('made', []),
            'rows' => array_map(static fn (Page $page): array => [
                'id' => $page->id,
                'cells' => [
                    'name' => $page->title ?? $page->shownName(),
                    'address' => LocationAddress::of($page->name),
                    'made' => $page->created_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i'),
                ],
                'editPath' => $resource->editPath($page->id),
                'previewPath' => self::previewPath($page->id),
                'destroyPath' => null,
            ], array_values($pages->items())),
            'pages' => Pager::props($pages),
        ]);
    }

    public function preview(Request $request, DatabasePages $site, int $id): Response
    {
        return PagePreview::render($site->of(Page::withDrafts()->where('is_draft', true)->findOrFail($id)), $request);
    }

    public function publish(Request $request): RedirectResponse
    {
        ['online' => $online, 'refused' => $refused] = LocationCopies::publish($this->ids($request));
        $answer = back()->with('status', match ($online) {
            0 => 'Er is niets online gezet.',
            1 => '1 pagina staat online.',
            default => "{$online} pagina's staan online.",
        });

        return $refused === [] ? $answer : $answer->withErrors([
            'ids' => 'Niet online gezet, want op dit adres staat al een pagina: '.implode(', ', $refused).'.',
        ]);
    }

    public function discard(Request $request): RedirectResponse
    {
        $count = LocationCopies::discard($this->ids($request));

        return back()->with('status', match ($count) {
            0 => 'Er is niets verwijderd.',
            1 => '1 concept staat nu in het archief.',
            default => "{$count} concepten staan nu in het archief.",
        });
    }

    /** @return array<mixed> */
    private function ids(Request $request): array
    {
        $request->validate([
            'ids' => ['required', 'array', 'max:'.LocationCopies::MAX_PLACES],
            'ids.*' => ['integer', 'between:1,999999999'],
        ]);

        return $request->array('ids');
    }
}
