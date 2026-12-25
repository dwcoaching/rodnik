<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Springs\HideSpringAction;
use App\Actions\Springs\PostSpringsAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SpringResource;
use App\Models\Spring;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class SpringController extends Controller
{
    public const MAX_IDS = 100;

    /**
     * Several sources at once, in the order asked for. One unavailable ID does not fail the rest:
     * it is listed in meta.missing. A merged source is replaced by its target, see meta.redirects.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['ids' => ['bail', 'required', 'string', 'max:2000', 'regex:/\A\d{1,18}(,\d{1,18})*\z/']]);
        $ids = array_values(array_unique(array_map(intval(...), explode(',', $validated['ids']))));
        if (count($ids) > self::MAX_IDS) {
            throw ValidationException::withMessages(['ids' => [sprintf('No more than %d ids per request.', self::MAX_IDS)]]);
        }

        $requested = Spring::query()->whereKey($ids)->get()->keyBy('id');
        $found = [];
        $missing = [];
        $redirects = [];
        foreach ($ids as $id) {
            $spring = $requested->get($id);
            if ($spring !== null && $spring->hidden_at === null && $spring->redirect_to_spring_id !== null) {
                $spring = $spring->visibleMergeTargetForReports();
                if ($spring !== null) {
                    $redirects[$id] = (int) $spring->id;
                }
            }
            if ($spring === null || $spring->hidden_at !== null) {
                $missing[] = $id;

                continue;
            }
            $found[$spring->id] ??= $spring;
        }

        $springs = (new Collection(array_values($found)))->load(SpringResource::relations());

        return SpringResource::collection($springs)
            ->additional(['meta' => ['missing' => $missing, 'redirects' => (object) $redirects]]);
    }

    public function store(Request $request, PostSpringsAction $postSprings): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $spring = $postSprings($user, $request->only(['latitude', 'longitude', 'name', 'type']));
        $spring->refresh()->load(['geoCountry', 'geoRegion', 'nearestCity']);

        return (new SpringResource($spring))->response()->setStatusCode(201);
    }

    public function show(Spring $spring): SpringResource|RedirectResponse
    {
        abort_if($spring->hidden_at !== null, 404);

        if ($spring->redirect_to_spring_id !== null) {
            $target = $spring->visibleMergeTargetForReports();
            abort_if($target === null, 404);

            return redirect()->route('api.v1.springs.show', ['spring' => $target], 308);
        }

        $spring->load(SpringResource::relations());

        return new SpringResource($spring);
    }

    public function destroy(Request $request, Spring $spring, HideSpringAction $hideSpring): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $hideSpring($user, $spring);

        return response()->noContent();
    }
}
