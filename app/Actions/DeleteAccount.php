<?php

namespace App\Actions;

use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\AccountDeletionLedger;
use App\Support\AccountResetTokens;
use App\Support\ProgressPhotoFiles;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SensitiveParameter;

class DeleteAccount
{
    public function __construct(private AccountDeletionLedger $ledger, private ProgressPhotoFiles $photos) {}

    public function delete(int $accountId, int $authenticationVersion, #[SensitiveParameter] string $password): bool
    {
        $db = (new User)->getConnection();

        return $db->transaction(function () use ($db, $accountId, $authenticationVersion, $password): bool {
            $user = User::query()->lockForUpdate()->find($accountId);
            if ($user === null) {
                return false;
            }
            if ($user->isSuspended() || ! $user->hasVerifiedEmail() || $user->auth_version !== $authenticationVersion) {
                throw ValidationException::withMessages(['account' => __('Your account access changed. Sign in again to continue.')]);
            }
            if ($user->adminPermissions()->lockForUpdate()->first(['id']) !== null) {
                throw ValidationException::withMessages(['account' => __('Revoke all administrative permissions from the operator console before deleting this account.')]);
            }
            if (! Hash::check($password, $user->getAuthPassword())) {
                throw ValidationException::withMessages(['password' => trans('auth.password')]);
            }

            $this->deleteLocked($db, $user);

            return true;
        }, attempts: 3);
    }

    public function deleteRestoredAccount(int $accountId, string $reference): void
    {
        if (! app()->runningInConsole() || ! app()->environment('restore')) {
            throw new RuntimeException('Account deletion replay requires the isolated restore environment.');
        }

        $db = (new User)->getConnection();
        $db->transaction(function () use ($db, $accountId, $reference): void {
            $user = User::query()->lockForUpdate()->find($accountId);
            if ($user !== null && hash_equals(AccountDeletionLedger::accountReference($user), $reference)) {
                $this->deleteLocked($db, $user);
            }
        }, attempts: 3);
    }

    private function deleteLocked(Connection $db, User $user): void
    {
        $this->ensureSafeCascades($db, $user->id);

        $broker = Password::broker(config()->string('fortify.passwords'));
        $tokens = $broker instanceof PasswordBroker ? $broker->getRepository() : null;
        if (! $tokens instanceof AccountResetTokens || $tokens->getConnection() !== $db) {
            throw new RuntimeException('The password token store is not on the account database connection.');
        }
        if (config('session.driver') === 'database' && DB::connection(config('session.connection')) !== $db) {
            throw new RuntimeException('The session store is not on the account database connection.');
        }

        $keys = array_values($user->progressPhotos()->get(['storage_key'])
            ->map(fn (ProgressPhoto $photo): string => $photo->storage_key)->all());
        $this->photos->queuePurge($db, $keys);
        $this->ledger->recordPhotos($db, $keys);
        $this->ledger->recordAccount($db, $user);
        $tokens->delete($user);
        $db->table(config()->string('session.table'))->where('user_id', $user->id)->delete();
        if ($user->delete() !== true) {
            throw new RuntimeException('The account deletion was cancelled before commit.');
        }
    }

    private function ensureSafeCascades(Connection $db, int $accountId): void
    {
        // The other cascades are owned through one parent or only clear nullable references.
        $foreignServing = $db->table('food_servings')
            ->join('foods', 'foods.id', '=', 'food_servings.food_id')->where('foods.user_id', $accountId)
            ->where(fn (Builder $owner) => $owner->whereNull('food_servings.user_id')->orWhere('food_servings.user_id', '<>', $accountId))
            ->lockForUpdate()->first(['food_servings.id']);

        $foreignPhaseLink = $db->table('fitness_phase_goal')
            ->join('goals', 'goals.id', '=', 'fitness_phase_goal.goal_id')
            ->join('fitness_phases', 'fitness_phases.id', '=', 'fitness_phase_goal.fitness_phase_id')
            ->where(fn (Builder $links) => $links
                ->where(fn (Builder $ownedGoal) => $ownedGoal->where('goals.user_id', $accountId)->where('fitness_phases.user_id', '<>', $accountId))
                ->orWhere(fn (Builder $ownedPhase) => $ownedPhase->where('fitness_phases.user_id', $accountId)->where('goals.user_id', '<>', $accountId)))
            ->lockForUpdate()->first(['fitness_phase_goal.goal_id']);

        if ($foreignServing !== null || $foreignPhaseLink !== null) {
            throw ValidationException::withMessages(['account' => __('Some linked records require operator review before your account can be deleted.')]);
        }
    }
}
