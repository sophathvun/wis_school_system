<?php

namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepStudent,GepTermAssignment,GepLevel,GepClass,GepGroup,SchoolInfo};
use App\Support\{GepReportPermissions,GepReportBranding,AttendanceRecordExport};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;

class GepWithdrawalReportController
{
    public function payload(Request $request, bool $export=false): array
    {
        abort_unless(GepReportPermissions::allows($request->user(),'withdrawn-students'),403);
        $filters=$request->validate(['term_assignment_id'=>'nullable|integer|min:1','campus_id'=>'nullable|integer|min:1',
            'level_id'=>'nullable|integer|min:1','class_id'=>'nullable|integer|min:1','group_id'=>'nullable|integer|min:1',
            'withdrawal_status'=>'nullable|in:all,approved,pending,rejected','perPage'=>'nullable|in:25,50,75,100,all']);
        $filters['withdrawal_status']??='approved';
        $campuses=SchoolInfo::where('status',1)->orderBy('campus_name_en')->get()
            ->filter(fn($campus)=>GepReportPermissions::allows($request->user(),'withdrawn-students',(int)$campus->id))->values();
        abort_unless($campuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($term)=>[$term->academicYear->academic_year,$term->sort_order])->values();
        if(!empty($filters['term_assignment_id']))abort_unless($terms->contains('id',(int)$filters['term_assignment_id']),422,'Choose an available GEP term.');
        $events=DB::table('tb_gep_enrollment_history')->where(function($q){
            $q->where('action','withdrawn')->orWhere(fn($q)=>$q->where('action','withdrawal_request')->whereIn('after_values->withdrawal_status',['pending','rejected']));
        })->whereIn('after_values->campus_id',$campuses->pluck('id'))->get();
        $snapshots=$events->map(function($event){
            $data=json_decode($event->after_values,true)??[];
            return ['key'=>'event:'.$event->id,'status'=>$event->action==='withdrawn'?'approved':$data['withdrawal_status'], 'data'=>$data];
        });
        // Older CSV imports can contain withdrawal details without a workflow event.
        $eventEnrollmentIds=DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->pluck('enrollment_id');
        $legacy=GepEnrollment::withoutRecordedWithdrawalDuplicates()->whereIn('campus_id',$campuses->pluck('id'))->where('enrollment_status','withdrawn')->whereNotIn('id',$eventEnrollmentIds)->get();
        foreach($legacy as $enrollment)$snapshots->push(['key'=>'enrollment:'.$enrollment->id,'status'=>'approved','data'=>$enrollment->getAttributes()]);
        $students=GepStudent::whereIn('id',$snapshots->pluck('data.gep_student_id')->filter()->unique())->get()->keyBy('id');
        $levels=GepLevel::all()->keyBy('id');$classes=GepClass::all()->keyBy('id');$groups=GepGroup::all()->keyBy('id');
        $rows=$snapshots->map(function($item)use($students,$levels,$classes,$groups,$terms,$campuses){
            $data=$item['data'];$student=$students->get($data['gep_student_id']??null);$profile=$student?->profile??[];
            $term=$terms->firstWhere('id',(int)($data['term_assignment_id']??0));$display=$data['display']??[];
            $level=$levels->get($data['level_id']??null);$class=$classes->get($data['class_id']??null);$group=$groups->get($data['group_id']??null);
            $groupName=$display['group']??$group?->session_name;
            $code=['Morning'=>'M','Afternoon'=>'A','Evening'=>'E'][$groupName??'']??$group?->group_code??$groupName;
            $date=$data['withdrawn_on']??null;
            return (object)['key'=>$item['key'],'term_assignment_id'=>$data['term_assignment_id']??null,'campus_id'=>$data['campus_id']??null,
                'level_id'=>$data['level_id']??null,'class_id'=>$data['class_id']??null,'group_id'=>$data['group_id']??null,
                'term_label'=>$display['term']??($term?$term->academicYear->academic_year.' / '.$term->term->term_name:''),
                'student'=>(object)['student_id'=>$student?->student_identifier,'student_no'=>null,'full_name_kh'=>$profile['full_name_kh']??'',
                    'full_name_en'=>$profile['full_name_en']??'','gender'=>$profile['gender']??'','photo_path'=>$student?->photo_path],
                'campus'=>$campuses->firstWhere('id',(int)($data['campus_id']??0)),
                'grade'=>(object)['grade_short_name'=>$display['level']??$level?->level_name,'grade'=>$display['level']??$level?->level_name],
                'schoolClass'=>(object)['class_name'=>$display['class']??$class?->class_name],
                'session'=>(object)['session_short_name'=>$code,'session_name'=>$groupName],
                'effective_on'=>$date?Carbon::parse($date):null,'requested_by_name'=>$data['requested_by']??'', 'requested_by_phone'=>$data['contact_phone']??'',
                'reason'=>$data['withdrawal_reason']??'','reason_kh'=>null,'other_reason_kh'=>null,'other_reason_en'=>$data['withdrawal_notes']??'',
                'new_school'=>$data['new_school']??'','withdrawal_status'=>$item['status']];
        });
        $options=[];
        foreach(['term_assignment_id','campus_id','level_id','class_id','group_id'] as $key){
            $options[$key]=$rows->pluck($key)->filter()->unique()->values();
            if(!empty($filters[$key]))$rows=$rows->where($key,(int)$filters[$key]);
        }
        if($filters['withdrawal_status']!=='all')$rows=$rows->where('withdrawal_status',$filters['withdrawal_status']);
        $rows=$rows->sortBy(fn($row)=>[$row->grade->grade_short_name,$row->schoolClass->class_name,$row->student->full_name_kh?:$row->student->full_name_en,$row->effective_on?->toDateString()])->values();
        $total=$rows->count();$size=$filters['perPage']??25;
        $withdrawals=$export?$rows:new LengthAwarePaginator($rows->forPage($request->integer('page',1),$size==='all'?max(1,$total):(int)$size)->values(),$total,$size==='all'?max(1,$total):(int)$size,null,['path'=>$request->url(),'query'=>$request->query()]);
        $term=$terms->firstWhere('id',(int)($filters['term_assignment_id']??0));$campus=$campuses->firstWhere('id',(int)($filters['campus_id']??0));
        return compact('filters','terms','campuses','levels','classes','groups','options','withdrawals','total','term','campus');
    }

    public function index(Request $request)
    {
        return response()->view('gep.withdrawal-report',$this->payload($request))->header('Cache-Control','private, no-store');
    }

    public function download(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','xlsx','pdf'],true),404);
        $data=$this->payload($request,true);$data['logo']=app(GepReportBranding::class)->logo();
        if($format==='print')return response()->view('gep.withdrawal-report-print',$data)->header('Cache-Control','private, no-store');
        if($format==='xlsx'){
            $rows=$data['withdrawals']->map(fn($row,$index)=>[$index+1,$row->student->student_id,$row->student->full_name_kh,$row->student->full_name_en,
                $row->grade->grade_short_name.' - '.$row->schoolClass->class_name.' - '.$row->session->session_short_name,
                $row->effective_on?->format('d-M-Y'),$row->requested_by_name,$row->requested_by_phone,$row->reason,$row->other_reason_en,$row->new_school,ucfirst($row->withdrawal_status)])->all();
            $bytes=app(AttendanceRecordExport::class)->tableXlsx('GEP List of Withdrawn Students',($data['term']?$data['term']->academicYear->academic_year.' / '.$data['term']->term->term_name:'All Terms').' | '.($data['campus']?->campus_name_en??'All Campuses'),
                ['No.','Student ID','Khmer Name','English Name','Level / Class / Group','Withdrawal Date','Requested By','Phone','Reason','Notes','New School','Status'],$rows,[7,18,28,28,25,18,25,20,35,35,25,18],$data['logo']);
        }else{
            $folder=storage_path('app/private/gep-withdrawal-pdf');if(!is_dir($folder))mkdir($folder,0755,true);
            $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$folder,'margin_left'=>7,'margin_right'=>7,'margin_top'=>7,'margin_bottom'=>7,
                'fontDir'=>[...(new \Mpdf\Config\ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
                'fontdata'=>(new \Mpdf\Config\FontVariables)->getDefaults()['fontdata']+['gepwithdrawalkhmer'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF]],'default_font'=>'dejavusans','default_font_size'=>9]);
            $pdf->SetTitle('GEP List of Withdrawn Students');
            $pdf->SetHTMLFooter('<div style="text-align:right;font-size:8pt">Page {PAGENO} of {nbpg}</div>');
            $pdf->WriteHTML(view('gep.withdrawal-report-pdf',$data+['pdfExport'=>true])->render());
            $bytes=$pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
        }
        return response($bytes)->header('Content-Type',$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition','attachment; filename="gep-withdrawn-students.'.$format.'"')->header('Cache-Control','private, no-store');
    }
}
