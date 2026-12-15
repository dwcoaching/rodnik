<?php

declare(strict_types=1);

use App\Http\Controllers\AgentController;
use App\Http\Controllers\CoverageController;
use App\Http\Controllers\GeographyController;
use App\Http\Controllers\HeatmapController;
use App\Http\Controllers\LatestExportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\OriginalTextPreferenceController;
use App\Http\Controllers\PhotoUploadController;
use App\Http\Controllers\PlaceSearchController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SourceRasterController;
use App\Http\Controllers\SourceRasterStyleController;
use App\Http\Controllers\SpringAggregatesJsonController;
use App\Http\Controllers\SpringController;
use App\Http\Controllers\SpringHistoryController;
use App\Http\Controllers\SpringTileJsonController;
use App\Http\Controllers\Stats\MoscowStatsController;
use App\Http\Controllers\Tools\EnrichedGPXController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\TrackPolygonController;
use App\Http\Controllers\UserPhotoController;
use App\Http\Controllers\UserSpringsJsonController;
use App\Http\Controllers\WateredSpringTileJsonController;
use App\Http\Controllers\WebController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('agents', [AgentController::class, 'index'])->name('agents.index');

// Stateless public endpoints. GPX imports always use guest track storage.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('llms.txt', [AgentController::class, 'guide'])->name('agents.guide');
    Route::get('agents/sources', [AgentController::class, 'sources'])
        ->middleware('throttle:60,1,agents-sources')->name('agents.sources');
    Route::post('agents/tracks', [AgentController::class, 'upload'])
        ->middleware('throttle:tracks-upload')->name('agents.tracks');
});

Route::post('locale/{locale}', LocaleController::class)->name('locale.update');
Route::post('preferences/original-text', OriginalTextPreferenceController::class)
    ->middleware(['auth', 'throttle:60,1,original-text'])->name('preferences.original-text');

// Crawlers need no session or cookies.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
    Route::get('sitemaps/static.xml', [SitemapController::class, 'staticPages'])->name('sitemap.static');
    Route::get('sitemaps/springs-{page}.xml', [SitemapController::class, 'springs'])
        ->where('page', '[1-9][0-9]{0,5}')
        ->name('sitemap.springs');
    Route::get('sitemaps/locations-{type}-{page}.xml', [SitemapController::class, 'locations'])
        ->whereIn('type', ['countries', 'regions', 'cities'])
        ->where('page', '[1-9][0-9]{0,5}')
        ->name('sitemap.locations');
    Route::get('sitemaps/maps-{page}.xml', [SitemapController::class, 'maps'])
        ->where('page', '[1-9][0-9]{0,5}')
        ->name('sitemap.maps');
});

$resourceRoutes = function (): void {
    Route::get('/', [WebController::class, 'index'])->name('duo');
    Route::get('/create', [WebController::class, 'index'])->defaults('location', 1)->name('springs.create');
    Route::get('/{springId}', [WebController::class, 'index'])->whereNumber('springId')->name('springs.show');
    Route::get('/users/{userId}', [WebController::class, 'index'])->whereNumber('userId')->name('users.show');
    Route::get('/{spring}/location/edit', [WebController::class, 'index'])
        ->whereNumber('spring')->defaults('location', 1)->name('springs.location.edit');

    Route::get('/springs/create', [WebController::class, 'index'])->defaults('location', 1);
    Route::get('/springs/{springId}', [WebController::class, 'index'])->whereNumber('springId');
    Route::get('/springs/{springId}/location/edit', [WebController::class, 'index'])
        ->whereNumber('springId')->defaults('location', 1);
    Route::get('/springs/{springId}/{section}', [WebController::class, 'legacySection'])
        ->whereNumber('springId')->whereIn('section', ['edit', 'history']);
};

$publicRoutes = function () use ($resourceRoutes): void {
    $resourceRoutes();

    Route::get('docs/countries', [GeographyController::class, 'index'])->name('geography.countries.index');
    Route::get('docs/countries/{country:slug}', [GeographyController::class, 'country'])->name('geography.countries.show');
    Route::get('docs/regions/{region:slug}', [GeographyController::class, 'region'])->name('geography.regions.show');
    Route::get('docs/cities/{city:slug}', [GeographyController::class, 'city'])->name('geography.cities.show');
    // Location pages first lived outside /docs.
    Route::get('countries/{slug?}', [GeographyController::class, 'legacy'])->defaults('type', 'countries');
    Route::get('regions/{slug}', [GeographyController::class, 'legacy'])->defaults('type', 'regions');
    Route::get('cities/{slug}', [GeographyController::class, 'legacy'])->defaults('type', 'cities');
    Route::get('search/places', PlaceSearchController::class)
        ->middleware('throttle:120,1,place-search')
        ->name('places.search');

    Route::get('maps/{map:slug}', [MapController::class, 'show'])
        ->where('map', '[a-zA-Z0-9-]{3,80}')
        ->missing(fn (Request $request): Response|JsonResponse => app(MapController::class)->missing($request))
        ->name('maps.show');
    Route::get('maps/{map:slug}/login', [MapController::class, 'login'])
        ->where('map', '[a-zA-Z0-9-]{3,80}')
        ->name('maps.login');
    Route::get('user/tracks/options', [TrackController::class, 'options'])
        ->middleware('auth')->name('tracks.options');
    Route::get('user/tracks', [MapController::class, 'index'])
        ->middleware('auth')->name('tracks.index');
    Route::patch('user/tracks/{track:token}', [TrackController::class, 'update'])
        ->where('track', '[a-zA-Z0-9]{10}')->middleware(['auth', 'throttle:30,1,tracks-update'])->name('tracks.update');
    Route::delete('user/tracks/{track:token}', [TrackController::class, 'destroy'])
        ->where('track', '[a-zA-Z0-9]{10}')->middleware(['auth', 'throttle:30,1,tracks-delete'])->name('tracks.destroy');
    Route::get('user/tracks/{track:token}/download', [TrackController::class, 'download'])
        ->where('track', '[a-zA-Z0-9]{10}')->middleware('auth')->name('tracks.download');

    Route::get('user/maps/check-slug', [MapController::class, 'checkSlug'])
        ->middleware(['auth', 'throttle:60,1,maps-slug'])->name('maps.check-slug');
    Route::get('user/maps/options', [MapController::class, 'options'])
        ->middleware('auth')->name('maps.options');
    Route::get('user/maps', [MapController::class, 'index'])
        ->middleware('auth')
        ->name('maps.index');
    Route::get('user/maps/{map:id}/edit', [MapController::class, 'edit'])
        ->whereNumber('map')->middleware('auth')->name('maps.edit');
    Route::patch('user/maps/{map:id}/star', [MapController::class, 'star'])
        ->whereNumber('map')->middleware(['auth', 'throttle:60,1,maps-star'])->name('maps.star');
    Route::delete('user/maps/{map:id}', [MapController::class, 'destroy'])
        ->whereNumber('map')->middleware(['auth', 'throttle:30,1,maps-delete'])->name('maps.destroy');

    Route::resource('users.photos', UserPhotoController::class)->only('index');

    Route::get('/{spring}/edit', [SpringController::class, 'edit'])->name('springs.edit')->where('spring', '[0-9]+');
    Route::get('/{spring}/history', [SpringHistoryController::class, 'index'])->name('springs.history')->where('spring', '[0-9]+');

    Route::resource('reports', ReportController::class);

    Route::get('moscow-stats', MoscowStatsController::class)->name('moscow-stats');

    Route::get('tools/enrich', [EnrichedGPXController::class, 'create'])->name('tools.enriched-gpx');
    Route::post('tools/enrich', [EnrichedGPXController::class, 'store'])->name('tools.enriched-gpx.store');
};

Route::middleware('set-locale:en')->group($publicRoutes);

Route::prefix('ru')
    ->name('ru.')
    ->middleware('set-locale:ru')
    ->group($publicRoutes);

Route::prefix('en')
    ->name('en.')
    ->middleware('set-locale:en')
    ->group($resourceRoutes);

Route::get('docs/exports/{format}/latest', LatestExportController::class)
    ->whereIn('format', array_keys(LatestExportController::FORMATS))
    ->name('exports.latest');

Route::get('overpass-batches/{overpassBatch}/coverage', [CoverageController::class, 'index'])->name('coverage');
Route::get('heatmap', [HeatmapController::class, 'index'])->name('heatmap');

Route::post('photos/uploads', [PhotoUploadController::class, 'store'])->name('photos.uploads.store');
Route::delete('photos/uploads/{photo}', [PhotoUploadController::class, 'destroy'])->name('photos.uploads.destroy');

Route::post('maps', [MapController::class, 'store'])
    ->middleware(['auth', 'throttle:20,1,maps-create'])
    ->name('maps.store');
Route::patch('maps/{map:id}', [MapController::class, 'update'])
    ->whereNumber('map')
    ->middleware(['auth', 'throttle:30,1,maps-update'])
    ->name('maps.update');
Route::patch('maps/{map:id}/title', [MapController::class, 'rename'])
    ->whereNumber('map')
    ->middleware(['auth', 'throttle:30,1,maps-update'])
    ->name('maps.rename');
Route::patch('maps/{map:id}/details', [MapController::class, 'details'])
    ->whereNumber('map')
    ->middleware(['auth', 'throttle:30,1,maps-update'])
    ->name('maps.details');

Route::get('tracks/{token}', [TrackController::class, 'show'])
    ->where('token', '[a-zA-Z0-9]{10}')
    ->middleware('throttle:120,1,tracks-lookup')
    ->name('tracks.show');
Route::post('tracks', [TrackController::class, 'store'])
    ->middleware('throttle:tracks-upload')
    ->name('tracks.store');

Route::get('track-polygons/{hash}', [TrackPolygonController::class, 'show'])
    ->where('hash', '[a-f0-9]{64}')
    ->middleware('throttle:120,1,track-polygons-lookup')
    ->name('track-polygons.show');
Route::post('track-polygons', [TrackPolygonController::class, 'store'])
    ->middleware('throttle:30,1,track-polygons-upload')
    ->name('track-polygons.store');

Route::get('spring-aggregates.json', [SpringAggregatesJsonController::class, 'index']);
Route::get('source-tiles.json', [SourceRasterController::class, 'index'])
    ->withoutMiddleware('web')->name('source-raster.manifest');
Route::get('source-tiles/{z}/{x}/{y}.png', [SourceRasterController::class, 'current'])
    ->where(['z' => '[0-9]{1,2}', 'x' => '[0-9]{1,7}', 'y' => '[0-9]{1,7}'])
    ->withoutMiddleware('web')
    ->name('source-raster.current-tile');
Route::get('source-tiles/{revision}/{z}/{x}/{y}.png', [SourceRasterController::class, 'show'])
    ->where('revision', '[a-f0-9]{16,32}')
    ->where('z', '[0-9]{1,2}')
    ->where('x', '[0-9]{1,7}')
    ->where('y', '[0-9]{1,7}')
    ->withoutMiddleware('web')
    ->name('source-raster.tile');
// Disposable tuning page; delete with resources/js/rasterLab and its view.
Route::view('admin/raster-lab', 'admin.raster-lab')->middleware(['auth', 'can:admin'])->name('raster-lab');
Route::middleware(['auth', 'can:admin'])->prefix('admin/source-raster')->group(function () {
    Route::get('style', [SourceRasterStyleController::class, 'show'])->name('source-raster.style');
    Route::post('style', [SourceRasterStyleController::class, 'store'])
        ->middleware('throttle:10,1,source-raster-style')->name('source-raster.style.store');
    Route::get('preview/{z}/{x}/{y}.png', [SourceRasterStyleController::class, 'preview'])
        ->whereNumber(['z', 'x', 'y'])->name('source-raster.preview');
});
Route::get('tiles/{z}/{x}/{y}.json', [SpringTileJsonController::class, 'show']);
Route::get('watered-tiles/{z}/{x}/{y}.json', [WateredSpringTileJsonController::class, 'show']);
Route::get('users/{user}/springs.json', [UserSpringsJsonController::class, 'index']);
