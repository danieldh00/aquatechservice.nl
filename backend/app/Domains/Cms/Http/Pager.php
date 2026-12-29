<?php

namespace App\Domains\Cms\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** The pages of a list, for TablePager. */
final class Pager
{
    /**
     * @param  LengthAwarePaginator<int, covariant mixed>  $items
     * @return array{current: int, last: int, from: int, to: int, total: int}
     */
    public static function props(LengthAwarePaginator $items): array
    {
        return [
            'current' => $items->currentPage(),
            'last' => $items->lastPage(),
            'from' => $items->firstItem() ?? 0,
            'to' => $items->lastItem() ?? 0,
            'total' => $items->total(),
        ];
    }

    /**
     * To the last page when the asked one is gone, for example because everything on it was just deleted.
     *
     * @param  LengthAwarePaginator<int, covariant mixed>  $items
     */
    public static function lastPage(Request $request, LengthAwarePaginator $items): ?RedirectResponse
    {
        if ($items->currentPage() <= $items->lastPage()) {
            return null;
        }
        $request->session()->reflash();

        return redirect($items->url($items->lastPage()));
    }
}
