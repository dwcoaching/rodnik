<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateReportAction;
use App\Actions\Springs\PostSpringsAction;
use App\Actions\UploadReportPhotoAction;
use App\Models\Report;
use App\Models\Spring;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class TelegramWaterController
{
    private const REVIEWERS = [1, 3]; // Ilia Romashkov and Andrew Kolpakov

    private const MEDIA = 'telegram-water/media-20261212';

    private function photosFor(array $item): array
    {
        $manifest = Storage::disk('local')->json(self::MEDIA.'/manifest.json');
        abort_unless(isset($manifest['posts'], $manifest['files']), 503, 'Telegram archive unavailable.');
        $photos = [];
        foreach ($item['messages'] as $message) {
            // The ferry post is linked solely for the dates of the other January stops.
            if ($message === '94691' && $message !== $item['post']) {
                continue;
            }
            foreach ($manifest['posts'][$message]['photos'] ?? [] as $id) {
                $photos[$id] = [
                    'path' => Storage::disk('local')->path(self::MEDIA.'/images/'.$id.'.jpg'),
                    'hash' => $manifest['files'][$id]['sha256'],
                ];
            }
        }

        return $photos;
    }

    private function validPhoto(array $photo): bool
    {
        return is_readable($photo['path']) && hash_equals($photo['hash'], hash_file('sha256', $photo['path']));
    }

    private function queue(): array
    {
        $authors = Storage::disk('local')->json(self::MEDIA.'/authors.json') ?? [];
        $items = [];
        foreach (file(resource_path('data/telegram-water.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with($line, '#')) {
                continue;
            }
            [$posts, $date, $target, $area, $state, $en, $rawQuotes, $visit, $type, $conditions, $location] = array_pad(explode('|', $line), 11, '');
            [$postLat, $postLon] = explode(',', $location);
            $tags = explode(',', $conditions);
            $quality = array_values(array_intersect($tags, ['good', 'uncertain', 'bad']))[0] ?? '';
            [$visitedAt, $dateNote] = match (true) {
                str_contains($visit, '/') => [
                    explode('/', $visit)[1],
                    'Trip dates '.str_replace('/', ' to ', $visit).'. The last day is an estimate. Clear it if you prefer no date.',
                ],
                str_starts_with($visit, '~') => [substr($visit, 1), 'Approximate visit date based on the wording of the post.'],
                $visit === '-' || $visit === '' => [$date, 'Using the original Telegram date because the visit day was not specified.'],
                default => [$visit, 'Visit day from the original message.'],
            };
            $messages = explode('+', $posts);
            $post = $messages[0];
            $region = str_starts_with($area, 'Datça') ? 'Datça' : (str_starts_with($area, 'Caria') ? 'Carian Trail' : 'Lycian Way');
            $quotes = json_decode($rawQuotes, true, flags: JSON_THROW_ON_ERROR);
            $ru = implode("\n\n", array_map(fn ($parts) => implode("\n[…]\n", $parts), $quotes));
            // Keep the primary post last for duplicate detection in published().
            $links = array_diff(array_keys($quotes), [$post]);
            $links[] = $post;
            $url = implode("\n", array_map(fn ($id) => 'https://t.me/LikyaYoluinfo/'.$id, $links));
            // A linked reply may supply the observation while the main post only supplies a map.
            $names = array_unique(array_filter(array_intersect_key($authors, $quotes)));
            $byline = $names ? implode(', ', $names).' · ' : '';
            $creditEn = $byline."From the Telegram group “Ликийская тропа онлайн” (posted {$date})";
            $creditRu = $byline."Из чата «Ликийская тропа онлайн» в Telegram (публикация от {$date})";
            $key = $post.'-'.str_replace(['.', ','], ['_', '-'], $target);
            $items[$key] = compact('postLat', 'postLon', 'quotes', 'messages', 'post', 'date', 'target', 'area', 'state', 'en', 'ru', 'visitedAt', 'dateNote', 'tags', 'quality', 'type', 'region', 'url', 'creditEn', 'creditRu');
        }
        return $items;
    }

    private function sources(array $item)
    {
        $query = Spring::query()->publicGeography();
        if (! $item['type']) {
            $ids = explode(',', $item['target']);
            return $query->whereIn('id', $ids)->get()->sortBy(fn ($s) => array_search($s->id, $ids))->keyBy('id');
        }
        [$lat, $lon] = array_map('floatval', explode(',', $item['target']));
        return $query->whereBetween('latitude', [$lat-.002, $lat+.002])
            ->whereBetween('longitude', [$lon-.0025, $lon+.0025])
            ->selectRaw('springs.*, ROUND(SQRT(POW((latitude-?)*111100, 2)+POW((longitude-?)*89600, 2))) AS distance', [$lat, $lon])
            ->orderBy('distance')->get()->filter(fn ($source) => $source->distance <= 180)->keyBy('id');
    }

    // One Telegram post can describe several distinct sources.
    private function published()
    {
        return Report::query()->whereIn('user_id', self::REVIEWERS)->with('user:id,name')->where('comment', 'like', '%https://t.me/LikyaYoluinfo/%')
            ->get(['id', 'user_id', 'spring_id', 'comment'])->groupBy(function ($report) {
                preg_match('~https://t\.me/LikyaYoluinfo/(\d+)$~', trim($report->comment), $match);
                return $match[1] ?? '';
            });
    }

    private const DISMISSED = 'telegram-water/dismissed';

    private function reviewStatus(array $items): array
    {
        $published = $this->published();
        $done = [];
        foreach ($items as $id => $row) {
            if (! $published->has($row['post'])) {
                continue;
            }
            $ids = $row['type'] ? $this->sources($row)->keys()->all() : explode(',', $row['target']);
            $match = $published[$row['post']]->first(fn ($r) => in_array($r->spring_id, $ids));
            if ($match) {
                $done[$id] = $match;
            }
        }
        $files = Storage::disk('local')->files(self::DISMISSED);
        $dismissed = array_intersect_key(array_flip(array_map('basename', $files)), $items);
        $dismissed = array_diff_key($dismissed, $done);

        return [$done, $dismissed, array_diff_key($items, $done, $dismissed)];
    }

    private function nextPending(array $pending, string $key, array $items): ?string
    {
        $keys = array_keys($items);
        $pos = array_search($key, $keys, true);
        foreach (array_merge(array_slice($keys, $pos + 1), array_slice($keys, 0, $pos)) as $id) {
            if (isset($pending[$id])) {
                return $id;
            }
        }

        return null;
    }

    private function filters(Request $request): array
    {
        $region = $request->string('region')->toString();
        $match = $request->string('match')->toString();
        abort_unless(in_array($region, ['', 'Lycian Way', 'Datça', 'Carian Trail'], true)
            && in_array($match, ['', 'easy', 'review', 'absent'], true), 404);

        return array_filter(compact('region', 'match'));
    }

    private function filteredQueue(array $items, array $filters): array
    {
        $region = $filters['region'] ?? '';
        $items = array_filter($items, fn ($row) => ! $region || $region === $row['region']
            || ($region === 'Carian Trail' && $row['region'] === 'Datça'));

        // Resolve the curated Rodnik IDs in one query. Only coordinate pins need a radius lookup.
        $ids = collect($items)->reject(fn ($row) => $row['type'])
            ->flatMap(fn ($row) => explode(',', $row['target']))->unique();
        $available = Spring::query()->publicGeography()->whereIn('id', $ids)->pluck('id')->all();
        $counts = ['easy' => 0, 'review' => 0, 'absent' => 0];
        foreach ($items as $id => $row) {
            if ($row['type']) {
                $sources = $this->sources($row);
                $match = match (true) {
                    $sources->isEmpty() => 'absent',
                    $sources->count() === 1 && $sources->first()->distance <= 25 => 'easy',
                    default => 'review',
                };
            } else {
                $matches = array_intersect(explode(',', $row['target']), $available);
                $match = count($matches) === 1 ? 'easy' : 'review';
            }
            $counts[$match]++;
            $items[$id]['match'] = $match;
        }

        if (isset($filters['match'])) {
            $items = array_filter($items, fn ($row) => $row['match'] === $filters['match']);
        }

        return [$items, $counts];
    }

    private function passages(array $quotes): array
    {
        $originals = Storage::disk('local')->json(self::MEDIA.'/text.json') ?? [];
        $passages = [];
        foreach ($quotes as $id => $parts) {
            $remaining = $originals[$id] ?? implode("\n[…]\n", $parts);
            foreach ($parts as $part) {
                [$before, $remaining] = explode($part, $remaining, 2);
                $passages[$id][] = [false, mb_strlen($before) > 160
                    ? mb_substr($before, 0, 70).' … '.mb_substr($before, -70)
                    : $before];
                $passages[$id][] = [true, $part];
            }
            $passages[$id][] = [false, mb_substr($remaining, 0, 90).(mb_strlen($remaining) > 90 ? '…' : '')];
        }

        return $passages;
    }

    public function index(Request $request)
    {
        $reviewer = $request->user();
        abort_unless(in_array($reviewer->id, self::REVIEWERS, true), 403);
        $filters = $this->filters($request);
        [$items, $counts] = $this->filteredQueue($this->queue(), $filters);
        if (! $items) {
            return redirect()->route('telegram-water', array_diff_key($filters, ['match' => true]))
                ->with('emptyFilter', 'No drafts in this category for the selected route. Showing all matches.');
        }
        [$done, $dismissed, $pending] = $this->reviewStatus($items);
        $key = $request->string('item')->toString() ?: array_key_first($pending ?: $items);
        $item = $items[$key] ?? abort(404);
        $passages = $this->passages($item['quotes']);
        $next = $this->nextPending($pending, $key, $items);
        $sources = $this->sources($item);
        foreach ($sources as $source) {
            $source->distance = (int) round(hypot(
                ($source->latitude - $item['postLat']) * 111100,
                ($source->longitude - $item['postLon']) * 111100 * cos(deg2rad((float) $item['postLat']))
            ));
        }
        $sources->load(['visibleReports' => fn ($q) => $q->orderByDesc('visited_at')]);
        $photos = [];
        if (isset($pending[$key])) {
            foreach ($this->photosFor($item) as $id => $photo) {
                // Keep unpublished photos inside the authenticated, no-store response.
                $photos[$id] = $this->validPhoto($photo)
                    ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents($photo['path']))
                    : null;
            }
        }

        return response()->view('admin.telegram-water', compact('reviewer', 'passages', 'items', 'item', 'key', 'filters', 'counts', 'sources', 'done', 'dismissed', 'pending', 'next', 'photos'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $key, CreateReportAction $createReport, PostSpringsAction $createSpring, UploadReportPhotoAction $uploadPhoto)
    {
        $user = $request->user();
        abort_unless(in_array($user->id, self::REVIEWERS, true), 403);
        $items = $this->queue();
        $item = $items[$key] ?? abort(404);
        $filters = $this->filters($request);
        $path = self::DISMISSED.'/'.$key;
        $disk = Storage::disk('local');

        if ($request->has('decision')) {
            $request->validate(['decision' => 'required|in:dismiss,restore']);
            [$items] = $this->filteredQueue($items, $filters);
            abort_unless(isset($items[$key]), 409);
            [$done, , $pending] = $this->reviewStatus($items);
            abort_if(isset($done[$key]), 409);

            if ($request->input('decision') === 'restore') {
                abort_unless($disk->delete($path), 500);

                return redirect()->route('telegram-water', $filters + ['item' => $key]);
            }

            abort_unless($disk->put($path, now()->toIso8601String()), 500);
            unset($pending[$key]);
            $next = $this->nextPending($pending, $key, $items);

            return redirect()->route('telegram-water', $filters + ['item' => $next ?? $key])
                ->with('dismissedKey', $key);
        }

        if ($disk->exists($path)) {
            return redirect()->route('telegram-water', $filters + ['item' => $key]);
        }

        $photos = $this->photosFor($item);
        $selected = $request->validate([
            'photos' => ['sometimes', 'array', 'max:'.count($photos)],
            'photos.*' => ['string', 'distinct', Rule::in(array_keys($photos))],
        ])['photos'] ?? [];
        $uploads = [];
        foreach ($photos as $id => $photo) {
            if (! in_array((string) $id, $selected, true)) {
                continue;
            }
            if (! $this->validPhoto($photo)) {
                throw ValidationException::withMessages(['photos' => "Photo #{$id} is missing or damaged. Deselect it or try again."]);
            }
            $uploads[] = new UploadedFile($photo['path'], "telegram-{$id}.jpg", 'image/jpeg', null, true);
        }

        $data = $request->validate([
            'en' => 'required|string|max:3000',
            'visited_at' => 'nullable|date_format:Y-m-d|before_or_equal:'.$item['date'],
            'state' => 'nullable|in:running,dripping,dry,notfound',
            'quality' => 'nullable|in:good,uncertain,bad',
            'access_limited' => 'sometimes|boolean',
            'littered' => 'sometimes|boolean',
            'broken' => 'sometimes|boolean',
            'target' => 'required|string',
            'confirm_new' => 'required_if:target,new|accepted_if:target,new',
            'type' => ['required_if:target,new', Rule::in(Spring::TYPES)],
        ]);
        // Browsers submit textarea line breaks as CRLF, while the preview uses LF.
        $data['en'] = str_replace("\r\n", "\n", $data['en']);
        $comment = implode("\n", [
            $item['creditEn'], $data['en'], '',
            $item['creditRu'], $item['ru'], '',
            $item['url'],
        ]);
        // Lock the same rows for both reviewers before checking for duplicate reports.
        $written = [];
        try {
            DB::transaction(function () use ($user, $item, $data, $comment, $createReport, $createSpring, $uploads, $uploadPhoto, &$written) {
                User::query()->whereKey(self::REVIEWERS)->orderBy('id')->lockForUpdate()->get(['id']);
                $sources = $this->sources($item);
                if ($this->published()->get($item['post'], collect())->whereIn('spring_id', $sources->keys())->isNotEmpty()) {
                    throw ValidationException::withMessages(['target' => 'This observation has already been published.']);
                }
                if ($data['target'] === 'new') {
                    abort_unless($item['type'], 422);
                    if ($sources->contains(fn ($s) => $s->distance <= 25)) {
                        throw ValidationException::withMessages(['target' => 'A source is within 25 m. Check the existing pin.']);
                    }
                    [$latitude, $longitude] = explode(',', $item['target']);
                    $spring = $createSpring($user, ['latitude' => $latitude, 'longitude' => $longitude, 'type' => $data['type']]);
                } else {
                    $spring = $sources->get($data['target']) ?? abort(422);
                }
                $report = $createReport($user, $spring, ['comment' => $comment, 'timezone' => 'Europe/Istanbul'] + $data);
                foreach ($uploads as $file) {
                    $photo = $uploadPhoto($user, $report, ['photo' => $file]);
                    $written[] = $photo->filename;
                    if (! Storage::disk('photos')->exists($photo->filename)) {
                        throw ValidationException::withMessages(['photos' => 'Photo storage failed. Nothing was published.']);
                    }
                }
            });
        } catch (\Throwable $exception) {
            // Filesystem writes are outside the database transaction.
            if ($written) {
                Storage::disk('photos')->delete($written);
            }
            throw $exception;
        }

        if ($data['target'] === 'new') {
            unset($filters['match']);
        }

        return redirect()->route('telegram-water', $filters + ['item' => $key]);
    }
}
