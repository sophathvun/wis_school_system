<?php

namespace App\Support;

final class AttendanceEntryWindow
{
    /** Blank attendance can be added today or during the preceding seven calendar days. */
    public static function recent(string $date): bool
    {
        $today = now('Asia/Bangkok');
        return $date <= $today->toDateString() && $date >= $today->copy()->subDays(7)->toDateString();
    }
}
