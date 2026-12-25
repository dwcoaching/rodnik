<?php

declare(strict_types=1);

use App\Models\Photo;
use App\Models\Report;
use App\Models\Spring;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function apiGpx(string $points = '<rtept lat="0" lon="10"/><rtept lat="0" lon="10.1"/>'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('walk.gpx', "<gpx><rte>{$points}</rte></gpx>");
}

function trackSpring(string $name, float $lon, float $lat, array $attributes = []): Spring
{
    return Spring::withoutEvents(fn () => Spring::factory()->create([
        'name' => $name, 'longitude' => $lon, 'latitude' => $lat, ...$attributes,
    ]));
}

test('a guest uploads a gpx once and gets the same token again', function () {
    $response = $this->post('/api/v1/tracks', ['gpx' => apiGpx()])->assertCreated()
        ->assertJsonPath('data.name', 'GPX track')
        ->assertJsonPath('data.distance_km', 11.12);
    $token = $response->json('data.token');

    expect($token)->toHaveLength(10)
        ->and($response->json('data.springs_url'))->toBe(route('api.v1.tracks.springs.index', ['track' => $token]))
        ->and(Track::sole()->user_id)->toBeNull();

    $this->post('/api/v1/tracks', ['gpx' => apiGpx()])->assertOk()->assertJsonPath('data.token', $token);
});

test('a bearer token saves the track to the account', function () {
    $user = User::factory()->create();

    $this->withToken($user->createToken('Phone')->plainTextToken)
        ->post('/api/v1/tracks', ['gpx' => apiGpx(), 'name' => 'Sunday walk'])
        ->assertCreated()->assertJsonPath('data.name', 'Sunday walk');

    expect(Track::sole()->user_id)->toBe($user->id);
});

test('a rejected bearer token does not fall back to a guest track', function () {
    $this->withToken('1|revoked')->post('/api/v1/tracks', ['gpx' => apiGpx()])->assertUnauthorized();
    expect(Track::count())->toBe(0);
});

test('an invalid upload is refused without saving a track', function (array $payload) {
    $this->post('/api/v1/tracks', $payload)->assertUnprocessable()->assertJsonValidationErrors('gpx');
    expect(Track::count())->toBe(0);
})->with([
    'missing' => [[]],
    'not a file' => [['gpx' => 'text']],
    'too large' => fn () => [['gpx' => UploadedFile::fake()->create('walk.gpx', 10241)]],
    'no line' => fn () => [['gpx' => apiGpx('<rtept lat="0" lon="10"/>')]],
]);

test('sources near the track come in route order with reports and distances', function () {
    trackSpring('Finish', 10.09, 0);
    $middle = trackSpring('Middle', 10.05, 0.004);
    trackSpring('Start', 10, 0);
    trackSpring('Too far', 10.05, 0.0046);
    trackSpring('Hidden', 10.05, 0, ['hidden_at' => now()]);
    trackSpring('Merged', 10.05, 0, ['redirect_to_spring_id' => $middle->id]);
    $report = Report::factory()->for($middle)->create(['comment' => 'Cold water']);
    Photo::factory()->for($report)->create();
    Report::factory()->for($middle)->create(['hidden_at' => now()]);
    $token = $this->post('/api/v1/tracks', ['gpx' => apiGpx()])->json('data.token');

    $response = $this->getJson("/api/v1/tracks/{$token}/springs")->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.*.name', ['Start', 'Middle', 'Finish'])
        ->assertJsonPath('data.1.track', ['along_m' => 5560, 'offset_m' => 445])
        ->assertJsonPath('data.1.reports_count', 1)
        ->assertJsonPath('data.1.reports.0.comment', 'Cold water')
        ->assertJsonCount(1, 'data.1.reports.0.photos');

    // Apart from its place on the track, a source is exactly what GET /springs/{spring} returns.
    $single = $this->getJson("/api/v1/springs/{$middle->id}")->assertOk()->json('data');
    expect(collect($response->json('data.1'))->except('track')->all())->toBe($single);
});

test('long lists are paged and loaded with a fixed number of queries', function () {
    $springs = Spring::withoutEvents(fn () => Spring::factory()->count(101)->create(['longitude' => 10.02, 'latitude' => 0]));
    foreach ($springs->take(5) as $spring) {
        Report::factory()->for($spring)->create();
    }
    $token = $this->post('/api/v1/tracks', ['gpx' => apiGpx()])->json('data.token');

    DB::enableQueryLog();
    $this->getJson("/api/v1/tracks/{$token}/springs")->assertOk()
        ->assertJsonCount(100, 'data')->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('links.next', route('api.v1.tracks.springs.index', ['track' => $token]).'?page=2');
    expect(count(DB::getQueryLog()))->toBeLessThan(15);

    $this->getJson("/api/v1/tracks/{$token}/springs?page=2")->assertOk()
        ->assertJsonPath('data.*.id', [$springs->last()->id]);
    $this->getJson("/api/v1/tracks/{$token}/springs?page=0")->assertUnprocessable();
});

test('an unknown track or one without its file is not found', function () {
    $this->getJson('/api/v1/tracks/0000000000/springs')->assertNotFound();

    $token = $this->post('/api/v1/tracks', ['gpx' => apiGpx()])->json('data.token');
    Storage::disk('tracks')->delete(Track::sole()->geometryPath());
    $this->getJson("/api/v1/tracks/{$token}/springs")->assertNotFound();
});
