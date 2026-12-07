<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\JournalEntryFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $journal_date
 * @property string $content
 * @property int $revision
 */
#[Hidden(['content'])]
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use HasFactory;

    public const EARLIEST_DATE = '1000-01-01';

    public const CONTENT_LIMIT = 10000;

    protected $attributes = ['revision' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['journal_date' => 'immutable_date:Y-m-d', 'revision' => 'integer'];
    }

    /** @return Attribute<never, DateTimeInterface|string> */
    protected function journalDate(): Attribute
    {
        return Attribute::set(fn (DateTimeInterface|string $date): string => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<string> */
    public static function dateRules(string $presence = 'required'): array
    {
        return ['bail', $presence, 'string', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST_DATE];
    }

    public function preview(): string
    {
        return Str::limit(Str::squish($this->content), 160);
    }
}
