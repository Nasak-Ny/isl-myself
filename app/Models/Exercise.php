<?php

namespace App\Models;

use Database\Factories\ExerciseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'equipment_type', 'tracking_mode', 'load_convention', 'instructions', 'common_mistakes'])]
class Exercise extends Model
{
    /** @use HasFactory<ExerciseFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'archived_at' => 'immutable_datetime',
            'demonstration_reviewed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ExerciseMuscle, $this> */
    public function muscles(): HasMany
    {
        return $this->hasMany(ExerciseMuscle::class)->orderBy('muscle_key');
    }

    /** @param Builder<Exercise> $query */
    #[Scope]
    protected function readableBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->where(fn (Builder $shared) => $shared->whereNull('user_id')->whereNull('archived_at'))
            ->orWhere('user_id', $user->id));
    }

    /** @param Builder<Exercise> $query */
    #[Scope]
    protected function referenceableBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $visible) => $visible->whereNull('user_id')->orWhere('user_id', $user->id));
    }

    /** @return array{tracking_mode: string, load_convention: ?string, equipment_type: string} */
    public function recordingConfiguration(): array
    {
        return [
            'tracking_mode' => $this->tracking_mode,
            'load_convention' => $this->load_convention,
            'equipment_type' => $this->equipment_type,
        ];
    }

    public function isShared(): bool
    {
        return $this->user_id === null;
    }

    public function displayName(string $locale): string
    {
        return $locale === 'km' && $this->isShared() && filled($this->name_km) ? $this->name_km : $this->name;
    }

    public function displayInstructions(string $locale): ?string
    {
        return $locale === 'km' && $this->isShared() && filled($this->instructions_km) ? $this->instructions_km : $this->instructions;
    }

    public function displayCommonMistakes(string $locale): ?string
    {
        return $locale === 'km' && $this->isShared() && filled($this->common_mistakes_km) ? $this->common_mistakes_km : $this->common_mistakes;
    }

    /** @param array<string, string> $roles */
    public function syncMuscles(array $roles): void
    {
        $this->muscles()->whereNotIn('muscle_key', array_keys($roles))->delete();
        $rows = [];
        foreach ($roles as $muscle => $role) {
            $rows[] = ['exercise_id' => $this->id, 'muscle_key' => $muscle, 'role' => $role];
        }
        ExerciseMuscle::query()->upsert($rows, ['exercise_id', 'muscle_key'], ['role']);
        $this->unsetRelation('muscles');
    }

    public function snapshot(): string
    {
        $this->loadMissing('muscles');

        $metadata = $this->getRawOriginal();
        ksort($metadata);

        return hash('sha256', serialize([$metadata, $this->muscles->pluck('role', 'muscle_key')->all()]));
    }
}
