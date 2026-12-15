<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\StoreTrackAction;
use App\Models\Track;
use App\Services\Search\GpxTrack;
use App\Services\Search\MapArea;
use App\Services\Search\SourceSearch;
use App\Support\PageNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

final class AgentController extends Controller
{
    public function index(): View
    {
        $guide = Str::markdown(view('agents.guide')->render(), ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return view('agents.index', ['guide' => $guide, 'indexable' => true]);
    }

    public function guide(): Response
    {
        return $this->text(view('agents.guide')->render());
    }

    public function sources(Request $request, SourceSearch $search): Response
    {
        $validator = Validator::make($request->query(), [
            'bbox' => ['sometimes', 'required', 'string', 'max:150'],
            'track' => ['sometimes', 'required', 'string', 'regex:/\A[a-zA-Z0-9]{10}\z/'],
            'has_reports' => ['sometimes', 'required', 'string', 'in:0,1'],
            'compact' => ['sometimes', 'required', 'string', 'in:0,1'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.PageNumber::MAX],
        ]);
        if ($validator->fails()) {
            return $this->text($validator->errors()->first(), 422);
        }

        $params = $validator->validated();
        $area = isset($params['bbox']) ? MapArea::parse($params['bbox']) : null;
        if (isset($params['bbox']) && ! $area) {
            return $this->text('Invalid bbox. Use west,south,east,north in decimal degrees.', 422);
        }

        $track = null;
        if (isset($params['track'])) {
            $track = Track::where('token', $params['track'])->first();
            if (! $track || ! Storage::disk(Track::GEOMETRY_DISK)->exists($track->geometryPath())) {
                return $this->text('Track unavailable or expired. Upload the GPX again.', 404);
            }
        }

        $reported = ($params['has_reports'] ?? '0') === '1';
        $compact = ($params['compact'] ?? '0') === '1';
        $page = (int) ($params['page'] ?? 1);
        try {
            $result = $search->search($area, $track, $reported, $page, $compact);
        } catch (InvalidArgumentException $exception) {
            return $this->text($exception->getMessage(), 422);
        }

        if ($page > $result['pages']) {
            return $this->text("Page outside search results. The last page is {$result['pages']}.", 404);
        }

        // Commas stay readable, so an agent can copy or edit the link.
        $link = fn (array $change): string => str_replace('%2C', ',', route('agents.sources', array_filter(
            [...$params, ...$change],
            fn (mixed $value, string $key): bool => $value !== null && ! ($key === 'page' && $value === 1),
            ARRAY_FILTER_USE_BOTH,
        )));

        return $this->text(view('agents.results', [...$result, ...compact('area', 'track', 'compact')] + [
            'reportedOnly' => $reported,
            'next' => $page < $result['pages'] ? $link(['page' => $page + 1]) : null,
            'previous' => $page > 1 ? $link(['page' => $page - 1]) : null,
            'reportedUrl' => $result['reportedPages'] ? $link(['has_reports' => '1', 'page' => null]) : null,
            'compactUrl' => ! $compact && $result['pages'] > 1 ? $link(['compact' => '1', 'page' => null]) : null,
        ])->render());
    }

    public function upload(Request $request, GpxTrack $gpx, StoreTrackAction $store): JsonResponse
    {
        try {
            $data = Validator::make($request->allFiles(), ['gpx' => ['required', 'file', 'max:10240']])->validate();
            $json = $gpx->read($data['gpx']);
            $track = $store(null, ['hash' => hash('sha256', $json), 'track' => $json]);
        } catch (InvalidArgumentException|ValidationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $token = $track->getRouteKey();

        return response()->json([
            'token' => $token,
            'sources_url' => route('agents.sources', ['track' => $token]),
        ], $track->wasRecentlyCreated ? 201 : 200)->header('Cache-Control', 'no-store');
    }

    private function text(string $body, int $status = 200): Response
    {
        return response(mb_trim($body)."\n", $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }
}
