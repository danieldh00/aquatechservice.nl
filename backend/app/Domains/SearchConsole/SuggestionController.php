<?php

namespace App\Domains\SearchConsole;

use App\Domains\Seo\AiFailed;
use App\Domains\Seo\SeoSuggester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A proposal of AI for one page and what people searched for, only when the user asks for it. */
final class SuggestionController
{
    public const string PATH = FiguresController::PATH.'/voorstel';

    public function __invoke(Request $request, PageSearches $searches, SeoSuggester $suggester, string $key): JsonResponse
    {
        try {
            $found = $searches->forAi($key, $request->string('search')->toString());
            if ($found === []) {
                throw new AiFailed('Google noemt nog geen zoekopdrachten voor deze pagina.');
            }

            return response()->json(['suggestion' => $suggester->forSearches($key, $found, $request->boolean('again'))]);
        } catch (AiFailed|SearchConsoleFailed $failed) {
            return response()->json(['error' => $failed->getMessage()]);
        }
    }
}
