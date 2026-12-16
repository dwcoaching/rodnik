<?php

declare(strict_types=1);

use App\Models\OverpassBatch;
use App\Models\Spring;
use App\Models\SpringTile;
use App\Models\WateredSpringTile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(SpringTile::DISK);
    Storage::fake(WateredSpringTile::DISK);

    $this->spring = Spring::factory()->create(['latitude' => 10.111111, 'longitude' => 20.222222]);
    $this->tiles = SpringTile::fromCoordinates(20.222222, 10.111111)->keyBy('z');
    $this->tiles->each(fn (SpringTile $tile) => $tile->saveFile());
    $this->readTile = fn (int $zoom): array => json_decode(
        Storage::disk(SpringTile::DISK)->get($this->tiles[$zoom]->path()), true
    )['features'];
});

test('an edit by hand shows up on the next request at every zoom but the world one', function () {
    $added = Spring::factory()->create(['latitude' => 10.111111, 'longitude' => 20.222222]);
    $added->invalidateTiles();

    Storage::disk(SpringTile::DISK)->assertExists($this->tiles[0]->path());

    foreach ([5, 8] as $zoom) {
        Storage::disk(SpringTile::DISK)->assertMissing($this->tiles[$zoom]->path());

        $features = $this->get('/tiles'.$this->tiles[$zoom]->path())->assertOk()->json('features');
        expect(array_column($features, 'id'))->toContain($added->id);
    }
});

test('an import leaves overview files in place and removes the detailed one', function () {
    $this->spring->invalidateTiles(byImport: true);

    Storage::disk(SpringTile::DISK)->assertExists($this->tiles[0]->path());
    Storage::disk(SpringTile::DISK)->assertExists($this->tiles[5]->path());
    Storage::disk(SpringTile::DISK)->assertMissing($this->tiles[8]->path());

    $this->tiles->each(fn (SpringTile $tile) => expect($tile->fresh()->generated_at)->toBeNull());
});

test('outdated tiles are built again in the background', function () {
    Spring::factory()->create(['latitude' => 10.111111, 'longitude' => 20.222222]);
    $this->spring->invalidateTiles(byImport: true);

    expect(($this->readTile)(0))->toHaveCount(1);

    $this->artisan('tiles:generate-global')->assertSuccessful();

    foreach ([0, 5, 8] as $zoom) {
        expect(($this->readTile)($zoom))->toHaveCount(2)
            ->and($this->tiles[$zoom]->fresh()->generated_at)->not->toBeNull();
    }

    expect(Storage::disk(SpringTile::DISK)->allFiles())->toHaveCount(3);
});

test('overview tiles wait for the end of an OSM import', function () {
    $batch = new OverpassBatch;
    $batch->parse_status = 'parsing';
    $batch->save();
    $this->spring->invalidateTiles(byImport: true);

    $this->artisan('tiles:generate-global')->assertSuccessful();

    expect($this->tiles[0]->fresh()->generated_at)->toBeNull()
        ->and($this->tiles[5]->fresh()->generated_at)->toBeNull()
        ->and($this->tiles[8]->fresh()->generated_at)->not->toBeNull();

    $batch->parse_status = 'parsed';
    $batch->save();

    $this->artisan('tiles:generate-global')->assertSuccessful();

    expect($this->tiles[0]->fresh()->generated_at)->not->toBeNull();
});

test('an import that died does not hold overview tiles back forever', function () {
    $batch = new OverpassBatch;
    $batch->parse_status = 'parsing';
    $batch->save();
    $this->spring->invalidateTiles(byImport: true);

    $this->travel(OverpassBatch::PARSING_STALLED_HOURS + 1)->hours();
    $this->artisan('tiles:generate-global')->assertSuccessful();

    expect($this->tiles[0]->fresh()->generated_at)->not->toBeNull();
});

test('a change during a build leaves the tile outdated', function () {
    $tile = new class extends SpringTile
    {
        protected $table = 'spring_tiles';

        public function generateGeoJSONString()
        {
            SpringTile::findOrFail($this->id)->markStale();

            return '{}';
        }
    };
    $tile = $tile->newQuery()->findOrFail($this->tiles[0]->id);

    $tile->saveFile();

    expect($this->tiles[0]->fresh()->generated_at)->toBeNull();
});

test('a failed build leaves the tile outdated and its file untouched', function () {
    $tile = new class extends SpringTile
    {
        protected $table = 'spring_tiles';

        public function generateGeoJSONString()
        {
            throw new RuntimeException('Database is gone.');
        }
    };
    $tile = $tile->newQuery()->findOrFail($this->tiles[0]->id);

    expect(fn () => $tile->saveFile())->toThrow(RuntimeException::class)
        ->and($this->tiles[0]->fresh()->generated_at)->toBeNull()
        ->and(($this->readTile)(0))->toHaveCount(1);
});
