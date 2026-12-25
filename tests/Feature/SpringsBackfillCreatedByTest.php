<?php

declare(strict_types=1);

use App\Models\Spring;
use App\Models\SpringRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function creationRevision(Spring $spring, ?int $userId, array $attributes = []): SpringRevision
{
    return SpringRevision::forceCreate([
        'spring_id' => $spring->id,
        'user_id' => $userId,
        'revision_type' => 'user',
        'new_latitude' => 40,
        'new_longitude' => 44,
        ...$attributes,
    ]);
}

test('the backfill fills in clear authors only', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $clear = Spring::factory()->create(['updated_at' => now()->subDays(3)]);
    creationRevision($clear, $user->id);
    creationRevision($clear, $other->id, ['old_latitude' => 41, 'old_longitude' => 45]);

    $known = Spring::factory()->create(['created_by' => $other->id]);
    creationRevision($known, $user->id);

    $guest = Spring::factory()->create();
    creationRevision($guest, null);
    $missingUser = Spring::factory()->create();
    creationRevision($missingUser, $other->id + 1000);

    $twice = Spring::factory()->create();
    creationRevision($twice, $user->id);
    creationRevision($twice, $other->id);
    $editedEarlier = Spring::factory()->create();
    creationRevision($editedEarlier, $user->id);
    SpringRevision::forceCreate([
        'spring_id' => $editedEarlier->id, 'user_id' => $other->id, 'revision_type' => 'user',
        'new_name' => 'Earlier', 'created_at' => now()->subYear(),
    ]);

    $osm = Spring::factory()->create(['osm_node_id' => 1]);
    creationRevision($osm, $user->id);
    $moved = Spring::factory()->create();
    creationRevision($moved, $user->id, ['old_latitude' => 41, 'old_longitude' => 45]);

    $this->artisan('springs:backfill-created-by --dry-run')
        ->expectsOutput('Would fill in 1 water sources.')
        ->expectsOutput('Left empty: 2 without a known author, 2 with an unclear history.')
        ->assertSuccessful();
    expect($clear->fresh()->created_by)->toBeNull();

    $this->artisan('springs:backfill-created-by')->expectsOutput('Filled in 1 water sources.')->assertSuccessful();

    expect($clear->fresh()->created_by)->toBe($user->id)
        ->and($clear->fresh()->updated_at->equalTo($clear->updated_at))->toBeTrue()
        ->and($known->fresh()->created_by)->toBe($other->id);
    foreach ([$guest, $missingUser, $twice, $editedEarlier, $osm, $moved] as $spring) {
        expect($spring->fresh()->created_by)->toBeNull();
    }
});
