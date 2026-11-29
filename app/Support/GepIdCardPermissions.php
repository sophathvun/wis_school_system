<?php

namespace App\Support;

use App\Models\User;

class GepIdCardPermissions
{
    public static function catalog(): array
    {
        return ['generate-qr'=>'Generate GEP student QR codes','print-card'=>'Print individual GEP ID cards',
            'print-class'=>'Print GEP class ID cards','copy-link'=>'Copy GEP card verification links',
            'edit-template'=>'Edit the GEP ID card template for all terms'];
    }

    public static function allows(?User $user,string $action='view',?int $campus=null): bool
    {
        if(!$user || !in_array($action,['view',...array_keys(self::catalog())],true))return false;
        $ids=$campus===null?$user->accessibleCampuses()->pluck('tb_school_info.id')->all():[$campus];
        foreach($ids as $id){
            if(GepEnrollmentPermissions::allows($user,'view',(int)$id) && $user->hasPermission('gep-students.id-card.view',(int)$id)
                && ($action==='view'||$user->hasPermission('gep-students.id-card.'.$action,(int)$id)))return true;
        }
        return false;
    }

    public static function campuses(?User $user,string $action='view')
    {
        return GepEnrollmentPermissions::campuses($user)->filter(fn($campus)=>self::allows($user,$action,(int)$campus->id))->values();
    }
}
