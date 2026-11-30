<?php
namespace App\Support;

use App\Models\User;

class GepGraduationPermissions
{
    public const ACTIONS=['apply'=>'Apply GEP student graduation (pending result)','confirm'=>'Confirm GEP graduation after passing the term result','cancel'=>'Cancel GEP graduation, including failed term results'];
    public static function allows(?User $user,string $action='view',?int $campus=null): bool
    {
        if(!$user || !in_array($action,['view',...array_keys(self::ACTIONS)],true))return false;
        $ids=$campus===null?$user->accessibleCampuses()->pluck('tb_school_info.id')->all():[$campus];
        foreach($ids as $id)if(GepEnrollmentPermissions::allows($user,'view',(int)$id)&&$user->hasPermission('gep-students.graduation.view',(int)$id)
            &&($action==='view'||$user->hasPermission('gep-students.graduation.'.$action,(int)$id)))return true;
        return false;
    }
    public static function campuses(?User $user,string $action='view')
    {
        return GepEnrollmentPermissions::campuses($user)->filter(fn($campus)=>self::allows($user,$action,(int)$campus->id))->values();
    }
}
