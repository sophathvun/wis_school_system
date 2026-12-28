<?php

namespace App\Support;

use App\Models\User;
use App\Http\Controllers\WmiManagementController;
use Illuminate\Support\Facades\DB;

class WmiPermissions
{
    public const ROOT='wmi-management';

    public static function functions(): array
    {
        return [
            'preliminary-round.pre-registration'=>['create'=>'Register Students (all campuses)','update'=>'Edit Student Registrations','delete'=>'Delete Student Registrations',
                'print'=>'Print Registration Lists and Statistics (all campuses)','excel'=>'Export Registration Lists and Statistics to Excel (all campuses)','pdf'=>'Download Registration Lists and Statistics as PDF (all campuses)'],
            'preliminary-round.online-applications'=>['print'=>'Print Online Application List','excel'=>'Export Online Application List to Excel','pdf'=>'Download Online Application List as PDF','payment'=>'Review / Verify Online Payments (Accountant)','confirm'=>'Review / Confirm Online Students (IR)'],
            'settings.online-registration'=>['update'=>'Publish Online Registration and QR Code'],
            'preliminary-round.candidates'=>['print'=>'Print Candidate Reports','excel'=>'Export Candidate Reports to Excel','pdf'=>'Download Candidate Reports as PDF'],
            'preliminary-round.exam-committees'=>['manage'=>'Prepare / Revise Exam Committees','approve'=>'Approve Exam Committee Declarations','issue'=>'Issue Exam Committee Declarations','print'=>'Print Exam Committee Declarations','pdf'=>'Download Exam Committee Declarations as PDF'],
            'preliminary-round.scoring'=>['update'=>'Enter / Update Scores','top-scorers'=>'Select Top Scorers'],
            'preliminary-round.answer-sheets'=>['setup'=>'Configure Grade / Set Papers','key'=>'Manage Answer Keys','approve'=>'Approve Answer Keys','print'=>'Issue / Print Answer Sheets','scan'=>'Upload Answer Scans','verify'=>'Review / Accept Answer Scans','replace'=>'Replace Existing Scores from Scans'],
            'preliminary-round.result'=>['print'=>'Print Results','excel'=>'Export Results to Excel','pdf'=>'Download Results as PDF'],
            'preliminary-round.certificates'=>['issue'=>'Issue Certificates','print'=>'Print Certificates','pdf'=>'Download Certificates as PDF'],
            'settings.academic-year'=>['create'=>'Create WMI Years','update'=>'Edit WMI Years','delete'=>'Delete WMI Years'],
            'settings.exam-centers'=>['create'=>'Assign Exam Centers','update'=>'Edit Exam Centers','delete'=>'Delete Exam Centers'],
            'settings.assign-award'=>['create'=>'Add Awards','update'=>'Edit Awards / Change Award Status','delete'=>'Delete Awards'],
            'settings.schools'=>['create'=>'Add Schools','update'=>'Edit Schools','delete'=>'Delete Schools'],
            'settings.room-seats'=>['assign'=>'Assign Rooms and Seats'],
            'settings.invigilators'=>['update'=>'Manage Invigilators and Room Assignments','import'=>'Import Invigilators and Room Assignments','export'=>'Export Invigilators CSV'],
            'settings.date-time'=>['update'=>'Manage Exam and Issue Dates / Times'],
            'settings.schedule-policies'=>['manage'=>'Prepare / Revise Schedule and Policies','approve'=>'Approve Schedule and Policies','print'=>'Print Schedule and Policies','pdf'=>'Download Schedule and Policies as PDF'],
            'settings.certificate-templates'=>['update'=>'Upload / Replace Certificate Templates'],
            'settings.awarding-ceremony'=>['update'=>'Manage Awarding Ceremony'],
            'import-export'=>['export-candidates'=>'Export Candidate Data','import-ids'=>'Import Committee WMI IDs','import-students'=>'Import Student History','export-students'=>'Export Students CSV'],
        ];
    }

    public static function catalog(): array
    {
        $catalog=[self::ROOT.'.view'=>'View WMI Management'];
        foreach(WmiManagementController::SECTIONS as $key=>$section){
            $catalog[self::ROOT.'.'.$key]='View '.$section['label'];
            foreach($section['tabs'] as $tab=>$item)$catalog[self::ROOT.'.'.$key.'.'.$tab]='View '.$item[0].' Tab';
        }
        foreach(self::functions() as $parent=>$actions)foreach($actions as $action=>$label)$catalog[self::ROOT.'.'.$parent.'.'.$action]=$label;
        return $catalog;
    }

    public static function parents(): array
    {
        $parents=[];
        foreach(WmiManagementController::SECTIONS as $key=>$section){
            $parents[self::ROOT.'.'.$key]=self::ROOT.'.view';
            foreach($section['tabs'] as $tab=>$item)$parents[self::ROOT.'.'.$key.'.'.$tab]=self::ROOT.'.'.$key;
        }
        foreach(self::functions() as $parent=>$actions)foreach($actions as $action=>$label)$parents[self::ROOT.'.'.$parent.'.'.$action]=self::ROOT.'.'.$parent;
        return $parents;
    }

    public static function registerMissing(): void
    {
        $rows=[];foreach(self::catalog() as $code=>$name)$rows[]=['code'=>$code,'module'=>self::ROOT,'action'=>substr($code,strlen(self::ROOT)+1),'name'=>$name,'created_at'=>now(),'updated_at'=>now()];
        DB::table('access_permissions')->insertOrIgnore($rows);
    }

    /** A WMI grant at any assigned role campus covers WMI records in every campus. */
    public function check(?User $user,string $code): bool
    {
        if(!$user||!isset(self::catalog()[$code]))return false;
        $user->loadMissing(['roles.permissions','permissionOverrides','department.permissions']);
        $activeRoles=$user->roles->filter(fn($role)=>(bool)$role->status);
        if($activeRoles->contains('code','super-admin'))return true;
        $grants=$activeRoles->flatMap(fn($role)=>$role->permissions->pluck('code'))
            ->merge($user->permissionOverrides->filter(fn($permission)=>(bool)$permission->pivot->allowed)->pluck('code'))
            ->merge($user->department?->permissions->pluck('code')??[])->flip();
        $parents=self::parents();
        do {if(!$grants->has($code))return false;$code=$parents[$code]??null;} while($code);
        return true;
    }
    public static function allows(?User $user,string $code): bool { return app(self::class)->check($user,$code); }
    public static function current(string $suffix): bool { return self::allows(auth()->user(),self::ROOT.'.'.$suffix); }
}
