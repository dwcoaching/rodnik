<?php

declare(strict_types=1);

use App\Models\Country;
use App\Models\Map;
use App\Models\Spring;
use App\Support\SitemapCatalog;
use Dom\HTMLDocument;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('saved maps have sitemaps listing the canonical page of each map in both locales', function () {
    Map::factory()->create(['slug' => 'lycian-way']);
    Map::factory()->create(['slug' => 'NypVgCGy']);

    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.route('sitemap.maps', ['page' => 1]).'</loc>', false)
        ->assertDontSee(route('sitemap.maps', ['page' => 2]), false);
    $sitemap = $this->get('/sitemaps/maps-1.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    foreach (['lycian-way', 'NypVgCGy'] as $slug) {
        $english = url('/maps/'.$slug).'/';
        $russian = url('/ru/maps/'.$slug).'/';
        $sitemap->assertSee('<loc>'.$english.'</loc>', false)
            ->assertSee('<loc>'.$russian.'</loc>', false)
            ->assertSee('hreflang="en" href="'.$english.'"', false)
            ->assertSee('hreflang="ru" href="'.$russian.'"', false)
            ->assertSee('hreflang="x-default" href="'.$english.'"', false);

        foreach ([$english, $russian] as $url) {
            $document = HTMLDocument::createFromString($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR);
            expect($document->querySelector('link[rel="canonical"]')->getAttribute('href'))->toBe($url)
                ->and($document->querySelector('meta[name="robots"]'))->toBeNull();
        }
    }

    $this->get('/sitemaps/maps-2.xml')->assertNotFound();
    $this->get('/sitemaps/maps-0.xml')->assertNotFound();
});

test('the sitemap index omits map sitemaps until a map is saved', function () {
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('/sitemaps/maps-', false);
    $this->get('/sitemaps/maps-1.xml')->assertNotFound();
});

test('the static sitemap lists the docs overview and saved maps pages in both locales', function (string $path) {
    $this->get('/sitemaps/static.xml')->assertOk()
        ->assertSee('<loc>'.url($path).'</loc>', false)
        ->assertSee('<loc>'.url('/ru'.$path).'</loc>', false)
        ->assertSee('hreflang="ru" href="'.url('/ru'.$path).'"', false)
        ->assertSee('hreflang="x-default" href="'.url($path).'"', false);
})->with(['overview' => '/docs', 'saved maps' => '/docs/maps']);

function sitemapCountry(string $code, string $slug): Country
{
    $country = Country::create(['code' => $code, 'name' => $slug, 'slug' => $slug, 'is_active' => true]);
    // Saving normally recalculates the country from the coordinates.
    Spring::withoutEvents(fn (): Spring => Spring::factory()->create(['country_id' => $country->id]));

    return $country;
}

test('the scheduled refresh lists new places so crawlers never wait for the place queries', function () {
    sitemapCountry('GE', 'georgia-test');
    $this->get('/sitemaps/locations-countries-1.xml')->assertOk()->assertSee('georgia-test');

    sitemapCountry('AM', 'armenia-test');
    $this->get('/sitemaps/locations-countries-1.xml')->assertOk()->assertDontSee('armenia-test');

    $this->artisan('sitemap:refresh')->assertSuccessful();

    DB::enableQueryLog();
    $this->get('/sitemaps/locations-countries-1.xml')->assertOk()->assertSeeInOrder(['georgia-test', 'armenia-test']);
    $this->get('/sitemaps/static.xml')->assertOk()->assertSee('/docs/countries</loc>', false);
    $this->get('/sitemap.xml')->assertOk()->assertSee('/sitemaps/springs-1.xml', false);

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, 'springs')))->toBeEmpty()
        ->and(collect(app(Schedule::class)->events())->contains(fn (Event $event): bool => str_contains($event->command, 'sitemap:refresh')
            && $event->expression === '30 4 * * *'))->toBeTrue();
});

test('an outdated place list is served once more and refreshed after the response', function () {
    sitemapCountry('GE', 'georgia-test');
    $this->get('/sitemaps/locations-countries-1.xml')->assertOk();
    sitemapCountry('AM', 'armenia-test');

    $this->travel(SitemapCatalog::CACHE_SECONDS + 1)->seconds();

    $this->get('/sitemaps/locations-countries-1.xml')->assertOk()->assertDontSee('armenia-test');
    $this->get('/sitemaps/locations-countries-1.xml')->assertOk()->assertSee('armenia-test');
});

test('sitemaps start no session and set no cookies', function (string $path) {
    Map::factory()->create();
    sitemapCountry('GE', 'georgia-test');

    expect($this->get($path)->assertOk()->headers->getCookies())->toBeEmpty();
})->with(['/sitemap.xml', '/sitemaps/static.xml', '/sitemaps/springs-1.xml', '/sitemaps/locations-countries-1.xml', '/sitemaps/maps-1.xml']);
