<?php

namespace App\Domains\Seo;

use App\Domains\Site\Models\Page;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** All tips of the site, grouped by what is wrong, with the most important group first. */
final class SeoController
{
    public const string PATH = '/seo-tips';

    public function __invoke(SeoTips $tips): Response
    {
        $report = $tips->all();
        $groups = [];
        foreach (Check::cases() as $check) {
            $pages = [];
            foreach ($report as $page) {
                $found = array_values(array_filter($page['tips'], static fn (array $tip): bool => $tip['check'] === $check->value));
                if ($found !== []) {
                    $pages[] = ['label' => $page['label'], 'path' => $page['path'], 'editPath' => $page['editPath'], 'tips' => $found,
                        'choice' => $check === Check::NoLinks ? ['id' => (int) Str::after($page['key'], ':'), 'canShow' => $page['ownAddress'] !== null] : null];
                }
            }
            if ($pages !== []) {
                $groups[] = [...SeoTips::describe($check), 'pages' => $pages];
            }
        }

        return Inertia::render('SeoPage', [
            'groups' => $groups,
            'choicePath' => SitemapChoiceController::PATH,
            'chosen' => Page::query()->whereNotNull('on_sitemap')->orderBy('id')->get(['id', 'name', 'on_sitemap'])
                ->map(static fn (Page $page): array => ['id' => $page->id, 'label' => $page->shownName(), 'shown' => $page->on_sitemap]),
            'total' => count($report),
            'withoutTips' => count(array_filter($report, static fn (array $page): bool => $page['tips'] === [])),
        ]);
    }
}
