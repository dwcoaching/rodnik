<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Spring;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A full source with its place on a track. */
final class TrackSpringResource extends JsonResource
{
    /** @param  array{along: float, offset: float}  $match  Meters from the start of the track and from its line. */
    public function __construct(Spring $spring, private readonly array $match)
    {
        parent::__construct($spring);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new SpringResource($this->resource))->toArray($request),
            'track' => [
                'along_m' => (int) round($this->match['along']),
                'offset_m' => (int) round($this->match['offset']),
            ],
        ];
    }
}
