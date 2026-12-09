<?php

namespace App\Policies;

use App\Models\BodyMeasurement;
use App\Models\User;
use App\Support\OnboardingStep;
use Illuminate\Auth\Access\Response;

class BodyMeasurementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('access-fitness');
    }

    public function view(User $user, BodyMeasurement $bodyMeasurement): Response
    {
        return $bodyMeasurement->user_id === $user->id && $this->viewAny($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function createDuringOnboarding(User $user): bool
    {
        return OnboardingStep::Measurements->permitsRecording($user);
    }

    public function update(User $user, BodyMeasurement $bodyMeasurement): Response
    {
        return $this->view($user, $bodyMeasurement);
    }

    public function correctDate(User $user, BodyMeasurement $bodyMeasurement): Response
    {
        return $this->update($user, $bodyMeasurement);
    }

    public function delete(User $user, BodyMeasurement $bodyMeasurement): Response
    {
        return $this->update($user, $bodyMeasurement);
    }
}
