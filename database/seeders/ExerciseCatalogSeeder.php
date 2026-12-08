<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Support\ExerciseClassification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ExerciseCatalogSeeder extends Seeder
{
    /** Entries list English name, Khmer name, equipment, primary muscles, and secondary muscles. */
    private const EXERCISES = [
        'incline-barbell-bench-press' => ['Incline barbell bench press', 'ចុចទ្រូងលើកៅអីផ្អៀងដោយដងដែក', 'barbell', ['chest'], ['shoulders', 'triceps']],
        'incline-plate-loaded-chest-press' => ['Incline plate-loaded machine chest press', 'ចុចទ្រូងផ្អៀងដោយម៉ាស៊ីនបំពាក់ថាសទម្ងន់', 'plate_loaded_machine', ['chest'], ['shoulders', 'triceps']],
        'incline-dumbbell-press' => ['Incline dumbbell press', 'ចុចទ្រូងផ្អៀងដោយដុំដែកដៃ', 'dumbbell', ['chest'], ['shoulders', 'triceps']],
        'flat-barbell-bench-press' => ['Flat barbell bench press', 'ចុចទ្រូងលើកៅអីរាបដោយដងដែក', 'barbell', ['chest'], ['shoulders', 'triceps']],
        'flat-dumbbell-bench-press' => ['Flat dumbbell bench press', null, 'dumbbell', ['chest'], ['shoulders', 'triceps']],
        'push-up' => ['Push-up', 'អាវ៉ង់', 'bodyweight', ['chest'], ['shoulders', 'triceps', 'abdominals']],
        'pec-deck' => ['Pec deck fly', null, 'selectorized_machine', ['chest'], ['shoulders']],
        'standing-cable-fly' => ['Standing cable chest fly', null, 'cable', ['chest'], ['shoulders']],
        'dumbbell-chest-fly' => ['Dumbbell chest fly', null, 'dumbbell', ['chest'], ['shoulders']],
        'selectorized-chest-press' => ['Selectorized machine chest press', null, 'selectorized_machine', ['chest'], ['shoulders', 'triceps']],
        'lat-pulldown' => ['Lat pulldown', 'ទាញរបារចុះសម្រាប់សាច់ដុំខ្នងចំហៀង', 'selectorized_machine', ['lats'], ['biceps', 'upper_back', 'forearms']],
        'neutral-grip-lat-pulldown' => ['Neutral-grip lat pulldown', null, 'selectorized_machine', ['lats'], ['biceps', 'upper_back', 'forearms']],
        'pull-up' => ['Pull-up', 'ទាញខ្លួនឡើងលើរបារ', 'bodyweight', ['lats'], ['biceps', 'upper_back', 'forearms']],
        'assisted-pull-up' => ['Machine-assisted pull-up', 'ទាញខ្លួនឡើងដោយម៉ាស៊ីនជំនួយ', 'selectorized_machine', ['lats'], ['biceps', 'upper_back', 'forearms']],
        'weighted-pull-up' => ['Weighted pull-up', 'ទាញខ្លួនឡើងដោយបន្ថែមទម្ងន់', 'bodyweight', ['lats'], ['biceps', 'upper_back', 'forearms']],
        'barbell-row' => ['Bent-over barbell row', 'ទាញដងដែកដោយឱនខ្លួន', 'barbell', ['upper_back', 'lats'], ['biceps', 'forearms', 'lower_back']],
        'single-arm-dumbbell-row' => ['Single-arm dumbbell row', null, 'dumbbell', ['lats', 'upper_back'], ['biceps', 'forearms']],
        'seated-cable-row' => ['Seated cable row', 'អង្គុយទាញខ្សែសម្រាប់ខ្នង', 'cable', ['upper_back', 'lats'], ['biceps', 'forearms']],
        'chest-supported-plate-loaded-row' => ['Chest-supported plate-loaded row', null, 'plate_loaded_machine', ['upper_back', 'lats'], ['biceps', 'forearms']],
        'straight-arm-cable-pulldown' => ['Straight-arm cable pulldown', null, 'cable', ['lats'], ['shoulders']],
        'dumbbell-shoulder-press' => ['Dumbbell shoulder press', 'រុញដុំដែកដៃឡើងលើសម្រាប់ស្មា', 'dumbbell', ['shoulders'], ['triceps']],
        'machine-shoulder-press' => ['Machine shoulder press', 'រុញម៉ាស៊ីនសម្រាប់ស្មា', 'selectorized_machine', ['shoulders'], ['triceps']],
        'dumbbell-lateral-raise' => ['Dumbbell lateral raise', 'លើកដុំដែកដៃទៅចំហៀង', 'dumbbell', ['shoulders'], ['traps']],
        'dumbbell-rear-delt-fly' => ['Dumbbell rear delt fly', null, 'dumbbell', ['shoulders'], ['upper_back', 'traps']],
        'barbell-overhead-press' => ['Standing barbell overhead press', null, 'barbell', ['shoulders'], ['triceps', 'abdominals']],
        'smith-shoulder-press' => ['Smith machine shoulder press', null, 'smith_machine', ['shoulders'], ['triceps']],
        'rope-face-pull' => ['Rope face pull', null, 'cable', ['shoulders', 'upper_back'], ['traps', 'biceps']],
        'cable-lateral-raise' => ['Cable lateral raise', null, 'cable', ['shoulders'], ['traps']],
        'barbell-curl' => ['Barbell curl', 'ពត់កែងដៃដោយដងដែក', 'barbell', ['biceps'], ['forearms']],
        'dumbbell-curl' => ['Dumbbell curl', 'ពត់កែងដៃដោយដុំដែកដៃ', 'dumbbell', ['biceps'], ['forearms']],
        'dumbbell-hammer-curl' => ['Dumbbell hammer curl', null, 'dumbbell', ['biceps', 'forearms'], []],
        'machine-preacher-curl' => ['Machine preacher curl', null, 'selectorized_machine', ['biceps'], ['forearms']],
        'cable-biceps-curl' => ['Cable biceps curl', null, 'cable', ['biceps'], ['forearms']],
        'barbell-reverse-curl' => ['Barbell reverse curl', null, 'barbell', ['forearms'], ['biceps']],
        'dumbbell-wrist-curl' => ['Dumbbell wrist curl', null, 'dumbbell', ['forearms'], []],
        'incline-dumbbell-curl' => ['Incline dumbbell curl', null, 'dumbbell', ['biceps'], ['forearms']],
        'cable-triceps-pushdown' => ['Cable triceps pushdown', 'រុញរបារខ្សែចុះសម្រាប់សាច់ដុំក្រោយដៃ', 'cable', ['triceps'], []],
        'rope-triceps-pushdown' => ['Rope triceps pushdown', 'រុញខ្សែពួរចុះសម្រាប់សាច់ដុំក្រោយដៃ', 'cable', ['triceps'], []],
        'overhead-rope-extension' => ['Overhead rope triceps extension', null, 'cable', ['triceps'], []],
        'lying-barbell-triceps-extension' => ['Lying barbell triceps extension', null, 'barbell', ['triceps'], []],
        'close-grip-barbell-bench-press' => ['Close-grip barbell bench press', null, 'barbell', ['triceps', 'chest'], ['shoulders']],
        'barbell-squat' => ['Barbell squat', 'អង្គុយចុះឡើងដោយដងដែក', 'barbell', ['quadriceps', 'glutes'], ['adductors', 'lower_back', 'abdominals']],
        'plate-loaded-leg-press' => ['Leg press (plate-loaded)', 'រុញជើងដោយម៉ាស៊ីនបំពាក់ថាសទម្ងន់', 'plate_loaded_machine', ['quadriceps', 'glutes'], ['adductors']],
        'selectorized-leg-press' => ['Leg press (selectorized)', 'រុញជើងដោយម៉ាស៊ីនជ្រើសទម្ងន់', 'selectorized_machine', ['quadriceps', 'glutes'], ['adductors']],
        'leg-extension' => ['Leg extension', 'លាតជង្គង់ដោយម៉ាស៊ីន', 'selectorized_machine', ['quadriceps'], []],
        'seated-leg-curl' => ['Leg curl (seated)', 'ពត់ជង្គង់ដោយម៉ាស៊ីនក្នុងទីតាំងអង្គុយ', 'selectorized_machine', ['hamstrings'], ['calves']],
        'lying-leg-curl' => ['Leg curl (lying)', null, 'selectorized_machine', ['hamstrings'], ['calves']],
        'barbell-romanian-deadlift' => ['Romanian deadlift (barbell)', 'ដេដលីហ្វរ៉ូម៉ានីដោយដងដែក', 'barbell', ['hamstrings', 'glutes'], ['lower_back', 'forearms']],
        'dumbbell-romanian-deadlift' => ['Romanian deadlift (dumbbell)', null, 'dumbbell', ['hamstrings', 'glutes'], ['lower_back', 'forearms']],
        'dumbbell-split-squat' => ['Dumbbell split squat', null, 'dumbbell', ['quadriceps', 'glutes'], ['adductors', 'abdominals']],
        'standing-calf-raise' => ['Standing machine calf raise', null, 'selectorized_machine', ['calves'], []],
        'barbell-hip-thrust' => ['Barbell hip thrust', 'រុញត្រគាកឡើងដោយដងដែក', 'barbell', ['glutes'], ['hamstrings']],
        'kettlebell-goblet-squat' => ['Kettlebell goblet squat', null, 'kettlebell', ['quadriceps', 'glutes'], ['adductors', 'abdominals']],
        'machine-hip-abduction' => ['Machine hip abduction', null, 'selectorized_machine', ['abductors', 'glutes'], []],
        'machine-hip-adduction' => ['Machine hip adduction', null, 'selectorized_machine', ['adductors'], []],
        'band-lateral-walk' => ['Resistance-band lateral walk', null, 'resistance_band', ['abductors', 'glutes'], ['quadriceps']],
        'plank' => ['Plank', 'ផ្លែង', 'bodyweight', ['abdominals'], ['obliques', 'glutes']],
        'side-plank' => ['Side plank', 'ផ្លែងចំហៀង', 'bodyweight', ['obliques'], ['abdominals', 'abductors']],
        'dead-bug' => ['Dead bug', null, 'bodyweight', ['abdominals'], ['obliques']],
        'cable-crunch' => ['Cable crunch', null, 'cable', ['abdominals'], ['obliques']],
        'hanging-knee-raise' => ['Hanging knee raise', null, 'bodyweight', ['abdominals'], ['obliques', 'forearms']],
        'cable-pallof-press' => ['Cable Pallof press', null, 'cable', ['obliques', 'abdominals'], []],
    ];

    private const TRACKING_OVERRIDES = [
        'assisted-pull-up' => ['tracking_mode' => 'weight_reps', 'load_convention' => 'assisted_weight'],
        'weighted-pull-up' => ['tracking_mode' => 'weight_reps', 'load_convention' => 'added_weight'],
        'plank' => ['tracking_mode' => 'duration', 'load_convention' => null],
        'side-plank' => ['tracking_mode' => 'duration', 'load_convention' => null],
    ];

    private const GUIDANCE = [
        'incline-barbell-bench-press' => ['Set up on an incline bench with your feet stable. Lower the bar under control toward your upper chest, then press it back up.', 'Bouncing the bar or letting your feet shift.'],
        'push-up' => ['Place your hands on the floor and keep your trunk steady. Lower your chest under control, then press back up.', 'Letting your hips sag or reaching toward the floor with only your head.'],
        'seated-cable-row' => ['Sit with your feet supported. Pull the handle toward your torso, then return it slowly.', 'Rocking backward to move the handle.'],
        'dumbbell-lateral-raise' => ['With soft elbows, lift the dumbbells out to your sides with control, then lower them.', 'Swinging your trunk to start the raise.'],
        'rope-triceps-pushdown' => ['Keep your upper arms close to your torso. Extend your elbows to move the rope down, then return under control.', 'Moving your shoulders and torso to finish the pushdown.'],
        'leg-extension' => ['Adjust the seat so your knees align with the pivot. Extend your knees smoothly, then lower the pad under control.', 'Using momentum to swing the pad upward.'],
        'barbell-romanian-deadlift' => ['Keep a slight bend in your knees. Hinge at your hips with the bar close to your legs, then stand up.', 'Letting the bar drift away from your legs.'],
        'plank' => ['Support yourself on your forearms and toes. Keep your trunk steady and breathe during the hold.', 'Holding your breath or letting your hips sag.'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::EXERCISES as $key => $entry) {
                [$name, $khmer, $equipment, $primary, $secondary] = $entry;
                $tracking = self::TRACKING_OVERRIDES[$key] ?? ExerciseClassification::suggested($equipment);
                $exercise = Exercise::query()->whereNull('user_id')->firstOrNew(['catalog_key' => $key]);
                if ($exercise->exists) {
                    continue;
                }
                $exercise->forceFill([
                    'catalog_key' => $key,
                    'name' => $name, 'name_km' => $khmer,
                    'equipment_type' => $equipment,
                    ...$tracking,
                    'instructions' => self::GUIDANCE[$key][0] ?? null,
                    'common_mistakes' => self::GUIDANCE[$key][1] ?? null,
                ])->save();
                $exercise->syncMuscles(array_fill_keys($primary, 'primary') + array_fill_keys($secondary, 'secondary'));
            }
        });
    }
}
