<?php

namespace App\Models;

use Database\Factories\UserProfileFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['display_name', 'date_of_birth', 'gender', 'bio'])]
class UserProfile extends Model
{
    /** @use HasFactory<UserProfileFactory> */
    use HasFactory;

    public const GENDERS = ['male', 'female'];

    public const EARLIEST_BIRTH_DATE = '1000-01-01';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['date_of_birth' => 'immutable_date:Y-m-d'];
    }

    /** @return Attribute<never, DateTimeInterface|string|null> */
    protected function dateOfBirth(): Attribute
    {
        return Attribute::set(
            fn (DateTimeInterface|string|null $date): ?string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date,
        );
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
