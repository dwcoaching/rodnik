<?php

declare(strict_types=1);

use App\Models\Spring;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

$counter = '<script defer src="/r/site.js"></script>';

test('every kind of page loads the Randa counter once in production', function () use ($counter) {
    app()->detectEnvironment(fn () => 'production');
    $spring = Spring::factory()->create();

    $paths = ['/', '/ru', '/'.$spring->id.'/', '/docs/about', '/login', '/reports/create?spring_id='.$spring->id];
    foreach ($paths as $path) {
        $content = $this->get('https://localhost'.$path)->assertOk()->getContent();
        expect(substr_count($content, $counter))->toBe(1, $path);
    }
});

test('local visits are not counted', function () use ($counter) {
    foreach (['/', '/docs/about', '/login'] as $path) {
        expect($this->get($path)->assertOk()->getContent())->not->toContain($counter);
    }
});
