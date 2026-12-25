<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Track;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TrackResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $track = $this->resource;

        if (! $track instanceof Track) {
            return [];
        }

        return [
            'token' => $track->token,
            'name' => $track->name,
            'distance_km' => (float) ($track->summary['distance_km'] ?? 0),
            'springs_url' => route('api.v1.tracks.springs.index', ['track' => $track]),
        ];
    }
}
