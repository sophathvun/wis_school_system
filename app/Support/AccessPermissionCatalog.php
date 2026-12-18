<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class AccessPermissionCatalog
{
    /** Repair definitions in batches; never create or change access grants. */
    public static function repair(): void
    {
        $rows = [];
        $add = function(array $catalog) use (&$rows) {foreach ($catalog as $row) $rows[$row['code']] = $row;};
        $actions = function(string $module, array $catalog) use ($add) {
            $rows=[];foreach ($catalog as $action=>$name) $rows[]=['code'=>$module.'.'.$action,'module'=>$module,'action'=>$action,'name'=>$name];
            $add($rows);
        };
        $actions(StudentSupportPermissions::MODULE, StudentSupportPermissions::ACTIONS);
        $actions('students.enrollment', StudentEnrollmentPermissions::catalog());
        foreach (WmiPermissions::catalog() as $code=>$name) $add([['code'=>$code,'module'=>WmiPermissions::ROOT,'action'=>substr($code,strlen(WmiPermissions::ROOT)+1),'name'=>$name]]);
        foreach ([AdditionalMenuPermissions::class,ProgramWorkspace::class,GepSettingsPermissions::class,GepStudentPermissions::class,GepReportPermissions::class,GepAcademicPermissions::class] as $class) $add($class::catalog());
        $add(StudentIdBookCodes::catalog());
        $actions('gep-students.enrollment', GepEnrollmentPermissions::ACTIONS);
        $actions('gep-attendance', GepAttendancePermissions::ACTIONS);
        $actions('western-scholarship', ScholarshipPermissions::catalog());
        $actions(G12NationalExamPermissions::MODULE, G12NationalExamPermissions::catalog());
        $actions(G9NationalExamPermissions::MODULE, G9NationalExamPermissions::catalog());
        $existing=DB::table('access_permissions')->get(['code','module','action','name'])->keyBy('code');
        $missing=[];$updated=[];$now=now();
        foreach ($rows as $code=>$row) {
            $saved=$existing->get($code);
            if (!$saved) $missing[]=[...$row,'created_at'=>$now,'updated_at'=>$now];
            // Refresh G9 labels and the original ID Book regeneration label; preserve custom labels.
            elseif (($row['module']===G9NationalExamPermissions::MODULE || ($code===StudentIdBookCodes::REGENERATE && $saved->name==='Regenerate MoEYS Student ID Book List Codes (Accessible Campuses Only)')) && ($saved->module!==$row['module'] || $saved->action!==$row['action'] || $saved->name!==$row['name']))
                $updated[]=[...$row,'created_at'=>$now,'updated_at'=>$now];
        }
        foreach (array_chunk($missing,100) as $batch) DB::table('access_permissions')->insertOrIgnore($batch);
        if ($updated) DB::table('access_permissions')->upsert($updated,['code'],['module','action','name','updated_at']);
    }
}
