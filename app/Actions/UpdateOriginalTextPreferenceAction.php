<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Saves whether a user reads translated comments in the original or in translation.
 */
final class UpdateOriginalTextPreferenceAction
{
    public function __invoke(User $actor, User $user, array $attributes): User
    {
        $this->authorize($actor, $user);
        $validated = $this->validate($attributes);

        return $this->execute($user, $validated);
    }

    public function authorize(User $actor, User $user): void
    {
        Gate::forUser($actor)->allowIf(fn (User $actor): bool => $actor->is($user));
    }

    /**
     * @return array{show_original: bool}
     */
    public function validate(array $attributes): array
    {
        $validated = Validator::validate($attributes, [
            'show_original' => ['required', 'boolean'],
        ]);

        return ['show_original' => filter_var($validated['show_original'], FILTER_VALIDATE_BOOLEAN)];
    }

    /**
     * @param  array{show_original: bool}  $validated
     */
    public function execute(User $user, array $validated): User
    {
        $user->forceFill(['prefers_original_text' => $validated['show_original']])->save();

        return $user;
    }
}
