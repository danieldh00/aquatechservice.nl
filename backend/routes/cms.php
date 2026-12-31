<?php

use App\Domains\Builder\Http\BuilderController;
use App\Domains\Clarity\ConnectionController as ClarityConnectionController;
use App\Domains\Clarity\FiguresController as ClarityFiguresController;
use App\Domains\Cms\Http\AccountController;
use App\Domains\Cms\Http\ArchiveController;
use App\Domains\Cms\Http\ContactImportController;
use App\Domains\Cms\Http\ContactRequestController;
use App\Domains\Cms\Http\DashboardController;
use App\Domains\Cms\Http\GraphSetupController;
use App\Domains\Cms\Http\ImagesController;
use App\Domains\Cms\Http\LoginController;
use App\Domains\Cms\Http\MfaController;
use App\Domains\Cms\Http\MicrosoftLoginController;
use App\Domains\Cms\Http\ProjectPhotoController;
use App\Domains\Cms\Http\RequireMfa;
use App\Domains\Cms\Http\ResourceController;
use App\Domains\Cms\Http\SettingsController;
use App\Domains\Cms\Http\SitemapController;
use App\Domains\Cms\Http\UpdateController;
use App\Domains\Cms\MicrosoftLogin;
use App\Domains\Cms\Resources\ContactRequests;
use App\Domains\Cms\Resources\Resource;
use App\Domains\Contact\HubController;
use App\Domains\Contact\TurnstileController;
use App\Domains\Locations\Http\BulkPagesController;
use App\Domains\Locations\Http\DraftsController;
use App\Domains\Monitor\TokenController;
use App\Domains\SearchConsole\ConnectionController;
use App\Domains\SearchConsole\FiguresController;
use App\Domains\SearchConsole\SuggestionController;
use App\Domains\Seo\SeoController;
use App\Domains\Seo\SeoSuggestionController;
use App\Domains\Seo\SitemapChoiceController;
use App\Domains\Statistics\FiguresController as VisitFiguresController;
use Illuminate\Support\Facades\Route;

// The CMS, at the addresses of the old one. What was a plain link there but changed something is a DELETE or POST here.
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/login/code', [LoginController::class, 'showCode']);
    Route::post('/login/code', [LoginController::class, 'storeCode']);
    Route::get('/login/microsoft', [MicrosoftLoginController::class, 'start'])->middleware('throttle:30,10');
});
// For signing in, and for a user who links an account.
Route::get(MicrosoftLogin::CALLBACK, [MicrosoftLoginController::class, 'finish'])->middleware('throttle:30,10');

// What works without MFA: setting it up.
Route::middleware(['auth', RequireMfa::class.':setup'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy']);
    Route::get(AccountController::PATH, [AccountController::class, 'edit']);
    Route::post(AccountController::PATH, [AccountController::class, 'update']);
    Route::post(MfaController::PATH, [MfaController::class, 'start']);
    Route::delete(MfaController::PATH, [MfaController::class, 'cancel']);
    Route::post(MfaController::PATH.'/bevestigen', [MfaController::class, 'confirm']);
    Route::post(MfaController::PATH.'/codes', [MfaController::class, 'renewCodes']);
    Route::post(MicrosoftLoginController::LINK, [MicrosoftLoginController::class, 'link']);
    Route::delete(MicrosoftLoginController::LINK, [MicrosoftLoginController::class, 'unlink']);
});

Route::middleware(['auth', RequireMfa::class])->group(function (): void {
    Route::delete('/gebruikers/{id}/mfa', [MfaController::class, 'removeOfColleague'])->where('id', '[0-9]{1,9}');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/sessie', [LoginController::class, 'alive']);
    Route::get(VisitFiguresController::PATH, VisitFiguresController::class);
    Route::get(SettingsController::PATH, [SettingsController::class, 'contact']);
    Route::post(SettingsController::PATH, [SettingsController::class, 'saveContact']);
    Route::get(SettingsController::COMPANY, [SettingsController::class, 'company']);
    Route::post(SettingsController::COMPANY, [SettingsController::class, 'saveCompany']);
    Route::get(SettingsController::MEASURING, [SettingsController::class, 'measuring']);
    Route::post(SettingsController::MEASURING, [SettingsController::class, 'saveMeasuring']);
    Route::get(SettingsController::WORK_AREA, [SettingsController::class, 'workArea']);
    Route::post(SettingsController::WORK_AREA, [SettingsController::class, 'saveWorkArea']);
    Route::get(TurnstileController::PATH, [TurnstileController::class, 'show']);
    Route::post(TurnstileController::PATH, [TurnstileController::class, 'save'])->middleware('throttle:10,10');
    Route::delete(TurnstileController::PATH, [TurnstileController::class, 'remove']);
    Route::get(TokenController::PATH, [TokenController::class, 'show']);
    Route::post(TokenController::PATH, [TokenController::class, 'store'])->middleware('throttle:10,10,statusmonitor');
    Route::delete(TokenController::PATH, [TokenController::class, 'destroy']);
    Route::get(GraphSetupController::PATH, [SettingsController::class, 'microsoft']);
    Route::get(HubController::PATH, [HubController::class, 'show']);
    Route::post(HubController::PATH, [HubController::class, 'save'])->middleware('throttle:10,10');
    Route::delete(HubController::PATH, [HubController::class, 'remove']);
    Route::get(SettingsController::AI, [SettingsController::class, 'ai']);
    Route::post(SettingsController::AI, [SettingsController::class, 'saveAi']);
    Route::delete(SettingsController::AI, [SettingsController::class, 'removeAiKey']);
    Route::post(SettingsController::AI.'/test', [SettingsController::class, 'testAi'])->middleware('throttle:10,10');
    Route::post(SettingsController::PATH.'/testmail', [SettingsController::class, 'test']);
    Route::post(GraphSetupController::PATH, [GraphSetupController::class, 'start'])->middleware('throttle:10,10');
    Route::post(GraphSetupController::PATH.'/afronden', [GraphSetupController::class, 'finish']);
    Route::delete(GraphSetupController::PATH, [GraphSetupController::class, 'cancel']);
    Route::get(UpdateController::PATH, [UpdateController::class, 'show']);
    Route::get(UpdateController::PATH.'/status', [UpdateController::class, 'state']);
    Route::post(UpdateController::PATH, [UpdateController::class, 'store'])->middleware('throttle:20,10');
    Route::post(UpdateController::PATH.'/venster', [UpdateController::class, 'saveWindow']);
    Route::get(SeoController::PATH, SeoController::class);
    Route::post(SitemapChoiceController::PATH, SitemapChoiceController::class);
    Route::post(SeoSuggestionController::PATH.'/{key}', SeoSuggestionController::class)->where('key', '(pages|services|projects):[0-9]{1,9}');
    Route::get(ConnectionController::PATH, [ConnectionController::class, 'show']);
    Route::post(ConnectionController::PATH, [ConnectionController::class, 'store'])->middleware('throttle:10,10');
    Route::post(ConnectionController::PATH.'/controleren', [ConnectionController::class, 'connect'])->middleware('throttle:20,10');
    Route::delete(ConnectionController::PATH, [ConnectionController::class, 'destroy']);
    Route::get(FiguresController::PATH, [FiguresController::class, 'show']);
    Route::post(FiguresController::PATH.'/indexering', [FiguresController::class, 'index'])->middleware('throttle:60,10');
    Route::post(SuggestionController::PATH.'/{key}', SuggestionController::class)->where('key', '(pages|services|projects):[0-9]{1,9}')->middleware('throttle:20,1,zoek-voorstel');
    Route::get(ClarityConnectionController::PATH, [ClarityConnectionController::class, 'show']);
    Route::post(ClarityConnectionController::PATH, [ClarityConnectionController::class, 'store'])->middleware('throttle:5,60');
    Route::delete(ClarityConnectionController::PATH, [ClarityConnectionController::class, 'destroy']);
    Route::get(ClarityFiguresController::PATH, ClarityFiguresController::class);
    Route::post('/sitemap/generate', SitemapController::class);
    Route::get(ArchiveController::PATH, [ArchiveController::class, 'index']);
    Route::post(ArchiveController::PATH.'/terugzetten', [ArchiveController::class, 'restore']);
    Route::post(ArchiveController::PATH.'/verwijderen', [ArchiveController::class, 'destroy']);

    // Many location pages from one example, and the drafts that come out of it.
    Route::get(BulkPagesController::PATH, [BulkPagesController::class, 'show']);
    Route::middleware('throttle:60,1,bulk')->group(function (): void {
        Route::post(BulkPagesController::PATH, [BulkPagesController::class, 'check']);
        Route::post(BulkPagesController::PATH.'/voorbeeld', [BulkPagesController::class, 'preview']);
    });
    // Up to 100 pages each.
    Route::post(BulkPagesController::PATH.'/aanmaken', [BulkPagesController::class, 'store'])->middleware('throttle:10,1,bulk-aanmaken');
    Route::post(DraftsController::PUBLISH, [DraftsController::class, 'publish'])->middleware('throttle:20,1,bulk-online');
    Route::post(DraftsController::DISCARD, [DraftsController::class, 'discard'])->middleware('throttle:60,1,concept-weg');
    Route::get(DraftsController::PATH, [DraftsController::class, 'index']);
    Route::get(DraftsController::PATH.'/{id}/voorbeeld', [DraftsController::class, 'preview'])->where('id', '[0-9]{1,9}');

    // The page builder. Each limit has a name of its own: without one all limits of a user share one counter.
    Route::prefix(BuilderController::PATH)->group(function (): void {
        Route::post('/foto', [BuilderController::class, 'upload'])->middleware('throttle:60,10,bouwer-foto');
        Route::prefix('/{id}')->where(['id' => '[0-9]{1,9}'])->group(function (): void {
            Route::get('/', [BuilderController::class, 'show']);
            Route::get('/stand', [BuilderController::class, 'current']);
            Route::get('/voorbeeld', [BuilderController::class, 'preview']);
            Route::middleware('throttle:120,1,bouwer')->group(function (): void {
                Route::post('/concept', [BuilderController::class, 'save']);
                Route::post('/publiceren', [BuilderController::class, 'publish']);
                Route::post('/weggooien', [BuilderController::class, 'discard']);
                Route::post('/terugzetten', [BuilderController::class, 'revert']);
                Route::post('/uitzetten', [BuilderController::class, 'off']);
            });
        });
    });

    Route::get(ImagesController::PATH, [ImagesController::class, 'index']);
    Route::get(ImagesController::PATH.'/lijst', [ImagesController::class, 'paths']);
    Route::post(ImagesController::PATH.'/alt', [ImagesController::class, 'describe'])->middleware('throttle:60,1,afbeelding-alt');
    Route::post(ImagesController::PATH.'/voorstel', [ImagesController::class, 'suggest'])->middleware('throttle:20,1,afbeelding-voorstel');
    // All heavy photos at once are as many requests.
    Route::middleware('throttle:60,1,afbeelding-lichter')->group(static function (): void {
        Route::post(ImagesController::PATH.'/lichter', [ImagesController::class, 'lighten']);
        Route::post(ImagesController::PATH.'/origineel', [ImagesController::class, 'putBack']);
    });

    foreach (Resource::all() as $resource) {
        // A path for item 0 becomes one with a parameter.
        $item = static fn (?string $path): ?string => $path === null ? null : str_replace('/0', '/{id}', $path);
        $routes = [
            ['GET', $resource->hasOwnList() ? null : $resource->indexPath(), 'index'],
            ['GET', $resource->createPath(), 'create'],
            ['POST', $resource->storePath(), 'store'],
            ['GET', $item($resource->editPath(0)), 'edit'],
            ['POST', $item($resource->updatePath(0)), 'update'],
            ['DELETE', $item($resource->destroyPath(0)), 'destroy'],
            ['POST', $resource->bulkDestroy()['path'] ?? null, 'destroyMany'],
        ];
        foreach ($routes as [$method, $path, $action]) {
            if ($path !== null) {
                Route::match([$method], $path, [ResourceController::class, $action])
                    ->defaults('resource', $resource::class)->where('id', '[0-9]{1,9}');
            }
        }
    }

    Route::get(ContactRequests::IMPORT, [ContactImportController::class, 'show']);
    Route::post(ContactRequests::IMPORT, [ContactImportController::class, 'store']);
    Route::get('/contact/photo/{id}', [ContactRequestController::class, 'photo'])->where('id', '[0-9]{1,9}');
    Route::post('/contact/mail/{id}', [ContactRequestController::class, 'mail'])->where('id', '[0-9]{1,9}');
    Route::post('/works/{id}/photos', [ProjectPhotoController::class, 'store'])->where('id', '[0-9]{1,9}');
    Route::post('/workImage/update/{id}', [ProjectPhotoController::class, 'update'])->where('id', '[0-9]{1,9}');
    Route::delete('/workImage/destroy/{id}', [ProjectPhotoController::class, 'destroy'])->where('id', '[0-9]{1,9}');
});
