<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ProgressPhotoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $photo_date */
final class ProgressPhoto extends Model
{
    /** @use HasFactory<ProgressPhotoFactory> */
    use HasFactory;

    public const ANGLES = ['front', 'side', 'back', 'other'];

    protected $hidden = ['storage_key', 'submission_token', 'submission_hash'];

    protected $attributes = ['revision' => 0];

    /** @return array<string, string> */
    public static function angleLabels(): array
    {
        return ['front' => 'Front view', 'side' => 'Side view', 'back' => 'Back view', 'other' => 'Other angle'];
    }

    protected function casts(): array
    {
        return ['photo_date' => 'immutable_date:Y-m-d', 'revision' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
