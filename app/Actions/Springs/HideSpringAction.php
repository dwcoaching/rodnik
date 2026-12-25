<?php

declare(strict_types=1);

namespace App\Actions\Springs;

use App\Models\Spring;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class HideSpringAction
{
    public function __invoke(User $user, Spring $spring): Spring
    {
        $this->authorize($user, $spring);

        // Repeating the request is safe, even if somebody contributed before the first one.
        if ($spring->hidden_at !== null) {
            return $spring;
        }

        $this->validate($user, $spring);

        return $this->execute($spring);
    }

    public function authorize(User $user, Spring $spring): void
    {
        Gate::forUser($user)->authorize('delete', $spring);
    }

    public function validate(User $user, Spring $spring): void
    {
        abort_if($spring->hasContributionsBeyond($user), 409, __('ui.actions.spring_has_other_contributions'));
    }

    public function execute(Spring $spring): Spring
    {
        $spring->hide();

        return $spring;
    }
}
