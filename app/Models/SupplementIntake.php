<?php

namespace App\Models;

use Database\Factories\SupplementIntakeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplementIntake extends Model
{
    /** @use HasFactory<SupplementIntakeFactory> */
    use HasFactory;

    protected $hidden = ['creation_token', 'revision'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:3', 'local_date' => 'immutable_date:Y-m-d', 'recorded_at' => 'immutable_datetime', 'revision' => 'integer'];
    }

    /** @return BelongsTo<Supplement, $this> */
    public function supplement(): BelongsTo
    {
        return $this->belongsTo(Supplement::class);
    }

    /** @return BelongsTo<SupplementScheduleWindow, $this> */
    public function scheduleWindow(): BelongsTo
    {
        return $this->belongsTo(SupplementScheduleWindow::class, 'schedule_window_id');
    }
}
