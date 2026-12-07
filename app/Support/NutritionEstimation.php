<?php

namespace App\Support;

use App\Models\BodyMeasurement;
use App\Models\FitnessProfile;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * @phpstan-import-type Inputs from NutritionTargetEstimator
 * @phpstan-import-type Snapshot from NutritionTargetEstimator
 *
 * @phpstan-type Review array{date: string, calculation: Snapshot}
 */
final class NutritionEstimation
{
    public const MIN_AGE = 19;

    public const MAX_AGE = 78;

    public const HEIGHT_BOUNDS = ['100', '250'];

    private const FIELDS = ['age', 'height', 'weight', 'coefficient', 'activity_level', 'eligible', 'objective', 'resistance_training'];

    private const MEASUREMENT_RULES = ['bail', 'required', 'string', 'regex:/\A[0-9]{1,4}(?:\.[0-9]{1,3})?\z/'];

    public function __construct(private FeatureRegistry $registry, private NutritionTargetEstimator $estimator) {}

    /** @return array{draft: array<string, mixed>, units: string, measurement_date: ?string} */
    public function defaults(User $owner): array
    {
        $today = $owner->preferences->localDate();
        $units = $owner->preferences->measurement_system;
        $age = $this->knownAge($owner, $today);
        $visible = $this->registry->visibleTo($owner);
        $fitness = isset($visible[FeatureRegistry::FITNESS_PROFILE]) && $owner->can('access-fitness')
            ? $owner->fitnessProfile()->first(['height_cm', 'activity_level']) : null;
        $weight = isset($visible[FeatureRegistry::BODY_PROGRESS]) && Gate::forUser($owner)->allows('viewAny', BodyMeasurement::class)
            ? $owner->bodyMeasurements()->where('measurement_date', '<=', $today->toDateString())->whereNotNull('weight_kg')
                ->recent()->first(['id', 'user_id', 'weight_kg', 'measurement_date']) : null;
        if ($weight !== null && Gate::forUser($owner)->denies('view', $weight)) {
            $weight = null;
        }

        $height = $fitness?->height_cm;
        $measuredWeight = $weight?->weight_kg;
        if ($height !== null && (BigDecimal::of($height)->isLessThan(self::HEIGHT_BOUNDS[0]) || BigDecimal::of($height)->isGreaterThan(self::HEIGHT_BOUNDS[1]))) {
            $height = null;
        }

        return [
            'units' => $units,
            'measurement_date' => $weight?->measurement_date->toDateString(),
            'draft' => [
                'age' => $age === null ? '' : (string) $age,
                'height' => $height === null ? '' : FitnessMeasurementUnits::forDisplay($height, 'circumference', $units, self::HEIGHT_BOUNDS),
                'weight' => $measuredWeight === null ? '' : FitnessMeasurementUnits::forDisplay($measuredWeight, 'weight', $units, FitnessMeasurementUnits::WEIGHT_BOUNDS),
                'coefficient' => '',
                'activity_level' => $fitness->activity_level ?? '',
                'eligible' => false,
                'objective' => '',
                'resistance_training' => false,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return Inputs
     */
    public function information(User $owner, #[SensitiveParameter] array $draft, string $units, CarbonImmutable $today): array
    {
        $knownAge = $this->knownAge($owner, $today);
        if ($knownAge !== null && ($knownAge < self::MIN_AGE || $knownAge > self::MAX_AGE)) {
            $this->unavailable();
        }

        $validated = Validator::make(['estimateDraft' => $draft], [
            'estimateDraft' => ['required', 'array:'.implode(',', self::FIELDS)],
            'estimateDraft.age' => ['bail', 'required', 'integer', 'between:'.self::MIN_AGE.','.self::MAX_AGE],
            'estimateDraft.height' => self::MEASUREMENT_RULES,
            'estimateDraft.weight' => self::MEASUREMENT_RULES,
            'estimateDraft.coefficient' => ['required', 'string', Rule::in(['male', 'female'])],
            'estimateDraft.activity_level' => ['required', 'string', Rule::in(array_keys(FitnessProfile::ACTIVITY_LEVELS))],
            'estimateDraft.eligible' => ['required', 'boolean:strict'],
        ], [
            'estimateDraft.array' => __('Review your calculator information and try again.'),
            'regex' => __('Enter a decimal number with up to three decimal places.'),
        ], [
            'estimateDraft.age' => __('Age in completed years'), 'estimateDraft.height' => __('Height'),
            'estimateDraft.weight' => __('Body weight'), 'estimateDraft.coefficient' => __('Equation coefficient'),
            'estimateDraft.activity_level' => __('Activity level'), 'estimateDraft.eligible' => __('Eligibility confirmation'),
        ])->validate()['estimateDraft'];

        if (! $validated['eligible']) {
            $this->unavailable();
        }

        return [
            'age' => (int) $validated['age'],
            'height_cm' => $this->measurement($validated['height'], 'height', 'circumference', $units, self::HEIGHT_BOUNDS),
            'weight_kg' => $this->measurement($validated['weight'], 'weight', 'weight', $units, FitnessMeasurementUnits::WEIGHT_BOUNDS),
            'coefficient' => $validated['coefficient'], 'activity_level' => $validated['activity_level'],
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return Review
     */
    public function review(User $owner, #[SensitiveParameter] array $draft, string $units): array
    {
        if ($owner->preferences->measurement_system !== $units) {
            throw ValidationException::withMessages(['estimation' => __('Your measurement units changed. Close and reopen the calculator.')]);
        }
        $today = $owner->preferences->localDate();
        $inputs = $this->information($owner, $draft, $units, $today);
        $validated = Validator::make(['estimateDraft' => $draft], [
            'estimateDraft.objective' => ['required', 'string', Rule::in(array_keys(NutritionTargetEstimator::OBJECTIVES))],
            'estimateDraft.resistance_training' => ['sometimes', 'required', 'boolean:strict'],
        ], [], [
            'estimateDraft.objective' => __('Fitness objective'), 'estimateDraft.resistance_training' => __('Resistance training confirmation'),
        ])->validate()['estimateDraft'];

        $objective = $validated['objective'];
        if ($objective === 'muscle_gain' && ($validated['resistance_training'] ?? false) !== true) {
            $this->unavailable();
        }

        $calculation = $this->estimator->estimate($inputs, $objective);
        if ($calculation === null) {
            $this->unavailable();
        }

        return ['date' => $today->toDateString(), 'calculation' => $calculation];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  Review  $reviewed
     * @return Review
     */
    public function confirm(User $owner, #[SensitiveParameter] array $draft, string $units, array $reviewed): array
    {
        $review = $this->review($owner, $draft, $units);
        if ($review !== $reviewed) {
            throw ValidationException::withMessages(['estimation' => __('The estimate changed. Calculate and review it again before applying it.')]);
        }

        return $review;
    }

    private function knownAge(User $owner, CarbonImmutable $today): ?int
    {
        $birthDate = $owner->profile()->toBase()->value('date_of_birth');
        if ($birthDate === null) {
            return null;
        }

        if (! is_string($birthDate)) {
            return -1;
        }
        $localBirthDate = CarbonImmutable::parse($birthDate, $today->getTimezone());

        return $localBirthDate->isAfter($today) ? -1 : $localBirthDate->diff($today)->y;
    }

    /** @param array{string, string} $bounds */
    private function measurement(string $value, string $field, string $quantity, string $units, array $bounds): string
    {
        $canonical = FitnessMeasurementUnits::toCanonical($value, $quantity, $units);
        if ($canonical->isLessThan($bounds[0]) || $canonical->isGreaterThan($bounds[1])) {
            throw ValidationException::withMessages(['estimateDraft.'.$field => FitnessMeasurementUnits::entryHint($quantity, $units, $bounds)]);
        }

        return (string) $canonical->strippedOfTrailingZeros();
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages([
            'estimation' => __('Automatic nutrition estimation is not suitable for your current circumstances. You can continue using manual nutrition targets or consult a qualified healthcare professional.'),
        ]);
    }
}
