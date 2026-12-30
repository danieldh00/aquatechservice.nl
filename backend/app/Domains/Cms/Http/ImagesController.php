<?php

namespace App\Domains\Cms\Http;

use App\Domains\Builder\Blocks;
use App\Domains\Builder\Http\BuilderController;
use App\Domains\Builder\ImageLibrary;
use App\Domains\Builder\Layouts;
use App\Domains\Cms\Images;
use App\Domains\Cms\Resources\Field;
use App\Domains\Cms\Resources\Pages;
use App\Domains\Cms\Resources\Projects;
use App\Domains\Cms\Resources\ServicePhotos;
use App\Domains\Cms\Resources\Services;
use App\Domains\Cms\TextPhotos;
use App\Domains\Seo\ContentPages;
use App\Domains\Seo\SiteFiles;
use App\Domains\Site\Models\Page;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * All photos of the site, with the pages where a visitor sees them, also inside a text. Here the ones in a text get their alt text.
 *
 * @phpstan-type Place array{key: string, label: string, editPath: string, places: list<string>, alt: string|null, noAlt: bool, destroyPath: string|null}
 */
final readonly class ImagesController
{
    /** As in the old CMS. */
    public const string PATH = '/project/cms/images';

    /** As in the page builder, see Html. */
    private const int MAX_ALT = 300;

    public function __construct(private ContentPages $content, private ImageLibrary $library, private SiteFiles $files) {}

    public function index(): Response
    {
        $places = $this->places();
        $paths = array_values(array_unique([...array_keys($places), ...$this->library->paths()]));

        return Inertia::render('ImagesPage', [
            'photos' => array_map(fn (string $path): array => [
                'path' => $path,
                'url' => Images::url($path),
                'size' => $this->files->size("storage/{$path}"),
                'pages' => array_values($places[$path] ?? []),
            ], $paths),
            'createPath' => (new ServicePhotos)->createPath(),
            'altPath' => self::PATH.'/alt',
        ]);
    }

    /** What the editor of a text can choose from, and where it sends a new photo. */
    public function paths(): JsonResponse
    {
        return new JsonResponse(['images' => $this->library->paths(), 'uploadPath' => BuilderController::UPLOAD]);
    }

    /** Saves the alt text of a photo for all texts of one page. */
    public function describe(Request $request): RedirectResponse
    {
        $request->validate([
            'key' => ['required', 'string', 'regex:/^(pages|services|projects):[0-9]{1,9}$/D'],
            'path' => ['required', 'string', 'regex:'.Blocks::IMAGE],
            'alt' => ['nullable', 'string', 'max:'.self::MAX_ALT],
        ], attributes: ['alt' => 'alt-tekst']);
        [$kind, $id] = explode(':', $request->string('key')->toString());
        $resource = match ($kind) {
            'pages' => new Pages,
            'services' => new Services,
            default => new Projects,
        };
        $path = $request->string('path')->toString();
        $alt = Str::squish($request->string('alt')->toString());

        DB::transaction(static function () use ($resource, $id, $path, $alt): void {
            $item = $resource->query()->lockForUpdate()->findOrFail((int) $id);
            $fields = array_filter($resource->fields(), static fn (Field $field): bool => $field->type === 'html');
            self::change($item, array_column($fields, 'name'), $path, $alt);
            if ($item instanceof Page) {
                Layouts::describePhoto($item, $path, $alt);
            }
            if ($item instanceof Project) {
                $item->photos()->lockForUpdate()->get()->each(static fn (ProjectPhoto $photo) => self::change($photo, ['text'], $path, $alt));
            }
        });

        return back()->with('status', 'De alt-tekst is opgeslagen.');
    }

    /** @param  list<string>  $fields */
    private static function change(Model $item, array $fields, string $path, string $alt): void
    {
        foreach ($fields as $field) {
            $text = $item->getAttribute($field);
            if (is_string($text)) {
                $item->setAttribute($field, TextPhotos::describe($text, $path, $alt));
            }
        }
        // Also saving nothing clears the kept pages.
        if ($item->isDirty()) {
            $item->save();
        }
    }

    /** @return array<string, array<string, Place>> By the path of the photo and the key of the page */
    private function places(): array
    {
        $places = [];
        $add = static function (string $path, string $key, string $label, string $editPath, string $place, ?string $alt) use (&$places): void {
            $known = $places[$path][$key] ?? ['key' => $key, 'label' => $label, 'editPath' => $editPath, 'places' => [], 'alt' => null, 'noAlt' => false, 'destroyPath' => null];
            $known['places'] = array_values(array_unique([...$known['places'], $place]));
            if ($alt !== null) {
                $known['alt'] = ($known['alt'] ?? '') === '' ? $alt : $known['alt'];
                $known['noAlt'] = $known['noAlt'] || $alt === '';
            }
            $places[$path][$key] = $known;
        };
        foreach ($this->content->all() as $page) {
            foreach ($page->texts as ['place' => $place, 'html' => $html]) {
                foreach (TextPhotos::in($html) as ['path' => $path, 'alt' => $alt]) {
                    $add($path, $page->key, $page->label, $page->editPath, $place, $alt);
                }
            }
            foreach ($page->images as ['place' => $place, 'path' => $path]) {
                $add($path, $page->key, $page->label, $page->editPath, $place, null);
            }
        }
        // The photos of a service have no other screen where they can go away.
        $resource = new ServicePhotos;
        foreach ($resource->query()->orderBy('id')->get() as $photo) {
            $key = "services:{$photo->service_id}";
            if (isset($places[$photo->image][$key])) {
                $places[$photo->image][$key]['destroyPath'] = $resource->destroyPath($photo->id);
            }
        }

        return $places;
    }
}
