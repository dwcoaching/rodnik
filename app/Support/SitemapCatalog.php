<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Geography\PublicGeography;
use Illuminate\Support\Facades\Cache;

/**
 * What the sitemaps list, cached because finding the places with sources
 * groups every source in the world.
 */
final class SitemapCatalog
{
    public const array PLACE_TYPES = ['countries', 'regions', 'cities'];

    // A little over a day, so the nightly refresh normally comes first.
    public const int CACHE_SECONDS = 93600;

    // After CACHE_SECONDS crawlers still get the previous lists while a deferred refresh runs.
    public const int STALE_SECONDS = 604800;

    private const string KEY_PREFIX = 'sitemap.v1.';

    // Where Cache::flexible() keeps the time the value was computed.
    private const string CREATED_PREFIX = 'illuminate:cache:flexible:created:';

    public function __construct(private readonly PublicGeography $geography) {}

    public function springsCount(): int
    {
        return $this->remember('springs-count', $this->countSprings(...));
    }

    /** @return list<string> */
    public function placeSlugs(string $type): array
    {
        return $this->remember($type, fn (): array => $this->findPlaceSlugs($type));
    }

    /** Recomputes everything ahead of crawlers, so none waits for it. */
    public function refresh(): void
    {
        $this->put('springs-count', $this->countSprings());

        foreach (self::PLACE_TYPES as $type) {
            $this->put($type, $this->findPlaceSlugs($type));
        }
    }

    private function countSprings(): int
    {
        return $this->geography->visibleSprings()->count();
    }

    /** @return list<string> */
    private function findPlaceSlugs(string $type): array
    {
        return $this->geography->places($type)->select($type.'.slug')->orderBy($type.'.id')
            ->toBase()->pluck('slug')->all();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $compute
     * @return T
     */
    private function remember(string $key, callable $compute): mixed
    {
        return Cache::flexible(self::KEY_PREFIX.$key, [self::CACHE_SECONDS, self::STALE_SECONDS], $compute);
    }

    private function put(string $key, mixed $value): void
    {
        Cache::putMany([
            self::KEY_PREFIX.$key => $value,
            self::CREATED_PREFIX.self::KEY_PREFIX.$key => now()->getTimestamp(),
        ], self::STALE_SECONDS);
    }
}
