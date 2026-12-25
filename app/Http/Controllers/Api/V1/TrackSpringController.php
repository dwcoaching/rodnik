<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SpringResource;
use App\Http\Resources\Api\V1\TrackSpringResource;
use App\Models\Spring;
use App\Models\Track;
use App\Services\Search\TrackCorridor;
use App\Support\PageNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class TrackSpringController extends Controller
{
    public const PER_PAGE = 100;

    /** Sources within 500 m of the track, in the order they come along it. */
    public function index(Request $request, Track $track, TrackCorridor $corridor): AnonymousResourceCollection
    {
        $validated = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:'.PageNumber::MAX]]);
        abort_unless(Storage::disk(Track::GEOMETRY_DISK)->exists($track->geometryPath()), 404);

        try {
            $matches = $corridor->matches(Spring::query()->publicGeography(), $track->track);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['track' => [$exception->getMessage()]]);
        }

        $page = (int) ($validated['page'] ?? 1);
        $chosen = array_slice($matches, ($page - 1) * self::PER_PAGE, self::PER_PAGE, preserve_keys: true);
        $springs = Spring::query()->whereKey(array_keys($chosen))->with(SpringResource::relations())->get()->keyBy('id');

        $items = [];
        foreach ($chosen as $id => $match) {
            if ($springs->has($id)) {
                $items[] = new TrackSpringResource($springs[$id], $match);
            }
        }

        return TrackSpringResource::collection(new LengthAwarePaginator(
            $items, count($matches), self::PER_PAGE, $page, ['path' => $request->url()],
        ));
    }
}
