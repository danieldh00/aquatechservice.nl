<?php

namespace App\Domains\Builder\Http;

use App\Domains\Builder\Blocks;
use App\Domains\Builder\BuilderRefused;
use App\Domains\Builder\BuiltPage;
use App\Domains\Builder\ImageLibrary;
use App\Domains\Builder\Layouts;
use App\Domains\Builder\PageLayout;
use App\Domains\Builder\StartBlocks;
use App\Domains\Cms\Http\PagePreview;
use App\Domains\Cms\Images;
use App\Domains\Cms\Resources\Pages;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use App\Domains\Site\SiteLists;
use App\Support\SiteStyles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** The page builder: its screen, saving and publishing, uploading an image, and the draft as visitors would get it. */
final readonly class BuilderController
{
    /** Under /page/, where the web server lets long texts and images through. */
    public const string PATH = '/page/bouwer';

    /** For every editor of the admin. */
    public const string UPLOAD = self::PATH.'/foto';

    /** Of one request, in bytes: the largest page, with room for how JSON writes it. */
    private const int MAX_BODY = 2_500_000;

    public function __construct(private DatabasePages $site, private ImageLibrary $images) {}

    public static function path(int $id): string
    {
        return self::PATH."/{$id}";
    }

    public function show(int $id): Response
    {
        $page = $this->page($id);
        $address = $this->address($page);

        return Inertia::render('PageBuilder', [
            'name' => $page->name,
            'title' => $page->title ?? $page->name,
            'address' => $address,
            'path' => self::path($id),
            'uploadPath' => self::UPLOAD,
            'formPath' => (new Pages)->editPath($id),
            'indexPath' => (new Pages)->indexPath(),
            'isDraft' => $page->is_draft,
            'state' => $this->state($page, Layouts::of($id), true),
            'pages' => $this->pages($page),
            'images' => $this->images->paths(),
            'lists' => [
                'services' => SiteLists::services(),
                'projects' => SiteLists::projects(),
                'reviews' => SiteLists::reviews(),
                'steps' => SiteLists::steps(),
                'locations' => SiteLists::locations(),
            ],
            'footer' => $this->site->of($page)->footer,
            'styles' => SiteStyles::urls(),
        ]);
    }

    /** What is stored now, for an editor who wants the version of somebody else. */
    public function current(int $id): JsonResponse
    {
        $page = $this->page($id);

        return new JsonResponse($this->state($page, Layouts::of($id), true));
    }

    public function save(Request $request, int $id): JsonResponse
    {
        if (strlen($request->getContent()) > self::MAX_BODY) {
            throw BuilderRefused::tooLarge();
        }
        $blocks = $request->json('blocks');
        if (! is_array($blocks)) {
            throw new BuilderRefused('wrong', 'De pagina kwam niet goed over. Probeer het nog eens.');
        }
        $page = $this->page($id);

        return new JsonResponse($this->state($page, Layouts::saveDraft($page, $blocks, $this->seen($request), $this->user())));
    }

    public function publish(Request $request, int $id): JsonResponse
    {
        $page = $this->page($id);

        return new JsonResponse($this->state($page, Layouts::publish($page, $this->seen($request), $this->user())));
    }

    public function discard(Request $request, int $id): JsonResponse
    {
        $page = $this->page($id);

        return new JsonResponse($this->state($page, Layouts::discard($page, $this->seen($request)), true));
    }

    public function revert(Request $request, int $id): JsonResponse
    {
        $page = $this->page($id);

        return new JsonResponse($this->state($page, Layouts::revert($page, $this->seen($request), $this->user()), true));
    }

    public function off(Request $request, int $id): JsonResponse
    {
        $page = $this->page($id);

        return new JsonResponse($this->state($page, Layouts::off($page, $this->seen($request), $this->user())));
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', ...Images::rules()]], attributes: ['photo' => 'foto']);
        $file = $request->file('photo');
        abort_unless($file instanceof UploadedFile, 422);

        return new JsonResponse(['path' => Images::store($file)]);
    }

    /** The draft as visitors would get it, only for who is signed in. */
    public function preview(Request $request, int $id): Response
    {
        $page = $this->page($id);
        $layout = Layouts::of($id);
        $built = BuiltPage::make($this->site->of($page), $layout->draft ?? $layout->published ?? StartBlocks::of($page));

        return PagePreview::render($built, $request);
    }

    /** @return array<string, mixed> */
    private function state(Page $page, ?PageLayout $layout, bool $withBlocks = false): array
    {
        return [
            'version' => $layout?->version,
            'live' => $layout->live ?? false,
            'hasDraft' => $layout?->draft !== null,
            'isPublished' => $layout?->published !== null,
            'canRevert' => $layout?->previous !== null,
            'publishedAt' => $layout?->published_at?->toIso8601String(),
            ...($withBlocks ? ['blocks' => $layout === null ? StartBlocks::of($page) : Blocks::clean($layout->draft ?? $layout->published ?? [])] : []),
        ];
    }

    /** The version that the editor started from; false when it says nothing about that, to overwrite. */
    private function seen(Request $request): int|false|null
    {
        $seen = $request->json('seen', false);

        return is_int($seen) || $seen === null ? $seen : false;
    }

    private function user(): int
    {
        $id = Auth::id();

        return is_int($id) ? $id : 0;
    }

    /** Rows without a page of their own, such as the proof for Google, cannot be built. */
    private function page(int $id): Page
    {
        $page = Page::withDrafts()->findOrFail($id);
        abort_unless(self::canBuild($page), 404);

        return $page;
    }

    public static function canBuild(Page $page): bool
    {
        return in_array($page->name, DatabasePages::FIXED, true) || str_starts_with($page->name, Page::LOCATION);
    }

    /** Without a slash in front, as DatabasePages wants it. */
    private function address(Page $page): string
    {
        $fixed = array_search($page->name, DatabasePages::FIXED, true);

        return is_string($fixed) ? $fixed : ltrim(LocationAddress::of($page->name), '/');
    }

    /** @return list<array{id: int, name: string, address: string}> Every page that can be built, to go there or to link to: nothing can link to a draft. */
    private function pages(Page $current): array
    {
        return array_values(Page::withDrafts()->where(static fn (Builder $query): Builder => $query->where('is_draft', false)->orWhere('id', $current->id))
            ->orderBy('id')->get(['id', 'name', 'title'])->filter(self::canBuild(...))
            ->map(fn (Page $page): array => [
                'id' => $page->id,
                'name' => $page->name === Page::HOME ? 'Home' : ($page->title ?? $page->name),
                'address' => '/'.$this->address($page),
            ])->all());
    }
}
