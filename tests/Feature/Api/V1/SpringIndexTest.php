<?php

declare(strict_types=1);

use App\Models\Photo;
use App\Models\Report;
use App\Models\Spring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('several sources come in the requested order, each as the single endpoint returns it', function () {
    [$first, $second] = Spring::factory()->count(2)->create();
    $report = Report::factory()->for($first)->create();
    Photo::factory()->for($report)->create();

    $response = $this->getJson("/api/v1/springs?ids={$second->id},{$first->id},{$second->id}")->assertOk()
        ->assertJsonPath('data.*.id', [$second->id, $first->id])
        ->assertJsonPath('meta.missing', []);

    expect($response->json('data.1'))->toBe($this->getJson("/api/v1/springs/{$first->id}")->json('data'))
        ->and($response->getContent())->toContain('"redirects":{}');
});

test('unavailable ids are listed and merged sources appear once as their target', function () {
    $target = Spring::factory()->create();
    $merged = Spring::factory()->create(['redirect_to_spring_id' => $target->id]);
    $hidden = Spring::factory()->create(['hidden_at' => now()]);
    $lost = Spring::factory()->create(['redirect_to_spring_id' => $hidden->id]);

    $this->getJson("/api/v1/springs?ids={$merged->id},{$target->id},{$hidden->id},{$lost->id},999999999")->assertOk()
        ->assertJsonPath('data.*.id', [$target->id])
        ->assertJsonPath('meta.missing', [$hidden->id, $lost->id, 999999999])
        ->assertJsonPath('meta.redirects', [$merged->id => $target->id]);
});

test('the number of queries does not grow with the number of sources', function () {
    $springs = Spring::factory()->count(10)->create();
    foreach ($springs as $spring) {
        Photo::factory()->for(Report::factory()->for($spring)->create())->create();
    }

    DB::enableQueryLog();
    $this->getJson('/api/v1/springs?ids='.$springs->pluck('id')->implode(','))->assertOk()->assertJsonCount(10, 'data');
    expect(count(DB::getQueryLog()))->toBeLessThan(12);
});

test('a malformed or too long list is refused', function (string $query) {
    $this->getJson('/api/v1/springs'.$query)->assertUnprocessable()->assertJsonValidationErrors('ids');
})->with(['', '?ids=', '?ids=1,,2', '?ids=1,a', '?ids[]=1', '?ids='.implode(',', range(1, 101))]);
