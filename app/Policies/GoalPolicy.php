<?php

namespace App\Policies;

use App\Models\Goal;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\OnboardingStep;
use Illuminate\Auth\Access\Response;

class GoalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, Goal $goal): Response
    {
        return $goal->user_id === $user->id && $goal->domain_key === FeatureRegistry::HEALTH_FITNESS && $this->viewAny($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function createDuringOnboarding(User $user): bool
    {
        return OnboardingStep::Goal->permitsRecording($user);
    }

    public function update(User $user, Goal $goal): Response
    {
        return $this->view($user, $goal);
    }
}
