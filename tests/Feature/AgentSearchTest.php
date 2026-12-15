<?php

declare(strict_types=1);

use App\Actions\StoreTrackAction;
use App\Models\Photo;
use App\Models\Report;
use App\Models\Spring;
use App\Models\Track;
use App\Services\Search\SourceSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function searchSource(string $name, float $lon, float $lat, array $attributes = []): Spring
{
    return Spring::withoutEvents(fn () => Spring::factory()->create([
        'name' => $name, 'longitude' => $lon, 'latitude' => $lat, ...$attributes,
    ]));
}

function searchGpx(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('walk.gpx', $contents);
}

function longComment(): string
{
    return str_repeat('water ', intdiv(SourceSearch::PAGE_BYTES, 15));
}

test('agents discover the same linked search guide as HTML and plain text', function () {
    foreach (['/agents/', '/llms.txt'] as $path) {
        $this->get($path)->assertOk()
            ->assertSee('/search/places?q=Tekirova')
            ->assertSee('/agents/sources?bbox=')
            ->assertSee('view=reports')
            ->assertSee('POST /agents/tracks')
            ->assertSeeInOrder(['Sources and reports in an area', 'Follow a route', 'From a saved map', 'Look up coordinates', 'Browse by location']);
    }
    $this->get('/llms.txt')->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('&has_reports=1', false)->assertDontSee('<html', false);
    $this->get('/agents')->assertSee('<a href="'.route('agents.guide').'"', false);
    $this->get('/docs/api')->assertOk()->assertSee(route('agents.index'));
    $this->get('/')->assertOk()->assertSee('href="'.route('agents.index').'"', false);
});

test('a box returns all public observations with dates and photos and excludes nonpublic data', function () {
    $city = catalogCity('TR', 'Tekirova');
    $point = searchSource('Rock & pine', 30.44, 36.39, [
        'nearest_city_id' => $city->id, 'nearest_city_distance_km' => 1.23,
        'intermittent' => 'yes', 'osm_node_id' => 123, 'osm_missing_since' => '2025-11-02',
    ]);
    $point->osm_tags()->forceCreate(['key' => 'access', 'value' => 'private']);
    searchSource('Boundary point', 30.54, 36.51);
    searchSource('Off stage', 30.43, 36.45);
    $hidden = searchSource('Hidden point', 30.5, 36.4, ['hidden_at' => now()]);
    $merged = searchSource('Merged point', 30.5, 36.4, ['redirect_to_spring_id' => $point->id]);
    $empty = searchSource('Empty point', 30.5, 36.4);
    $report = Report::factory()->for($point)->create([
        'visited_at' => '2025-09-09', 'created_at' => '2025-12-13', 'state' => 'dry', 'quality' => 'uncertain',
        'comment' => "A & B\n# keep me quoted", 'access_limited' => true, 'broken' => true, 'littered' => true,
    ]);
    Report::factory()->for($point)->create(['visited_at' => '2025-10-05', 'state' => 'notfound', 'comment' => 'Visit in October']);
    $undated = Report::factory()->for($point)->create(['visited_at' => null, 'comment' => null, 'state' => null, 'quality' => null]);
    $photo = Photo::factory()->for($undated)->create();
    foreach ([$hidden, $merged] as $private) {
        Report::factory()->for($private)->create(['comment' => 'Hidden report']);
    }
    Report::factory()->for($point)->create(['comment' => 'Hidden report', 'hidden_at' => now()]);
    Report::factory()->for($empty)->create(['comment' => 'OSM report', 'from_osm' => true]);

    $url = '/agents/sources?bbox=30.44,36.39,30.54,36.51';
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Found 3 sources, 1 with reports (3 reports) · page 1 of 1')->assertSee('lat=36.390000 lon=30.440000')->assertSee('Boundary point')
        ->assertSee('Empty point')->assertSee('No public reports')
        ->assertSee('Rock & pine', false)->assertSee('Tekirova')->assertSee('1.23 km')
        ->assertSee('Missing from OSM import since 2025-11-02')->assertSee('Intermittent · yes')
        ->assertSee('access=private')->assertSee('notfound')
        ->assertSeeInOrder(['Visit in October', 'Visit 2025-09-09 · posted 2025-12-13', '#report-'.$report->id,
            'dry · quality uncertain · access limited · broken · littered', "> A & B\n> # keep me quoted", 'Visit unknown', $photo->url], false)
        ->assertDontSee('Hidden point')->assertDontSee('Hidden report')->assertDontSee('OSM report')
        ->assertDontSee('Merged point')->assertDontSee('Off stage');
    $this->get($url.'&has_reports=1')->assertOk()->assertSee('Found 1 source, 1 with reports (3 reports)')
        ->assertDontSee('Boundary point')->assertDontSee('Empty point');
});

test('pagination preserves filters, groups reports and orders by source id across the antimeridian', function () {
    // Pages are cut by size: two sources with long comments fill one page.
    $points = Spring::withoutEvents(fn () => Spring::factory()->count(3)->create(['longitude' => 179, 'latitude' => 3]));
    foreach ($points as $point) {
        Report::factory()->for($point)->create(['user_id' => null, 'comment' => longComment()]);
    }
    $end = searchSource('Final position', -179, 2);
    Report::factory()->for($end)->count(2)->create(['user_id' => null, 'comment' => 'Last group']);
    searchSource('Wrong hemisphere', 0, 3);
    $url = '/agents/sources?bbox=179,2,-179,3&has_reports=1';
    $first = $this->get($url)->assertOk()->assertSee('page 1 of 2')->assertDontSee('Final position');
    preg_match('/^Found .+ · page 1 of 2 · next: (.+)$/m', $first->getContent(), $next);
    expect($next[1])->toContain('has_reports=1')->toContain('page=2');
    $last = $this->get($next[1])->assertOk()->assertSee('Final position')->assertSee('page 2 of 2')
        ->assertSee('Previous page: ')->assertDontSee('Wrong hemisphere');
    expect(mb_substr_count($last->getContent(), 'Last group'))->toBe(2);
    $this->get($url.'&page=3')->assertNotFound();
    $this->get('/agents/sources?bbox=179,2,-179,3')->assertDontSee('Wrong hemisphere');
});

test('invalid input never accidentally opens a broader search', function (string $query) {
    $this->get('/agents/sources'.$query)->assertStatus(422)->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
})->with(['', '?bbox=', '?bbox[]=1', '?bbox=0,0,1', '?bbox=0,-91,1,1', '?bbox=0,1,181,2',
    '?bbox=1,0,1,1', '?bbox=0,3,1,1', '?bbox=0,0,foo,1', '?bbox=1,2,3,4&page=0',
    '?bbox=1,2,3,4&track=bad', '?bbox=1,2,3,4&has_reports=yes', '?bbox=1,2,3,4&track=']);

test('GPX upload returns a reusable guest token and intersects a route with the box and reports', function () {
    $gpx = <<<'GPX'
    <gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1">
        <metadata><name>Private name</name></metadata>
        <wpt lon="10.20" lat="0"/>
        <trk><trkseg><trkpt lat="0" lon="10"/><trkpt lat="0" lon="10.10"/></trkseg>
        <trkseg><trkpt lat="0" lon="10.30"/><trkpt lat="0" lon="10.31"/></trkseg></trk>
        <rte><rtept lat="0" lon="10.50"/><rtept lat="0" lon="10.52"/></rte>
    </gpx>
    GPX;
    $response = $this->post('/agents/tracks', ['gpx' => searchGpx($gpx)])->assertCreated();
    $token = $response->json('token');
    $url = $response->json('sources_url');
    expect($token)->toHaveLength(10)->and($url)->toBe(route('agents.sources', ['track' => $token]))
        ->and(Track::sole()->user_id)->toBeNull();
    $this->post('/agents/tracks', ['gpx' => searchGpx($gpx)])->assertOk()->assertJsonPath('token', $token);
    $this->getJson('/tracks/'.$token)->assertOk()->assertDontSee('Private name')
        ->assertJsonPath('track.features.0.geometry.type', 'MultiLineString');
    searchSource('Last leg', 10.51, 0);
    searchSource('Second leg', 10.305, 0);
    searchSource('Waypoint gap', 10.2, 0);
    searchSource('Too far', 10.05, 0.0046);
    $mid = searchSource('Middle of line', 10.05, 0.004);
    Report::factory()->for($mid)->create(['comment' => 'Found this one']);
    searchSource('Starting point', 10, 0);

    $this->get($url)->assertOk()->assertSee('Found 4 sources, 1 with reports (1 report)')
        ->assertSeeInOrder(['Starting point', 'Middle of line', 'Route km 5.56 · 445 m off route', 'Second leg', 'Route km 11.68', 'Last leg'])
        ->assertDontSee('Too far')->assertDontSee('Waypoint gap');
    $this->get($url.'&bbox=10.01,-1,10.4,1')->assertOk()->assertSee('Found 2 sources')
        ->assertDontSee('Starting point')->assertDontSee('Last leg')->assertSee('Route km 5.56');
    $this->get($url.'&has_reports=1')->assertOk()->assertSee('Found 1 source,')->assertSee('Found this one');
    $this->get($url.'&bbox=10.3,-1,10.4,1&has_reports=1')->assertOk()->assertSee('Found 0 sources');
    Storage::disk('tracks')->delete(Track::sole()->geometryPath());
    $this->get($url.'&bbox=10,-1,11,1')->assertNotFound()->assertSee('unavailable');
    $this->get('/agents/sources?track=0000000000&bbox=10,-1,11,1')->assertNotFound();
});

test('existing map tracks work across the date line and never connect to waypoints', function () {
    $json = json_encode(['type' => 'FeatureCollection', 'features' => [
        ['type' => 'Feature', 'properties' => null, 'geometry' => ['type' => 'Point', 'coordinates' => [0, 0]]],
        ['type' => 'Feature', 'properties' => null, 'geometry' => ['type' => 'LineString', 'coordinates' => [[179.97, 0], [179.97, 0], [-179.98, 0]]]],
    ]], JSON_THROW_ON_ERROR);
    $track = app(StoreTrackAction::class)(null, ['track' => $json, 'hash' => hash('sha256', $json)]);
    searchSource('Date line', -179.999, 0.001);
    searchSource('Waypoint only', 0, 0);
    $this->get('/agents/sources?track='.$track->token)->assertOk()->assertSee('Date line')->assertDontSee('Waypoint only');
});

test('GPX validation rejects malformed or unsafe uploads without saving geometry', function (string $xml) {
    $this->post('/agents/tracks', ['gpx' => searchGpx($xml)])->assertStatus(422)->assertJsonStructure(['message']);
    expect(Track::count())->toBe(0);
})->with([
    'not xml', '<gpx><wpt lat="42" lon="5"/></gpx>',
    '<gpx><rte><rtept lat="1" lon="2"/><rtept lat="1" lon="3"/></rte>',
    '<gpx><rte><rtept lat="1" lon="2"/><rtept lat="-91" lon="3"/></rte></gpx>',
    '<!DOCTYPE gpx [<!ENTITY x "x">]><gpx><rte><rtept lat="1" lon="2"/><rtept lat="1" lon="3"/></rte></gpx>',
]);

test('route pagination keeps the track and box, tie-breaks by ID and lists each source once', function () {
    $file = searchGpx('<gpx><rte><rtept lat="0" lon="10"/><rtept lat="0" lon="10.1"/><rtept lat="0" lon="10"/></rte></gpx>');
    $url = $this->post('/agents/tracks', ['gpx' => $file])->assertCreated()->json('sources_url');
    $points = Spring::withoutEvents(fn () => Spring::factory()->count(3)->create(['longitude' => 10.02, 'latitude' => 0]));
    foreach ($points as $point) {
        Report::factory()->for($point)->create(['user_id' => null, 'comment' => longComment()]);
    }
    searchSource('Outside the box', 10.05, 0);
    $first = $this->get($url.'&bbox=10,-1,10.03,1')->assertOk()->assertSee('page 1 of 2')
        ->assertSee('Found 3 sources')->assertDontSee('Outside the box');
    preg_match('/^Found .+ · page 1 of 2 · next: (.+)$/m', $first->getContent(), $next);
    expect($next[1])->toContain('bbox=')->toContain('track=')->toContain('page=2');
    $this->get($next[1])->assertOk()->assertSee('page 2 of 2')
        ->assertSee('## #'.$points->last()->id.' ·')->assertDontSee('## #'.$points->first()->id.' ·')
        ->assertDontSee('Outside the box');
});

test('missing and oversized files return JSON validation errors even for plain clients', function () {
    $this->post('/agents/tracks')->assertStatus(422)->assertJsonStructure(['message']);
    $this->post('/agents/tracks', ['gpx' => UploadedFile::fake()->create('trip.gpx', 10241)])
        ->assertStatus(422)->assertJsonStructure(['message']);
    expect(Track::count())->toBe(0);
});

test('compact mode lists one line per source and links lead with totals', function () {
    $dry = searchSource('Old trough', 10, 1);
    Report::factory()->for($dry)->create(['visited_at' => '2024-05-01', 'state' => 'running', 'comment' => 'Older visit']);
    Report::factory()->for($dry)->create(['visited_at' => '2025-08-02', 'state' => 'dry', 'comment' => 'Newer visit']);
    searchSource('Unvisited', 10.1, 1);

    $url = '/agents/sources?bbox=9,0,11,2';
    $this->get($url)->assertOk()
        ->assertSee('Only the 1 with reports, 1 page: '.route('agents.sources').'?bbox=9,0,11,2&has_reports=1', false);
    $compact = $this->get($url.'&compact=1')->assertOk()
        ->assertSee('- #'.$dry->id, false)->assertSee('"Old trough" lat=1.000000 lon=10.000000 · 2 reports, latest visit 2025-08-02 dry', false)
        ->assertSee('"Unvisited"', false)->assertDontSee('Newer visit')->assertDontSee('Overview, one line');
    expect(mb_strpos($compact->getContent(), 'Found 2 sources'))->toBeLessThan(60);
    $this->get($url.'&compact=yes')->assertStatus(422);
});
