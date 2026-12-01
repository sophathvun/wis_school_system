<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

class StudentIdBookCodes
{
    public const REGENERATE = 'reports.student-id-books-moeys.regenerate';

    public static function canRegenerate(?User $user, ?int $campus): bool
    {
        if (!$user || !$campus) return false;
        if ($user->isSuperAdmin()) return true;
        return $user->accessibleCampuses()->whereKey($campus)->exists()
            && $user->hasPermission('reports.view',$campus)
            && $user->hasPermission('reports.student-id-books-moeys.view',$campus)
            && $user->hasPermission(self::REGENERATE,$campus);
    }

    public static function version(Collection $rows): string
    {
        return hash('sha256',$rows->map(fn($row)=>[(int)$row->id,$row->id_book_list_no])->values()->toJson());
    }
}
