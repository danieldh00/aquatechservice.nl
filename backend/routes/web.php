<?php

use App\Domains\Site\PageController;
use App\Domains\Site\SitemapController;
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

// Redirects of the old site. Before the slug routes, because they would match those too.
Route::permanentRedirect('/quotation', '/offerte-aanvragen');
Route::permanentRedirect('/levering/producten', '/levering-producten');
Route::redirect('/hvtberegening/&', '/');
Route::redirect('/hvtberegening/waterbron-laten-maken-&', '/');

Route::get('/diensten/{slug}', PageController::class);
Route::get('/project/{slug}', PageController::class);
Route::get('/hvtberegening/{slug}', PageController::class);

Route::get('/sitemap.xml', SitemapController::class);
