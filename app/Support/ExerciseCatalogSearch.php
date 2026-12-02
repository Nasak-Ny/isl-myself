<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

final class ExerciseCatalogSearch
{
    public const DEFAULTS = ['search' => '', 'source' => 'all', 'equipment' => '', 'muscle' => '', 'role' => 'any'];

    /** @return array<string, list<mixed>> */
    public static function rules(bool $includeArchived): array
    {
        $sources = ['all', 'shared', 'personal'];
        if ($includeArchived) {
            $sources[] = 'archived';
        }

        return [
            'filterInput' => ['required', 'array:search,source,equipment,muscle,role'],
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.source' => ['required', 'string', Rule::in($sources)],
            'filterInput.equipment' => ['nullable', 'string', Rule::in(array_keys(ExerciseClassification::EQUIPMENT))],
            'filterInput.muscle' => ['nullable', 'string', Rule::in(array_keys(ExerciseClassification::MUSCLES))],
            'filterInput.role' => ['required', 'string', Rule::in(['any', 'primary', 'secondary'])],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'filterInput' => __('Filters'), 'filterInput.search' => __('Search exercises'),
            'filterInput.source' => __('Catalog'), 'filterInput.equipment' => __('Equipment'),
            'filterInput.muscle' => __('Muscle group'), 'filterInput.role' => __('Muscle involvement'),
        ];
    }

    /**
     * @param  array{search?: ?string, source: string, equipment?: ?string, muscle?: ?string, role: string}  $filter
     * @return array{search: string, source: string, equipment: string, muscle: string, role: string}
     */
    public static function normalize(array $filter): array
    {
        return [
            'search' => trim($filter['search'] ?? ''), 'source' => $filter['source'],
            'equipment' => $filter['equipment'] ?? '', 'muscle' => $filter['muscle'] ?? '',
            'role' => $filter['role'],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, Exercise>
     */
    public static function paginate(User $user, array $filters, string $pageName = 'page'): LengthAwarePaginator
    {
        $query = Exercise::query()->readableBy($user)->with('muscles');
        match ($filters['source']) {
            'shared' => $query->whereNull('user_id')->whereNull('archived_at'),
            'personal' => $query->where('user_id', $user->id)->whereNull('archived_at'),
            'archived' => $query->where('user_id', $user->id)->whereNotNull('archived_at'),
            default => $query->whereNull('archived_at'),
        };

        if ($filters['search'] !== '') {
            $needle = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $names) => $names->whereRaw("name LIKE ? ESCAPE '!'", [$needle])
                ->orWhereRaw("name_km LIKE ? ESCAPE '!'", [$needle]));
        }
        if ($filters['equipment'] !== '') {
            $query->where('equipment_type', $filters['equipment']);
        }
        if ($filters['muscle'] !== '') {
            $query->whereHas('muscles', function (Builder $muscles) use ($filters): void {
                $muscles->where('muscle_key', $filters['muscle']);
                if ($filters['role'] !== 'any') {
                    $muscles->where('role', $filters['role']);
                }
            });
        }

        if (app()->isLocale('km')) {
            $query->orderByRaw("COALESCE(NULLIF(name_km, ''), name)");
        } else {
            $query->orderBy('name');
        }

        return $query->orderBy('id')->paginate(15, [
            'id', 'user_id', 'name', 'name_km', 'equipment_type', 'tracking_mode', 'load_convention', 'archived_at',
        ], $pageName);
    }
}
