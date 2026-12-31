<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Images;
use App\Domains\Cms\NoPastedPhoto;
use App\Domains\Cms\Resources\Field;
use App\Domains\Cms\Resources\Resource;
use App\Domains\SearchConsole\PageSearches;
use App\Domains\Seo\SeoSuggester;
use App\Domains\Seo\SeoTips;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/** The list, the form, saving and deleting for every Resource. Its class comes from the route. */
final readonly class ResourceController
{
    public function __construct(private SeoTips $tips, private SeoSuggester $suggester, private PageSearches $searches) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $resource = $this->resource($request);
        $search = trim($request->string('zoek')->toString());
        $filter = $resource->filter();
        $chosen = $filter === null ? 0 : $request->integer($filter['name']);

        $query = $resource->query();
        if ($search !== '' && $resource->searchIn() !== []) {
            // % and _ are ordinary characters for someone who searches.
            $query->whereAny($resource->searchIn(), 'ilike', '%'.addcslashes($search, '%_\\').'%');
        }
        if ($filter !== null && isset($filter['options'][$chosen])) {
            $query->where($filter['name'], $chosen);
        }
        $resource->sort($query);
        $items = $query->paginate($resource->perPage())->withQueryString();

        return Pager::lastPage($request, $items) ?? Inertia::render('ResourceIndex', [
            'title' => $resource->plural(),
            'singular' => $resource->singular(),
            'path' => $resource->indexPath(),
            'createPath' => $resource->createPath(),
            'actions' => $resource->actions(),
            'bulkDestroy' => $resource->bulkDestroy(),
            'search' => $resource->searchIn() === [] ? null : $search,
            'filter' => $filter === null ? null : [
                'name' => $filter['name'],
                'value' => $chosen === 0 ? '' : (string) $chosen,
                'options' => [
                    ['value' => '', 'label' => $filter['label']],
                    ...array_map(
                        static fn (int $id, string $label): array => ['value' => (string) $id, 'label' => $label],
                        array_keys($filter['options']),
                        array_values($filter['options']),
                    ),
                ],
            ],
            'columns' => array_map(
                static fn (string $key, string $label): array => ['key' => $key, 'label' => $label],
                array_keys($resource->columns()),
                array_values($resource->columns()),
            ),
            'rows' => array_map(fn (Model $item): array => [
                'id' => $this->id($item),
                'cells' => $resource->row($item),
                'editPath' => $resource->editPath($this->id($item)),
                'destroyPath' => $resource->destroyPath($this->id($item)),
            ], array_values($items->items())),
            'pages' => Pager::props($items),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($this->resource($request), null);
    }

    public function store(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $item = $resource->query()->getModel()->newInstance();
        $this->save($request, $resource, $item);

        return redirect($resource->editPath($this->id($item)) ?? $resource->indexPath())
            ->with('status', "{$resource->singular()} is opgeslagen.");
    }

    public function edit(Request $request, int $id): Response
    {
        $resource = $this->resource($request);

        return $this->form($resource, $resource->query()->findOrFail($id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $resource = $this->resource($request);
        $item = $resource->query()->findOrFail($id);
        abort_if($resource->updatePath($id) === null, 403);
        $this->save($request, $resource, $item);

        return back()->with('status', "{$resource->singular()} is opgeslagen.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $resource = $this->resource($request);
        $item = $resource->query()->findOrFail($id);
        abort_if($resource->destroyPath($id) === null, 403);
        $item->delete();

        return $this->toList($resource)->with('status', "{$resource->singular()} staat nu in het archief.");
    }

    public function destroyMany(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $words = $resource->bulkDestroy();
        abort_if($words === null, 403);
        $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer', 'between:1,999999999'],
        ]);
        // One by one, for the events of the model.
        $items = $resource->query()->whereKey($request->array('ids'))->get();
        $items->each(static fn (Model $item): ?bool => $item->delete());
        $count = $items->count();

        return $this->toList($resource)->with('status', $count.' '.($count === 1 ? $words['one'] : $words['many']).' naar het archief verplaatst.');
    }

    /** Back to the list, with the same search and page when that is where the request came from. */
    private function toList(Resource $resource): RedirectResponse
    {
        return url()->previousPath() === $resource->indexPath() ? back() : redirect($resource->indexPath());
    }

    private function form(Resource $resource, ?Model $item): Response
    {
        return Inertia::render('ResourceForm', [
            'title' => $resource->singular().($item === null ? ' toevoegen' : ' bewerken'),
            'singular' => $resource->singular(),
            'plural' => $resource->plural(),
            'indexPath' => $resource->indexPath(),
            'savePath' => $item === null ? $resource->storePath() : $resource->updatePath($this->id($item)),
            'destroyPath' => $item === null ? null : $resource->destroyPath($this->id($item)),
            'isNew' => $item === null,
            'fields' => array_map(function (Field $field) use ($resource, $item): array {
                $value = $item === null ? null : $resource->shown($field, $item);
                $value = is_scalar($value) ? (string) $value : null;

                return [
                    ...$field->toArray(),
                    'value' => match ($field->type) {
                        'image' => Images::url($value),
                        'password' => '',
                        default => $value ?? '',
                    },
                    'locked' => $item !== null && $resource->locked($field, $item),
                ];
            }, $resource->fields()),
            // Measured again after every save, because that clears the cache.
            'seoTips' => $item === null ? null : $this->tips->for($item),
            'seoAi' => $item === null ? null : $this->suggester->offer($item),
            // After the form itself: Google can take a few seconds.
            'searches' => $item === null || ! $this->searches->isFor($item) ? null : Inertia::defer(fn (): ?array => $this->searches->card($item)),
            ...($item === null ? [] : $resource->extraProps($item)),
        ]);
    }

    private function save(Request $request, Resource $resource, Model $item): void
    {
        $fields = array_filter($resource->fields(), static fn (Field $field): bool => ! $item->exists || ! $resource->locked($field, $item));
        $extra = $resource->extraRules($request, $item->exists ? $item : null);
        $rules = [];
        $labels = [];
        foreach ($fields as $field) {
            // An image that is there already may stay: then no new file comes along.
            $required = $field->required && ! ($field->type === 'image' && $item->exists);
            $current = $item->getAttribute($field->name);
            $more = match ($field->type) {
                'select' => ['in:'.implode(',', array_keys($field->options))],
                'html' => [new NoPastedPhoto(is_string($current) ? $current : null)],
                default => [],
            };
            $rules[$field->name] = [$required ? 'required' : 'nullable', ...$field->rules, ...$more, ...($extra[$field->name] ?? [])];
            $labels[$field->name] = $field->label;
        }
        $request->validate($rules, attributes: $labels);
        $resource->confirm($request);

        foreach ($fields as $field) {
            if ($field->type === 'image') {
                $file = $request->file($field->name);
                if ($file instanceof UploadedFile) {
                    $item->setAttribute($field->name, Images::store($file));
                }

                continue;
            }
            if (! $field->saved || ($field->type === 'password' && ! $request->filled($field->name))) {
                continue;
            }
            $item->setAttribute($field->name, $request->input($field->name));
        }
        $item->save();
    }

    private function id(Model $item): int
    {
        $id = $item->getKey();

        return is_int($id) ? $id : 0;
    }

    private function resource(Request $request): Resource
    {
        $class = $request->route('resource');
        foreach (Resource::all() as $resource) {
            if ($resource::class === $class) {
                return $resource;
            }
        }
        abort(404);
    }
}
