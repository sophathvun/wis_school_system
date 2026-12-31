<?php
namespace App\Support;

use App\Models\User;

class StudentSupportPermissions
{
    public const MODULE='student-discipline';
    public const ACTIONS=[
        'view'=>'Open Student Discipline & Counselling',
        'referrals'=>'View own or assigned referrals', 'refer'=>'Add New Referral (Campus: assigned campuses; Central: permitted campuses)', 'assign'=>'Assign referrals and cases',
        'discipline'=>'View and Filter Discipline Cases',
        'discipline-all'=>'View and Filter Discipline Cases Across All Campuses',
        'discipline-manage'=>'Manage discipline cases and investigations',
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
    public const PARENTS=['refer'=>'referrals','assign'=>'referrals','discipline-all'=>'discipline','discipline-manage'=>'discipline','approve'=>'discipline','counselling-manage'=>'counselling','counselling-all'=>'counselling','notes'=>'counselling','appointments-manage'=>'appointments','appointments-campus'=>'appointments','export'=>'reports','policy'=>'settings'];
    public const SECTIONS=[
        'dashboard'=>['Overview','ti-layout-dashboard',null], 'referrals'=>['Referrals & Requests','ti-inbox','referrals'],
        'discipline'=>['Discipline Cases','ti-shield-check','discipline'], 'counselling'=>['Counselling Cases','ti-heart-handshake','counselling'],
        'appointments'=>['Appointments & Meetings','ti-calendar-event','appointments'], 'calendar'=>['Calendar','ti-calendar','calendar'],
        'plans'=>['Support & Follow-up','ti-list-check','plans'], 'reports'=>['Reports & Documents','ti-chart-bar','reports'],
        'settings'=>['Settings & Availability','ti-settings',null],
    ];
    /** Display existing grants under their menu and tab; no extra access is implied. */
    public static function permissionMenus(): array
    {
        return [
            'dashboard'=>['label'=>'Overview','tabs'=>[
                'summary'=>['label'=>'Summary Cards, Case Reviews & Staff Directory','actions'=>[],'note'=>'Available with main module access; records remain permission and campus scoped.'],
            ]],
            'referrals'=>['label'=>'Referrals & Requests','permission'=>'referrals','tabs'=>[
                'new'=>['label'=>'New Referral','actions'=>['refer']],
                'assignment'=>['label'=>'Case Assignment','actions'=>['assign']],
            ]],
            'discipline'=>['label'=>'Discipline Cases','permission'=>'discipline','tabs'=>[
                'list'=>['label'=>'Case List & Filters','actions'=>['discipline-all']],
                'overview'=>['label'=>'Open Case > Case Overview & Review','actions'=>['discipline-manage','approve']],
            ]],
            'counselling'=>['label'=>'Counselling Cases','permission'=>'counselling','tabs'=>[
                'list'=>['label'=>'Case List & Scope','actions'=>['counselling-all']],
                'notes'=>['label'=>'Open Case > Sessions & Notes','actions'=>['counselling-manage','notes']],
            ]],
            'appointments'=>['label'=>'Appointments & Meetings','permission'=>'appointments','tabs'=>[
                'meetings'=>['label'=>'Appointment List & Booking','actions'=>['appointments-manage','appointments-campus']],
            ]],
            'calendar'=>['label'=>'Calendar','permission'=>'calendar','tabs'=>[]],
            'plans'=>['label'=>'Support & Follow-up','permission'=>'plans','tabs'=>[]],
            'reports'=>['label'=>'Reports & Documents','permission'=>'reports','tabs'=>[
                'reports'=>['label'=>'Case Statistics / Case by Student / Stu. Discipline List','actions'=>['export'],'note'=>'All three report tabs share Reports access. Export remains a separate grant.'],
            ]],
            'settings'=>['label'=>'Settings & Availability','tabs'=>[
                'availability'=>['label'=>'My Availability','actions'=>[],'note'=>'Available with main module access.'],
                'campus'=>['label'=>'Campus Settings','actions'=>['settings']],
                'policy'=>['label'=>'Issue Categories / Specific Issues / Disciplinary Levels / Consequences / Involved Roles / Assign Relationship','actions'=>['policy'],'note'=>'Shared school-wide configuration requires Central access and the matching permission.'],
            ]],
            'case-tabs'=>['label'=>'Open Case — Shared Tabs & Reports','tabs'=>[
                'documents'=>['label'=>'Documents','actions'=>['documents']],
                'history'=>['label'=>'History','actions'=>['audit']],
                'print'=>['label'=>'A4 Print & Case Documents','actions'=>['print']],
            ]],
        ];
    }
    public static function allows(?User $user,string $action,int $campus): bool
    {
        if (!isset(self::ACTIONS[$action]) || !$user || !$user->status) return false;
        $assigned = $user->canAccessCampus($campus)
            && $user->hasPermission(self::MODULE.'.view',$campus)
            && (!isset(self::PARENTS[$action])||$user->hasPermission(self::MODULE.'.'.self::PARENTS[$action],$campus))
            && ($action==='view'||$user->hasPermission(self::MODULE.'.'.$action,$campus));
        if ($assigned) return true;
        // Cross-campus grants are read-only and never widen referral or management actions.
        return in_array($action,['view','discipline'],true) && self::canViewAllDiscipline($user)
            && \App\Models\SchoolInfo::whereKey($campus)->where('status',1)->exists();
    }
    public static function canViewAllDiscipline(User $user): bool
    {
        if (!$user->status) return false;
        return $user->accessibleCampuses()->pluck('tb_school_info.id')->contains(fn($id) =>
            $user->hasPermission(self::MODULE.'.view',(int)$id)
            && $user->hasPermission(self::MODULE.'.discipline',(int)$id)
            && $user->hasPermission(self::MODULE.'.discipline-all',(int)$id));
    }
    public static function campuses(User $user,string $action='view'): array
    {
        if(in_array($action,['view','discipline'],true)&&self::canViewAllDiscipline($user)){
            return \App\Models\SchoolInfo::where('status',1)->pluck('id')->map(fn($id)=>(int)$id)->all();
        }
        return $user->accessibleCampuses()->pluck('tb_school_info.id')->map(fn($id)=>(int)$id)->filter(fn($id)=>self::allows($user,$action,$id))->values()->all();
    }
}
