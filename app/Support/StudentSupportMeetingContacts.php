<?php

namespace App\Support;

class StudentSupportMeetingContacts
{
    /** Only show selected contacts from the case's saved referral snapshot. */
    public static function from(array $intake): array
    {
        $contacts = [];
        foreach (['mother', 'father', 'guardian'] as $role) {
            if (!in_array($role, $intake['meeting_with'] ?? [], true)) continue;
            $saved = $role === 'guardian' ? ($intake['guardian'] ?? []) : ($intake['parents'][$role] ?? []);
            $contacts[] = ['role' => ucfirst($role),
                'name_en' => trim((string) ($saved['name_en'] ?? $saved['name'] ?? '')),
                'name_kh' => trim((string) ($saved['name_kh'] ?? '')),
                'phone' => trim((string) ($saved['phone'] ?? '')),
                'relationship' => $role === 'guardian' ? trim((string) ($saved['relationship'] ?? '')) : ''];
        }
        return $contacts;
    }
}
