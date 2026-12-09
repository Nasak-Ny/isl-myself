<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

final class SiblingOrder
{
    /**
     * @template TChild of Model
     * @template TParent of Model
     *
     * @param  HasMany<TChild, TParent>  $siblings
     * @param  TChild  $record
     */
    public static function move(HasMany $siblings, Model $record, int|string $destination, string $error = 'program'): bool
    {
        $position = $record->getAttribute('position');
        $count = $siblings->count();

        if (is_string($destination)) {
            abort_unless(in_array($destination, ['up', 'down'], true), 404);
            $target = $position + ($destination === 'up' ? -1 : 1);
            if ($target < 1 || $target > $count) {
                return false;
            }
        } else {
            if ($destination < 0 || $destination >= $count) {
                throw ValidationException::withMessages([$error => __('Choose a position within this list.')]);
            }
            $target = $destination + 1;
        }

        if ($position === $target) {
            return false;
        }

        $step = $target > $position ? -1 : 1;
        $between = $siblings->whereBetween('position', [min($position, $target), max($position, $target)])
            ->where('position', '!=', $position)
            ->reorder('position', $step === -1 ? 'asc' : 'desc')
            ->get();

        // Vacate the source slot, then shift each sibling into the slot just freed.
        $record::withoutTimestamps(function () use ($record, $between, $step, $target): void {
            $record->forceFill(['position' => 0])->save();
            foreach ($between as $sibling) {
                $sibling->forceFill(['position' => $sibling->getAttribute('position') + $step])->save();
            }
            $record->forceFill(['position' => $target])->save();
        });

        return true;
    }

    /**
     * @template TChild of Model
     * @template TParent of Model
     *
     * @param  HasMany<TChild, TParent>  $siblings
     * @param  TChild  $record
     */
    public static function remove(HasMany $siblings, Model $record, int $position): void
    {
        $record->delete();
        foreach ($siblings->where('position', '>', $position)->get() as $following) {
            $following->decrement('position');
        }
    }
}
