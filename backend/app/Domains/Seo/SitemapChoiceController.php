<?php

namespace App\Domains\Seo;

use App\Domains\Site\DatabasePages;
use App\Domains\Site\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The answer to "Geen link naar deze pagina": put the page on the sitemap, leave it out, or take that answer back. */
final class SitemapChoiceController
{
    public const string PATH = SeoController::PATH.'/sitemap';

    private const array CHOICES = ['show' => true, 'ignore' => false, 'undo' => null];

    public function __invoke(Request $request, DatabasePages $site): RedirectResponse
    {
        $request->validate(['id' => ['required', 'integer', 'min:1', 'max:999999999'], 'choice' => ['required', 'string', 'in:show,ignore,undo']]);
        $choice = $request->string('choice')->toString();
        $page = Page::query()->findOrFail($request->integer('id'));
        if (! $site->needsChoice($page)) {
            throw ValidationException::withMessages(['id' => 'Deze pagina staat al vast op de site.']);
        }
        if ($choice === 'show' && $site->ownAddress($page) === null) {
            throw ValidationException::withMessages(['id' => 'Het adres van deze pagina toont een andere pagina, dus een link heeft geen zin.']);
        }
        $page->update(['on_sitemap' => self::CHOICES[$choice]]);

        return back()->with('status', match ($choice) {
            'show' => "\"{$page->shownName()}\" staat nu op de sitemap.",
            'ignore' => "De tip over \"{$page->shownName()}\" is weg. De pagina zelf is niet veranderd.",
            default => "De keuze voor \"{$page->shownName()}\" is ongedaan gemaakt.",
        });
    }
}
