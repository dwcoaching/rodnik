<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Library\HaversineDistance;
use App\Models\Spring;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use stdClass;

/** Match short sections of the route, so a long diagonal track never loads its entire bounding box. */
final class TrackCorridor
{
    public const OFFSET_METERS = 500;

    private const SECTION_METERS = 5000;

    public function __construct(private readonly HaversineDistance $distance) {}

    /**
     * @param  Builder<Spring>  $sources
     * @return array<int, array{along: float, offset: float}> Distances in meters keyed by source ID.
     */
    public function matches(Builder $sources, stdClass $track): array
    {
        $matches = [];
        $batch = [];
        $work = 0;
        $sections = 0;
        foreach ($this->sections($track) as $section) {
            if (++$sections > 5000) {
                throw new InvalidArgumentException('Track too long or fragmented. Split it into stages.');
            }
            $batch[] = $section;
            if (count($batch) === 64) {
                $this->scan($sources, $batch, $matches, $work);
                $batch = [];
            }
        }
        if ($sections === 0) {
            throw new InvalidArgumentException('The track has no line segments.');
        }
        if ($batch !== []) {
            $this->scan($sources, $batch, $matches, $work);
        }

        ksort($matches);
        uasort($matches, static fn (array $a, array $b): int => $a['along'] <=> $b['along']);

        return $matches;
    }

    /**
     * @param  Builder<Spring>  $sources
     * @param  list<array{MapArea, list<array{float,float,float}>}>  $batch
     * @param  array<int, array{along: float, offset: float}>  $matches
     */
    private function scan(Builder $sources, array $batch, array &$matches, int &$work): void
    {
        $candidates = (clone $sources)->where(function (Builder $query) use ($batch): void {
            foreach ($batch as [$area]) {
                $query->orWhereRaw(...$area->sql());
            }
        })->select(['id', 'longitude', 'latitude'])->toBase()->cursor();

        foreach ($candidates as $source) {
            $lat = (float) $source->latitude;
            $lon = (float) $source->longitude;
            $id = (int) $source->id;
            foreach ($batch as [$area, $points]) {
                if (! $area->contains($lat, $lon)) {
                    continue;
                }
                // Bound work for dense zigzag tracks. Never return an incomplete match list.
                $work += count($points);
                if ($work > 10_000_000) {
                    throw new InvalidArgumentException('Too many route comparisons. Narrow the bbox or split the track.');
                }
                $match = $this->nearest($points, $lon, $lat, $matches[$id] ?? null);
                if ($match !== null) {
                    $matches[$id] = $match;
                }
            }
        }
    }

    /**
     * Project onto each line in local meters. The nearest point may be between GPX samples.
     *
     * @param  list<array{float,float,float}>  $points
     * @param  array{along: float, offset: float}|null  $best
     * @return array{along: float, offset: float}|null
     */
    private function nearest(array $points, float $lon, float $lat, ?array $best): ?array
    {
        $scale = deg2rad(1) * 6371000;
        $east = $scale * cos(deg2rad($lat));
        $previous = null;
        foreach ($points as [$x, $y, $along]) {
            $x = (fmod($x - $lon + 540, 360) - 180) * $east;
            $y = ($y - $lat) * $scale;
            if ($previous !== null) {
                [$prevX, $prevY, $prevAlong] = $previous;
                $dx = $x - $prevX;
                $dy = $y - $prevY;
                $length2 = $dx * $dx + $dy * $dy;
                $t = $length2 > 0 ? min(1, max(0, -($prevX * $dx + $prevY * $dy) / $length2)) : 0;
                $offset = hypot($prevX + $t * $dx, $prevY + $t * $dy);
                if ($offset <= self::OFFSET_METERS && ($best === null || $offset < $best['offset'])) {
                    $best = ['along' => $prevAlong + $t * ($along - $prevAlong), 'offset' => $offset];
                }
            }
            $previous = [$x, $y, $along];
        }

        return $best;
    }

    /** @return Generator<int, array{MapArea, list<array{float,float,float}>}> */
    private function sections(stdClass $track): Generator
    {
        $along = 0.0;
        foreach ($track->features as $feature) {
            $lines = match ($feature->geometry->type) {
                'LineString' => [$feature->geometry->coordinates],
                'MultiLineString' => $feature->geometry->coordinates,
                default => [],
            };
            foreach ($lines as $line) {
                // Starting a new line never adds distance across a gap.
                $points = [];
                foreach ($line as $i => [$lon, $lat]) {
                    if ($i === 0) {
                        $points[] = [(float) $lon, (float) $lat, $along];

                        continue;
                    }
                    [$x, $y] = $line[$i - 1];
                    $meters = $this->distance->metersBetweenCoordinates($y, $x, $lat, $lon);
                    $steps = max(1, (int) ceil($meters / self::SECTION_METERS));
                    $delta = fmod($lon - $x + 540, 360) - 180;
                    for ($step = 1; $step <= $steps; $step++) {
                        $along += $meters / $steps;
                        $point = [fmod($x + $delta * $step / $steps + 540, 360) - 180, $y + ($lat - $y) * $step / $steps, $along];
                        $points[] = $point;
                        if ($along - $points[0][2] >= self::SECTION_METERS || count($points) >= 256) {
                            yield $this->section($points);
                            $points = [$point];
                        }
                    }
                }
                if (count($points) > 1) {
                    yield $this->section($points);
                }
            }
        }
    }

    /**
     * @param  list<array{float,float,float}>  $points
     * @return array{MapArea, list<array{float,float,float}>}
     */
    private function section(array $points): array
    {
        [$lon, $lat, $start] = $points[0];
        $range = $points[array_key_last($points)][2] - $start + self::OFFSET_METERS;

        return [MapArea::around($lat, $lon, $range / 1000), $points];
    }
}
