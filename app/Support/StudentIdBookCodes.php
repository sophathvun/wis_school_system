<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

class StudentIdBookCodes
{
    public const REGENERATE = 'reports.student-id-books-moeys.regenerate';
    public const GENERATE = 'reports.student-id-books-moeys.generate';
    public const VIEW_ALL_CAMPUSES = 'reports.student-id-books-moeys.view-all-campuses';

    public static function catalog(): array
    {
        return [[
            'code'=>self::GENERATE,'module'=>'reports.student-id-books-moeys','action'=>'generate',
            'name'=>'Generate ID Book list code (Accessible Campuses Only)',
        ],[
            'code'=>self::REGENERATE,'module'=>'reports.student-id-books-moeys','action'=>'regenerate',
            'name'=>'Re-Generate ID Book list code (Accessible Campuses Only)',
        ],[
            'code'=>self::VIEW_ALL_CAMPUSES,'module'=>'reports.student-id-books-moeys','action'=>'view-all-campuses',
            'name'=>'View and filter ID Book students in all campuses',
        ]];
    }

    public static function canRegenerate(?User $user, ?int $campus): bool
    {
        return self::canWrite($user,$campus,self::REGENERATE);
    }

    public static function canGenerate(?User $user, ?int $campus): bool
    {
        return self::canWrite($user,$campus,self::GENERATE);
    }

    public static function canViewAllCampuses(?User $user): bool
    {
        if (!$user) return false;
        if ($user->isSuperAdmin()) return true;
        $campuses=$user->active_campus_id!==null?[(int)$user->active_campus_id]:[null,...$user->accessibleCampuses()->pluck('tb_school_info.id')->all()];
        foreach($campuses as $campus) {
            if ($user->hasPermission('reports.view',$campus)
                && $user->hasPermission('reports.student-id-books-moeys.view',$campus)
                && $user->hasPermission(self::VIEW_ALL_CAMPUSES,$campus)) return true;
        }
        return false;
    }

    private static function canWrite(?User $user, ?int $campus, string $permission): bool
    {
        if (!$user || !$campus) return false;
        if ($user->isSuperAdmin()) return true;
        return $user->accessibleCampuses()->whereKey($campus)->exists()
            && $user->hasPermission('reports.view',$campus)
            && $user->hasPermission('reports.student-id-books-moeys.view',$campus)
            && $user->hasPermission($permission,$campus);
    }

    public static function version(Collection $rows): string
    {
        return hash('sha256',$rows->map(fn($row)=>[(int)$row->id,$row->id_book_list_no])->values()->toJson());
    }
}
