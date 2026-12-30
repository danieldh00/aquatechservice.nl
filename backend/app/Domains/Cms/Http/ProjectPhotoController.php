<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Images;
use App\Domains\Cms\NoPastedPhoto;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** The photos with a text on the page of a project. */
final class ProjectPhotoController
{
    public function store(Request $request, int $id): RedirectResponse
    {
        $project = Project::query()->findOrFail($id);
        $request->validate(['image' => ['required', ...Images::rules()], ...$this->textRules(null)], attributes: ['image' => 'Foto']);
        $file = $request->file('image');
        if ($file instanceof UploadedFile) {
            $project->photos()->create(['image' => Images::store($file), 'text' => $request->input('text')]);
        }

        return back()->with('status', 'De foto is toegevoegd.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $photo = ProjectPhoto::query()->findOrFail($id);
        $request->validate($this->textRules($photo->text));
        $photo->update(['text' => $request->input('text')]);

        return back()->with('status', 'De foto is bijgewerkt.');
    }

    public function destroy(int $id): RedirectResponse
    {
        ProjectPhoto::query()->findOrFail($id)->delete();

        return back()->with('status', 'De foto staat nu in het archief.');
    }

    /** @return array<string, list<mixed>> */
    private function textRules(?string $current): array
    {
        return ['text' => ['nullable', 'string', 'max:2000000', new NoPastedPhoto($current)]];
    }
}
