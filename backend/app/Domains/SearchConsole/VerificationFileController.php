<?php

namespace App\Domains\SearchConsole;

use App\Domains\Settings\Settings;
use Illuminate\Http\Response;

/** The file that Google reads to see that the account of Search Console belongs to this site. */
final readonly class VerificationFileController
{
    public function __construct(private Settings $settings) {}

    public function __invoke(string $file): Response
    {
        abort_if($file !== $this->settings->get(Settings::SEARCH_FILE), 404);

        return response("google-site-verification: {$file}", headers: ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
