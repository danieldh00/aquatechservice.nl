<?php

use App\Domains\Cms\Http\ImageController;
use App\Domains\Contact\AddressController;
use App\Domains\Contact\ContactController;
use App\Domains\Monitor\LogController;
use App\Domains\SearchConsole\VerificationFileController;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\PageCache;
use App\Domains\Site\PageController;
use App\Domains\Site\SitemapController;
use App\Domains\Statistics\VisitController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\HealthController;
use Illuminate\Support\Facades\Route;

// The public addresses of the old site. They must not change: search engines and other sites link to them.
Route::get('/', PageController::class);
Route::get('/over-ons', PageController::class);
Route::get('/diensten', PageController::class);
Route::get('/projecten', PageController::class);
Route::get('/levering-producten', PageController::class);
Route::get('/contact', PageController::class);
Route::get('/offerte-aanvragen', PageController::class);
Route::get('/sitemap', PageController::class);
Route::get('/'.DatabasePages::THANKS, PageController::class);

// Redirects of the old site.
Route::redirect('/quotation', '/offerte-aanvragen');
Route::redirect('/levering/producten', '/levering-producten');

Route::get('/diensten/{slug}', PageController::class);
Route::get('/project/{slug}', PageController::class);
Route::get('/hvtberegening/{slug}', PageController::class);

Route::get('/sitemap.xml', SitemapController::class);

// Proof for Google that Search Console may show this site.
Route::get('/{file}', VerificationFileController::class)->where('file', 'google[\w-]+\.html')
    ->withoutMiddleware([PageCache::class, HandleInertiaRequests::class]);

// The contact and the quote form.
Route::post('/contact/vraag/indienen', ContactController::class)->withoutMiddleware([PageCache::class, HandleInertiaRequests::class]);
Route::get('/contact/adres', AddressController::class)->withoutMiddleware([PageCache::class, HandleInertiaRequests::class]);

// Counts a page that a browser shows, for the dashboard of the CMS.
Route::post(VisitController::PATH, VisitController::class)->withoutMiddleware([PageCache::class, HandleInertiaRequests::class]);

// For a monitor from outside.
Route::get(HealthController::PATH, HealthController::class)->withoutMiddleware([PageCache::class, HandleInertiaRequests::class]);
Route::get(LogController::PATH, LogController::class)->withoutMiddleware([PageCache::class, HandleInertiaRequests::class]);

// Images uploaded in the CMS; the web server serves the ones of the old site itself.
Route::get('/storage/images/{file}', ImageController::class)->where('file', '[\w.-]+\.(jpg|jpeg|png|webp|gif)')
    ->withoutMiddleware([PageCache::class, HandleInertiaRequests::class]);
