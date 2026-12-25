<?php

declare(strict_types=1);

use App\Jobs\SendSpringRevisionNotification;
use App\Models\Report;
use App\Models\Spring;
use App\Models\SpringRevision;
use App\Models\SpringTile;
use App\Models\User;
use App\Models\WateredSpringTile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake([SendSpringRevisionNotification::class]);
    Storage::fake(SpringTile::DISK);
    Storage::fake(WateredSpringTile::DISK);

    $this->user = User::factory()->create();
    $this->spring = Spring::factory()->create(['created_by' => $this->user->id]);
    SpringRevision::forceCreate([
        'spring_id' => $this->spring->id,
        'user_id' => $this->user->id,
        'revision_type' => 'user',
        'new_latitude' => $this->spring->latitude,
        'new_longitude' => $this->spring->longitude,
    ]);
});

test('deleting a source requires authentication', function () {
    $this->deleteJson("/api/v1/springs/{$this->spring->id}")->assertUnauthorized();

    expect($this->spring->fresh()->hidden_at)->toBeNull();
});

test('a user can add a source and delete it again', function () {
    Sanctum::actingAs($this->user, ['*']);
    $id = $this->postJson('/api/v1/springs', ['latitude' => 40.18, 'longitude' => 44.51])
        ->assertCreated()->json('data.id');

    $this->deleteJson("/api/v1/springs/{$id}")->assertNoContent();

    expect(Spring::query()->findOrFail($id)->hidden_at)->not->toBeNull();
    $this->getJson("/api/v1/springs/{$id}")->assertNotFound();
    $this->deleteJson("/api/v1/springs/{$id}")->assertNoContent();
});

test('a source cannot be deleted by anyone who did not add it', function (bool $isAdmin) {
    Sanctum::actingAs(User::factory()->create()->forceFill(['is_admin' => $isAdmin]), ['*']);

    $this->deleteJson("/api/v1/springs/{$this->spring->id}")->assertForbidden();

    expect($this->spring->fresh()->hidden_at)->toBeNull();
})->with(['another user' => false, 'an admin' => true]);

test('a source without a known creator cannot be deleted', function () {
    $this->spring->forceFill(['created_by' => null])->save();
    Sanctum::actingAs($this->user, ['*']);

    $this->deleteJson("/api/v1/springs/{$this->spring->id}")->assertForbidden();
});

test('own edits, own reports and hidden reports do not prevent deletion', function () {
    SpringRevision::forceCreate([
        'spring_id' => $this->spring->id, 'user_id' => $this->user->id, 'revision_type' => 'user', 'new_name' => 'Fixed',
    ]);
    $report = Report::factory()->for($this->spring)->for($this->user)->create();
    Report::factory()->for($this->spring)->create(['hidden_at' => now()]);
    Sanctum::actingAs($this->user, ['*']);

    $this->deleteJson("/api/v1/springs/{$this->spring->id}")->assertNoContent();

    expect($this->spring->fresh()->hidden_at)->not->toBeNull()
        ->and($report->fresh()->hidden_at)->toBeNull();
});

test('contributions by others prevent deletion', function (Closure $contribute) {
    $contribute($this->spring);
    Sanctum::actingAs($this->user, ['*']);

    $this->deleteJson("/api/v1/springs/{$this->spring->id}")->assertConflict();

    expect($this->spring->fresh()->hidden_at)->toBeNull();
})->with([
    'report by another user' => fn (Spring $spring) => Report::factory()->for($spring)->create(),
    'report without an author' => fn (Spring $spring) => Report::factory()->for($spring)->create(['user_id' => null]),
    'edit by another user' => fn (Spring $spring) => SpringRevision::forceCreate([
        'spring_id' => $spring->id, 'user_id' => User::factory()->create()->id, 'revision_type' => 'user', 'new_name' => 'Other',
    ]),
    'edit without an author' => fn (Spring $spring) => SpringRevision::forceCreate([
        'spring_id' => $spring->id, 'user_id' => null, 'revision_type' => 'user', 'new_name' => 'Guest',
    ]),
    'osm node' => fn (Spring $spring) => $spring->forceFill(['osm_node_id' => 1])->save(),
    'osm way' => fn (Spring $spring) => $spring->forceFill(['osm_way_id' => 1])->save(),
    'duplicate merged into it' => fn (Spring $spring) => Spring::factory()->create(['redirect_to_spring_id' => $spring->id]),
    'merged into another source' => fn (Spring $spring) => $spring->forceFill(['redirect_to_spring_id' => Spring::factory()->create()->id])->save(),
]);
