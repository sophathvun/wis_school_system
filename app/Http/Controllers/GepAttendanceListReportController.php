<?php

namespace App\Http\Controllers;

use App\Models\{AcademicYear, Grade, SchoolClass, Session, Student, StudentEnrollment};
use App\Support\GepReportBranding;
use Illuminate\Http\Request;

/** GEP roster and access checks, using the same blank register renderer as WIS. */
class GepAttendanceListReportController extends GepStudentListReportController
{
    protected string $reportSection = 'attendance-list';
    protected bool $allPreviewRows = true;

    protected function additionalRules(): array
    {
        return ['month'=>['nullable','date_format:Y-m'], 'report_date'=>['nullable','date_format:Y-m-d']];
    }

    public function payload(Request $request, bool $export = false): array
    {
        $data=parent::payload($request,$export);
        $data['filters']['month']??=now('Asia/Phnom_Penh')->format('Y-m');
        $data['filters']['report_date']??=now('Asia/Phnom_Penh')->toDateString();
        $data['attendanceList']=true;
        $data['reportLabel']='Stu. Attendance List';
        $data['helpKey']='gep-reports-attendance-list';
        $data['logo']=app(GepReportBranding::class)->logo();
        // Detached presentation models only: no WIS student or enrollment is created or queried.
        $data['attendanceEnrollments']=$data['records']->sort(function($a,$b){
            foreach([[$a->level?->sort_order,$b->level?->sort_order],[$a->level?->level_name,$b->level?->level_name],[$a->schoolClass?->class_name,$b->schoolClass?->class_name],[$a->class_type_id,$b->class_type_id],[$a->group_id,$b->group_id],[$a->gepStudent->profile['full_name_en']??'',$b->gepStudent->profile['full_name_en']??'']] as [$left,$right]){
                $comparison=is_numeric($left)&&is_numeric($right)?$left<=>$right:strnatcasecmp((string)$left,(string)$right);
                if($comparison)return $comparison;
            }
            return $a->id<=>$b->id;
        })->values()->map(function($record)use($data){
            $row=new StudentEnrollment;
            $classLabel=($record->level?->short_name?:$record->level?->level_name).' - '.$record->schoolClass?->class_name.' ('.$record->classType?->type_name.' / '.$record->group?->group_code.')';
            // The shared register groups by grade/class; include GEP class type and session to keep each roster separate.
            $row->forceFill(['grade_id'=>$record->level_id.':'.$record->class_type_id.':'.$record->group_id,'class_id'=>$record->class_id,'report_class_label'=>$classLabel]);
            $profile=$record->gepStudent->profile??[];
            $row->setRelation('student',(new Student)->forceFill(['student_id'=>$record->gepStudent->student_identifier?:$record->gepStudent->gep_code,'full_name_en'=>$profile['full_name_en']??'','full_name_kh'=>$profile['full_name_kh']??'','gender'=>$profile['gender']??'']));
            $row->setRelation('grade',(new Grade)->forceFill(['grade'=>$record->level?->level_name,'grade_short_name'=>($record->level?->short_name?:$record->level?->level_name).' - ','grade_order'=>$record->level?->sort_order]));
            $row->setRelation('schoolClass',(new SchoolClass)->forceFill(['class_name'=>$record->schoolClass?->class_name.' ('.$record->classType?->type_name.' / '.$record->group?->group_code.')','class_order'=>$record->schoolClass?->sort_order]));
            $row->setRelation('session',(new Session)->forceFill(['session_name'=>$record->group?->session_name,'session_short_name'=>$record->group?->group_code]));
            $row->setRelation('academicYear',(new AcademicYear)->forceFill(['academic_year'=>$data['termLabel']]));
            $row->setRelation('campus',$record->campus);
            return $row;
        });
        return $data;
    }

    private function presentation(array $data): array
    {
        return ['type'=>'attendance-list','title'=>'GEP Student Attendance List','enrollments'=>$data['attendanceEnrollments'],
            'filters'=>$data['filters'],'campuses'=>$data['campuses'],'academicYears'=>collect(),
            'academicYear'=>null,'campus'=>null,'attendanceGep'=>true,'attendanceTermLabel'=>$data['termLabel'],'attendanceLogoOverride'=>$data['logo']];
    }

    public function download(Request $request, string $format)
    {
        abort_unless(in_array($format,['print','xlsx','pdf'],true),404);
        $data=$this->payload($request,true);
        $presentation=$this->presentation($data);
        if($format==='print')return response()->view('reports.print',$presentation)->header('Cache-Control','private, no-store');
        $renderer=app(ReportsController::class);
        if($format==='xlsx')$bytes=$renderer->attendanceWorkbook($data['attendanceEnrollments'],[...$data['filters'],'attendance_gep'=>true,'attendance_term_label'=>$data['termLabel']],$data['logo']);
        else $bytes=$renderer->attendancePdf($presentation);
        return response($bytes,200,['Content-Type'=>$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition'=>'attachment; filename="gep-attendance-list.'.$format.'"','Cache-Control'=>'private, no-store']);
    }
}
