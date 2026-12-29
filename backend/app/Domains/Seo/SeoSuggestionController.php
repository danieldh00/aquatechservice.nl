<?php

namespace App\Domains\Seo;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A proposal of AI for the tips of one page, only when the user asks for it. */
final class SeoSuggestionController
{
    public const string PATH = SeoController::PATH.'/voorstel';

    public function __invoke(Request $request, SeoSuggester $suggester, string $key): JsonResponse
    {
        try {
            return response()->json(['suggestion' => $suggester->suggest($key, $request->boolean('again'))]);
        } catch (AiFailed $failed) {
            return response()->json(['error' => $failed->getMessage()]);
        }
    }
}
