@use('App\Models\FitnessProfile')
@use('App\Support\FoodCatalog')
@use('App\Support\NutritionTargetEstimator')

@php
    $inputs = $calculation['inputs'];
    $objective = __(NutritionTargetEstimator::OBJECTIVES[$calculation['objective']]);
    $adjustment = $calculation['applied_adjustment_kcal'];
    $metrics = [
        __('Resting energy expenditure (REE)') => FoodCatalog::format($calculation['ree_kcal']).' '.__('kcal'),
        __('Estimated maintenance') => $calculation['maintenance_kcal'].' '.__('kcal'),
        __('Applied calorie adjustment') => ($adjustment > 0 ? '+' : '').$adjustment.' '.__('kcal'),
        __('Fitness objective') => $objective,
    ];
@endphp

<div class="min-w-0 space-y-3">
    <dl class="grid min-w-0 gap-x-4 gap-y-2 sm:grid-cols-2">
        @foreach ($metrics as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                <dd class="text-sm font-semibold tabular-nums">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <flux:text size="sm">
        {{ __('Mifflin–St Jeor inputs: age :age, height :height cm, weight :weight kg, :coefficient equation coefficient.', [
            'age' => $inputs['age'], 'height' => $inputs['height_cm'], 'weight' => $inputs['weight_kg'], 'coefficient' => __($inputs['coefficient'] === 'male' ? 'Male' : 'Female'),
        ]) }}
    </flux:text>
    <flux:text size="sm">
        {{ __('Activity: :level (×:multiplier). Activity multipliers are approximate calculator conventions. Recorded workout calories are excluded.', [
            'level' => __(FitnessProfile::ACTIVITY_LEVELS[$inputs['activity_level']]), 'multiplier' => $calculation['activity_multiplier'],
        ]) }}
    </flux:text>
    <flux:text size="sm">{{ __('Starting protein uses :protein g/kg. The calculator allocates :fat% of energy to fat and assigns the remainder to carbohydrates.', [
        'protein' => $calculation['initial_protein_per_kg'], 'fat' => $calculation['fat_energy_percent'],
    ]) }}</flux:text>
    @if ($calculation['protein_adjusted'])
        <flux:text size="sm">{{ __('Protein adjusted from :initial g to :final g to keep the macronutrient distribution within the calculator limits.', [
            'initial' => FoodCatalog::format($calculation['initial_protein_g']), 'final' => $calculation['outputs']['protein_g'],
        ]) }}</flux:text>
    @endif
</div>
