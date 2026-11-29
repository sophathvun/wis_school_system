<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

class GepReentryPermissions
{
    public static function allows(?User $user,string $action='view',?int $campus=null): bool
    {
        if(!$user || !in_array($action,['view','reenter'],true))return false;
        $ids=$campus===null?$user->accessibleCampuses()->pluck('tb_school_info.id')->all():[$campus];
        foreach($ids as $id){
            if(GepEnrollmentPermissions::allows($user,'view',(int)$id)
                && $user->hasPermission('gep-students.reentry.view',(int)$id)
                && ($action==='view' || $user->hasPermission('gep-students.reentry.reenter',(int)$id)))return true;
        }
        return false;
    }

    public static function campuses(?User $user,string $action='view'): Collection
    {
        return GepEnrollmentPermissions::campuses($user)->filter(fn($campus)=>self::allows($user,$action,(int)$campus->id))->values();
    }
}
