<?php

namespace App\Support;

use App\Models\User;

class DisciplineDashboardWidgets
{
    public const GROUP = 'Discipline & Counselling';

    public static function definitions(): array
    {
        $cards = [
            'open' => ['Open Discipline Cases', 'ti-folders', 'blue', 'table'],
            'today_cases' => ["Today's Discipline Cases", 'ti-calendar-check', 'green', 'table'],
            'students' => ['Students Receiving Support', 'ti-users', 'green', 'stat_card'],
            'overdue' => ['Overdue Case Reviews', 'ti-clock-exclamation', 'pink', 'stat_card'],
            'today' => ["Today's Appointments Count", 'ti-calendar-event', 'purple', 'stat_card'],
            'start' => ['Start with the Student', 'ti-school', 'blue', 'table'],
            'care' => ['Care & Confidentiality', 'ti-shield-check', 'green', 'table'],
            'appointments' => ["Today's Appointments", 'ti-calendar-event', 'purple', 'table'],
            'upcoming' => ['Upcoming Appointments', 'ti-calendar-time', 'purple', 'table'],
            'staff_total' => ['Discipline Staff Summary', 'ti-users', 'green', 'stat_card'],
            'staff_campuses' => ['Discipline Staff by Campus', 'ti-building-community', 'blue', 'table'],
            'directory' => ['Discipline & Counselling Staff Directory', 'ti-address-book', 'blue', 'table'],
        ];

        return collect($cards)->map(function ($card, $key) {
            [$name, $icon, $color, $type] = $card;
            return compact('name', 'icon', 'color', 'type') + [
                'code' => 'discipline_'.$key,
                'description' => $name.' within your permitted records and dashboard filters.',
                'permission_code' => 'student-discipline.view', 'status' => true,
            ];
        })->values()->all();
    }

    public static function isDiscipline(string $code): bool
    {
        return in_array($code, array_column(self::definitions(), 'code'), true);
    }

    public static function visible(User $user, string $code): bool
    {
        if (!self::isDiscipline($code)) return true;
        return isset(ProgramWorkspace::available($user)['wis']) && count(StudentSupportPermissions::campuses($user)) > 0;
    }
}
