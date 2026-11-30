<?php
namespace App\Support;

use App\Models\{SchoolInfo,User};

class GepAttendancePermissions
{
    public const ACTIONS=[
        'create'=>'Record GEP daily attendance / mark blank students present',
        'edit'=>'Correct GEP attendance and record past dates',
        'delete'=>'Delete GEP attendance with a reason (audit retained)',
        'settings'=>'Manage GEP school weekdays and public holidays',
        'export'=>'Export GEP attendance records',
        'leave-create'=>'Record approved GEP student leave across multiple days',
        'leave-cancel'=>'Cancel remaining GEP student leave (audit retained)',
        'detail'=>'View GEP student attendance detail reports',
        'statistics'=>'View GEP attendance statistics',
        'print'=>'Print GEP attendance reports',
        'excel'=>'Export GEP attendance reports to Excel',
        'pdf'=>'Export GEP attendance reports to PDF',
    ];
    public static function allows(?User $user,string $action='view',?int $campus=null): bool
    {
        if(!$user||!in_array($action,['view',...array_keys(self::ACTIONS)],true))return false;
        foreach($campus===null?$user->accessibleCampuses()->pluck('tb_school_info.id')->all():[$campus] as $id){
            if(!$user->canAccessCampus((int)$id))continue;
            if($user->isSuperAdmin())return isset(ProgramWorkspace::available($user)['gep']);
            if($user->hasPermission('program-workspaces.view',$id)&&$user->hasPermission('program-workspaces.gep.view',$id)
                &&$user->hasPermission('gep-attendance.view',$id)&&($action==='view'||$user->hasPermission('gep-attendance.'.$action,$id)))return true;
        }
        return false;
    }
    public static function campuses(?User $user,string $action='view')
    {
        return SchoolInfo::where('status',1)->orderBy('campus_name_en')->get(['id','campus_name_en'])->filter(fn($c)=>self::allows($user,$action,(int)$c->id))->values();
    }
}
