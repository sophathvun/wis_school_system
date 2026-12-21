<?php
namespace App\Support;

use App\Models\User;

class StudentSupportPermissions
{
    public const MODULE='student-discipline';
    public const ACTIONS=[
        'view'=>'Open Student Discipline & Counselling',
        'referrals'=>'View own or assigned referrals', 'refer'=>'Submit student referrals', 'assign'=>'Assign referrals and cases',
        'discipline'=>'View discipline cases', 'discipline-manage'=>'Manage discipline cases and investigations',
        'approve'=>'Approve discipline actions',
        'counselling'=>'View assigned counselling cases', 'counselling-manage'=>'Manage assigned counselling cases',
        'counselling-all'=>'View counselling cases across permitted campuses',
        'notes'=>'Read and write confidential counselling notes on accessible cases',
        'appointments'=>'View own appointments', 'appointments-manage'=>'Create and manage own appointments',
        'appointments-campus'=>'Manage appointments across permitted campuses', 'calendar'=>'View campus calendar with confidential meetings masked',
        'plans'=>'Manage support plans and follow-up actions', 'documents'=>'Upload and download documents on accessible cases',
        'reports'=>'View aggregate student support statistics', 'print'=>'Print authorized case and appointment documents',
        'export'=>'Export identifiable reports to Excel and PDF', 'settings'=>'Configure campus rooms, categories and appointment settings',
        'audit'=>'View case and appointment audit history',
        'policy'=>'Manage school-wide discipline configuration (Central)',
    ];
    public const PARENTS=['refer'=>'referrals','assign'=>'referrals','discipline-manage'=>'discipline','approve'=>'discipline','counselling-manage'=>'counselling','counselling-all'=>'counselling','notes'=>'counselling','appointments-manage'=>'appointments','appointments-campus'=>'appointments','export'=>'reports','policy'=>'settings'];
    public const SECTIONS=[
        'dashboard'=>['Overview','ti-layout-dashboard',null], 'referrals'=>['Referrals & Requests','ti-inbox','referrals'],
        'discipline'=>['Discipline Cases','ti-shield-check','discipline'], 'counselling'=>['Counselling Cases','ti-heart-handshake','counselling'],
        'appointments'=>['Appointments & Meetings','ti-calendar-event','appointments'], 'calendar'=>['Calendar','ti-calendar','calendar'],
        'plans'=>['Support & Follow-up','ti-list-check','plans'], 'reports'=>['Reports & Documents','ti-chart-bar','reports'],
        'settings'=>['Settings & Availability','ti-settings',null],
    ];
    public static function allows(?User $user,string $action,int $campus): bool
    {
        return isset(self::ACTIONS[$action]) && $user && $user->status && $user->canAccessCampus($campus)
            && $user->hasPermission(self::MODULE.'.view',$campus)
            && (!isset(self::PARENTS[$action])||$user->hasPermission(self::MODULE.'.'.self::PARENTS[$action],$campus))
            && ($action==='view'||$user->hasPermission(self::MODULE.'.'.$action,$campus));
    }
    public static function campuses(User $user,string $action='view'): array
    {
        return $user->accessibleCampuses()->pluck('tb_school_info.id')->map(fn($id)=>(int)$id)->filter(fn($id)=>self::allows($user,$action,$id))->values()->all();
    }
}
