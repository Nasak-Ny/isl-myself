<?php

namespace App\Support;

use App\Models\AdminPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * @phpstan-type Filters array{search: string, status: string, verification: string, onboarding: string, privileges: string}
 */
final class AdminUserDirectory
{
    public const DEFAULT_FILTERS = ['search' => '', 'status' => 'all', 'verification' => 'all', 'onboarding' => 'all', 'privileges' => 'all'];

    public const OPTIONS = [
        'status' => ['all' => 'All statuses', 'active' => 'Active', 'suspended' => 'Suspended'],
        'verification' => ['all' => 'All verification states', 'verified' => 'Verified', 'unverified' => 'Unverified'],
        'onboarding' => ['all' => 'All onboarding states', 'completed' => 'Completed', 'incomplete' => 'Incomplete'],
        'privileges' => ['all' => 'All privileges', 'ordinary' => 'Ordinary accounts', 'admins' => 'Administrators'],
    ];

    private const COLUMNS = ['id', 'name', 'email', 'created_at', 'email_verified_at', 'onboarding_completed_at', 'suspended_at'];

    /**
     * @param  array<string, mixed>  $draft
     * @return Filters
     */
    public function validate(array $draft): array
    {
        $rules = [
            'filters' => ['required', 'array:'.implode(',', array_keys(self::DEFAULT_FILTERS))],
            'filters.search' => ['present', 'nullable', 'string', 'max:255'],
        ];
        foreach (self::OPTIONS as $key => $options) {
            $rules['filters.'.$key] = ['required', 'string', Rule::in(array_keys($options))];
        }

        $filters = Validator::make(['filters' => $draft], $rules)->validate()['filters'];
        $filters['search'] = trim($filters['search'] ?? '');

        return $filters;
    }

    /**
     * @param  Filters  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->accounts();
        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $id = ctype_digit($term) ? filter_var(ltrim($term, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            $needle = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            $query->where(function (Builder $group) use ($id, $needle): void {
                $group->whereRaw("name LIKE ? ESCAPE '!'", [$needle])->orWhereRaw("email LIKE ? ESCAPE '!'", [$needle]);
                if ($id !== false) {
                    $group->orWhereKey($id);
                }
            });
        }

        foreach (['status' => ['suspended_at', 'active'], 'verification' => ['email_verified_at', 'unverified'], 'onboarding' => ['onboarding_completed_at', 'incomplete']] as $filter => [$column, $nullValue]) {
            if ($filters[$filter] !== 'all') {
                $query->whereNull($column, not: $filters[$filter] !== $nullValue);
            }
        }

        if ($filters['privileges'] === 'admins') {
            $query->whereHas('adminPermissions', $this->knownCapabilities(...));
        } elseif ($filters['privileges'] === 'ordinary') {
            $query->whereDoesntHave('adminPermissions', $this->knownCapabilities(...));
        }

        return $query->latest('created_at')->latest('id')->paginate(15);
    }

    public function find(int $id): User
    {
        return $this->accounts()->addSelect('auth_version')->findOrFail($id);
    }

    /** @return Builder<User> */
    private function accounts(): Builder
    {
        return User::query()->select(self::COLUMNS)->withExists('adminPermissions')
            ->with(['adminPermissions' => fn ($permissions) => $permissions->select(['id', 'user_id', 'capability'])->orderBy('capability')]);
    }

    /** @param Builder<AdminPermission> $query */
    private function knownCapabilities(Builder $query): void
    {
        $values = array_map(fn (AdminCapability $capability): string => strtoupper(bin2hex($capability->value)), AdminCapability::cases());
        // Compare exact bytes on both SQLite and MariaDB, including case and trailing spaces.
        $query->whereIn(DB::raw('HEX(capability)'), $values);
    }
}
