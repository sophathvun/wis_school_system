<?php

namespace App\Support;

use App\Models\User;

class StudentWithdrawalPermissions
{
    public static function campuses(?User $user,string $action='view'): array
    {
        if(!$user || !$user->status)return [];
        return $user->accessibleCampuses()->pluck('tb_school_info.id')->map(fn($id)=>(int)$id)
            ->filter(fn($id)=>$user->hasPermission('student-withdrawals.view',$id)
                && ($action==='view'||$user->hasPermission('student-withdrawals.'.$action,$id)))->values()->all();
    }
    public static function authorize(?User $user,int $campus,string $action='view'): void
    {
        abort_unless(in_array($campus,self::campuses($user,$action),true),403);
    }
}
