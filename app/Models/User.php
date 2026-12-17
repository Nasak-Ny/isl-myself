<?php

namespace App\Models;

use App\Support\AccountEligibility;
use App\Support\AdminCapability;
use App\Support\OnboardingStep;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $locale
 * @property int $onboarding_step
 * @property Carbon|null $onboarding_completed_at
 * @property Carbon|null $eligibility_acknowledged_at
 * @property string|null $eligibility_policy_version
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $suspended_at
 * @property int $auth_version
 * @property string|null $deletion_identity
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserProfile|null $profile
 * @property-read UserPreference $preferences
 * @property-read FitnessProfile|null $fitnessProfile
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'auth_version', 'deletion_identity'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public const FIRST_ONBOARDING_STEP = OnboardingStep::Welcome->value;

    public const FINAL_ONBOARDING_STEP = OnboardingStep::Summary->value;

    protected $attributes = [
        'onboarding_step' => self::FIRST_ONBOARDING_STEP,
        'auth_version' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->deletion_identity ??= (string) Str::uuid();
        });
    }

    public function hasCompletedOnboarding(): bool
    {
        return $this->onboarding_completed_at !== null;
    }

    public function hasAcknowledgedEligibility(): bool
    {
        return $this->eligibility_acknowledged_at !== null
            && $this->eligibility_policy_version === AccountEligibility::POLICY_VERSION;
    }

    public function acknowledgeEligibility(): static
    {
        return $this->forceFill([
            'eligibility_acknowledged_at' => now(),
            'eligibility_policy_version' => AccountEligibility::POLICY_VERSION,
        ]);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function currentOnboardingStep(): int
    {
        return OnboardingStep::tryFrom($this->onboarding_step)->value
            ?? ($this->onboarding_step < self::FIRST_ONBOARDING_STEP ? self::FIRST_ONBOARDING_STEP : self::FINAL_ONBOARDING_STEP);
    }

    public function preferredLocale(): ?string
    {
        return $this->locale !== null && array_key_exists($this->locale, config('app.supported_locales'))
            ? $this->locale
            : null;
    }

    /** @return HasMany<AdminPermission, $this> */
    public function adminPermissions(): HasMany
    {
        return $this->hasMany(AdminPermission::class);
    }

    /** @return list<AdminCapability> */
    public function adminCapabilities(): array
    {
        $capabilities = [];
        foreach ($this->adminPermissions()->useWritePdo()->orderBy('capability')->pluck('capability') as $value) {
            if (is_string($value) && ($capability = AdminCapability::tryFrom($value)) !== null) {
                $capabilities[] = $capability;
            }
        }

        return $capabilities;
    }

    public function hasAdminCapability(AdminCapability $capability): bool
    {
        return in_array($capability, $this->adminCapabilities(), true);
    }

    /** @return HasOne<UserProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /** @return HasOne<FitnessProfile, $this> */
    public function fitnessProfile(): HasOne
    {
        return $this->hasOne(FitnessProfile::class);
    }

    /** @return HasMany<BodyMeasurement, $this> */
    public function bodyMeasurements(): HasMany
    {
        return $this->hasMany(BodyMeasurement::class);
    }

    /** @return HasMany<ProgressPhoto, $this> */
    public function progressPhotos(): HasMany
    {
        return $this->hasMany(ProgressPhoto::class);
    }

    /** @return HasMany<FitnessPhase, $this> */
    public function fitnessPhases(): HasMany
    {
        return $this->hasMany(FitnessPhase::class);
    }

    /** @return HasMany<Goal, $this> */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    /** @return HasMany<Exercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(Exercise::class);
    }

    /** @return HasMany<Food, $this> */
    public function foods(): HasMany
    {
        return $this->hasMany(Food::class);
    }

    /** @return HasMany<FoodServing, $this> */
    public function foodServings(): HasMany
    {
        return $this->hasMany(FoodServing::class);
    }

    /** @return HasMany<FoodDiaryEntry, $this> */
    public function foodDiaryEntries(): HasMany
    {
        return $this->hasMany(FoodDiaryEntry::class);
    }

    /** @return HasMany<MealTemplate, $this> */
    public function mealTemplates(): HasMany
    {
        return $this->hasMany(MealTemplate::class);
    }

    /** @return HasMany<Recipe, $this> */
    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class);
    }

    /** @return HasMany<NutritionTarget, $this> */
    public function nutritionTargets(): HasMany
    {
        return $this->hasMany(NutritionTarget::class);
    }

    /** @return HasMany<JournalEntry, $this> */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /** @return HasMany<WorkoutProgram, $this> */
    public function workoutPrograms(): HasMany
    {
        return $this->hasMany(WorkoutProgram::class);
    }

    /** @return HasMany<WorkoutSession, $this> */
    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    /** @return HasMany<CardioActivity, $this> */
    public function cardioActivities(): HasMany
    {
        return $this->hasMany(CardioActivity::class);
    }

    /** @return HasMany<RecoveryEntry, $this> */
    public function recoveryEntries(): HasMany
    {
        return $this->hasMany(RecoveryEntry::class);
    }

    /** @return HasMany<Habit, $this> */
    public function habits(): HasMany
    {
        return $this->hasMany(Habit::class);
    }

    /** @return HasMany<Supplement, $this> */
    public function supplements(): HasMany
    {
        return $this->hasMany(Supplement::class);
    }

    /** @return HasOne<UserPreference, $this> */
    public function preferences(): HasOne
    {
        return $this->hasOne(UserPreference::class)->withDefault();
    }

    /** @return HasMany<UserFeaturePreference, $this> */
    public function featurePreferences(): HasMany
    {
        return $this->hasMany(UserFeaturePreference::class);
    }

    public function displayName(): string
    {
        return $this->profile->display_name ?? $this->name;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'auth_version' => 'integer',
            'onboarding_step' => 'integer',
            'onboarding_completed_at' => 'datetime',
            'eligibility_acknowledged_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(?string $name = null): string
    {
        $initials = Str::initials($name ?? $this->displayName(), true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
