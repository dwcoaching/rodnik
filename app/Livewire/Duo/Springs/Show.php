<?php

declare(strict_types=1);

namespace App\Livewire\Duo\Springs;

use App\Actions\GeocodeSpringAction;
use App\Actions\Springs\UnmergeSpringsAction;
use App\Models\Spring;
use App\Services\Geography\Nearby;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Throwable;

final class Show extends Component
{
    #[Reactive]
    public $springId;

    #[Reactive]
    public $userId;

    public ?int $geocodedSpringId = null;

    public bool $geocodingMatched = false;

    public function render()
    {
        $spring = Spring::with('nearestCity')->findOrFail($this->springId);
        $neighbors = app(Nearby::class)->sources($spring);

        $reports = $spring
            ->reports()
            ->whereNull('from_osm')
            ->orderByRaw('COALESCE(visited_at, created_at) DESC')
            ->orderByDesc('created_at')
            ->with(['user', 'photos', 'translation'])
            ->visible()
            ->get();

        $coordinates = [
            (float) ($spring->longitude),
            (float) ($spring->latitude),
        ];

        return view('livewire.duo.springs.show', compact('reports', 'spring', 'coordinates', 'neighbors'));
    }

    public function annihilate()
    {
        if (Auth::check() && Auth::user()->is_admin) {
            $spring = Spring::find($this->springId);
            $spring->annihilate();

            return $this->redirect(duo_route(), navigate: true);
        }
        abort(403);

    }

    public function hide()
    {
        if (Auth::check() && Auth::user()->is_admin) {
            $spring = Spring::find($this->springId);
            $spring->hide();

            return $this->redirect(duo_route(), navigate: true);
        }
        abort(403);

    }

    public function invalidateTiles()
    {
        if (! Gate::allows('admin')) {
            abort(403);
        }

        $spring = Spring::findOrFail($this->springId);

        $spring->invalidateTiles();

        return $this->redirect(duo_route(['spring' => $this->springId]), navigate: true);
    }

    public function unmerge(UnmergeSpringsAction $action)
    {
        if (! Gate::allows('admin')) {
            abort(403);
        }

        $spring = Spring::findOrFail($this->springId);
        $action($spring);

        return $this->redirect(duo_route(['spring' => $this->springId]), navigate: true);
    }

    public function geocode(GeocodeSpringAction $action): void
    {
        Gate::authorize('admin');

        $spring = Spring::findOrFail($this->springId);
        $this->resetErrorBag('geocoding');
        $this->geocodedSpringId = null;

        try {
            $this->geocodingMatched = $action($spring);
            $this->geocodedSpringId = (int) $spring->id;
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('geocoding', __('ui.spring.geocoding_failed'));
        }
    }
}
