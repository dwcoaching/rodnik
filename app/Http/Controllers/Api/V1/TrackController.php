<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\StoreTrackAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTrackRequest;
use App\Http\Resources\Api\V1\TrackResource;
use App\Services\Search\GpxTrack;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class TrackController extends Controller
{
    /** Public route: with a bearer token the track is saved to that account, otherwise as a guest's. */
    public function store(StoreTrackRequest $request, GpxTrack $gpx, StoreTrackAction $storeTrack): JsonResponse
    {
        $user = $request->user('sanctum');
        if ($user === null && $request->bearerToken() !== null) {
            // Saving as a guest instead would quietly lose the track from the account.
            throw new AuthenticationException;
        }

        try {
            $json = $gpx->read($request->file('gpx'));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['gpx' => [$exception->getMessage()]]);
        }

        $track = $storeTrack($user, [
            'hash' => hash('sha256', $json),
            'track' => $json,
            'name' => $request->validated('name'),
        ]);

        return (new TrackResource($track))->response()
            ->setStatusCode($track->wasRecentlyCreated ? 201 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
