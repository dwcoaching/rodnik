<?php

declare(strict_types=1);

namespace App\Services\Geography;

use App\Models\City;
use App\Models\Spring;
use App\Services\Search\MapArea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class Nearby
{
    /** @return Collection<int, City> */
    public function settlements(City $city): Collection
    {
        $cities = City::query()->whereKeyNot($city->id)->where('is_active', true)
            ->withCount(['springs as sources_count' => fn (Builder $query) => $query
                ->whereNull('hidden_at')->whereNull('redirect_to_spring_id')])
            ->having('sources_count', '>', 0);
        $this->nearest($cities, $city, 50);

        return $cities->get();
    }

    /** @return Collection<int, Spring> */
    public function sources(Spring $spring): Collection
    {
        $springs = Spring::query()->publicGeography()->whereKeyNot($spring->id)
            ->select(['id', 'name', 'type']);
        $this->nearest($springs, $spring, 10);

        return $springs->get();
    }

    public function direction(City $from, City $to): string
    {
        $delta = deg2rad($to->longitude - $from->longitude);
        $a = deg2rad($from->latitude);
        $b = deg2rad($to->latitude);
        $bearing = atan2(sin($delta) * cos($b), cos($a) * sin($b) - sin($a) * cos($b) * cos($delta));

        return __('geography.directions.'.((int) round(rad2deg($bearing) / 45 + 8) % 8));
    }

    /**
     * Limit the distance calculation to the indexed area around the center.
     *
     * @template T of City|Spring
     *
     * @param  Builder<T>  $query
     */
    private function nearest(Builder $query, City|Spring $center, int $km): void
    {
        $lat = (float) $center->latitude;
        $lon = (float) $center->longitude;
        MapArea::around($lat, $lon, $km)->constrain($query);

        $query->selectRaw('6371 * ACOS(LEAST(1, GREATEST(-1,
            SIN(RADIANS(?)) * SIN(RADIANS(latitude)) +
            COS(RADIANS(?)) * COS(RADIANS(latitude)) * COS(RADIANS(longitude - ?))
        ))) AS distance_km', [$lat, $lat, $lon])
            ->having('distance_km', '<=', $km)
            ->orderBy('distance_km')->orderBy('id')->limit(6);
    }
}
