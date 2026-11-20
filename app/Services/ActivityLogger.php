<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the "who did what" log the owner can read.
 *
 *   ActivityLogger::log('updated', $room, "Room 101", before: $old, after: $room->only([...]));
 */
class ActivityLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function log(string $action, Model $subject, string $description, ?array $before = null, ?array $after = null): ActivityLog
    {
        // Only keep fields that actually changed when both sides are given.
        if ($before !== null && $after !== null) {
            $changed = array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
            $before = array_intersect_key($before, array_flip($changed));
            $after = array_intersect_key($after, array_flip($changed));
        }

        return ActivityLog::query()->create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => strtolower(class_basename($subject)),
            'subject_id' => $subject->getKey(),
            // Group booking + payment entries so a booking's history can be shown on its page.
            'booking_id' => match (true) {
                $subject instanceof Booking => $subject->getKey(),
                $subject instanceof Payment => $subject->booking_id,
                default => null,
            },
            'description' => $description,
            'changes' => ($before === null && $after === null) ? null : ['before' => $before, 'after' => $after],
        ]);
    }
}
