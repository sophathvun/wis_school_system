<?php
namespace App\Support;

use App\Models\{SchoolInfo,User};

class GepReportSignatoryPermissions
{
    public static function allows(?User $user,string $action,int $campus): bool
    {
        if(!in_array($action,['view','filter','assign','edit'],true)||!$user?->canAccessCampus($campus))return false;
        if(!GepReportPermissions::allows($user,'assign-signatories',$campus))return false;
        return $action==='view'||$user->isSuperAdmin()||$user->hasPermission('gep-reports.assign-signatories.'.$action,$campus);
    }

    public static function campuses(?User $user,string $action='view')
    {
        return SchoolInfo::where('status',true)->orderBy('campus_name_en')->get(['id','campus_name_en'])
            ->filter(fn($campus)=>self::allows($user,$action,(int)$campus->id))->values();
    }
}
