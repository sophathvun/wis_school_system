<?php
namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepStudent,GepTermAssignment};
use App\Support\GepAttendancePermissions as Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GepAttendanceReportController extends GepAttendanceController
{
    public const REPORTS=['detail'=>['label'=>'Stu. Attendance Detail','icon'=>'ti-file-description','description'=>'Review a student’s absence and tardy records.'],
        'statistics'=>['label'=>'Attendance Statistics','icon'=>'ti-chart-bar','description'=>'Compare recorded attendance days across students.']];

    public function index(Request $request)
    {
        $data=$this->payload($request);
        return view('gep.attendance-reports',$data);
    }

    public function payload(Request $request,?string $exportAction=null): array
    {
        $filters=$this->filters($request);
        $report=$filters['report']??(Access::allows($request->user(),'detail')?'detail':'statistics');
        abort_unless(Access::allows($request->user(),$report),403);
        $campuses=Access::campuses($request->user(),$report)->when($exportAction,fn($items)=>$items->filter(fn($c)=>Access::allows($request->user(),$exportAction,(int)$c->id)))->values();
        abort_unless($campuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>[$t->academicYear->academic_year,(int)$t->sort_order])->values();
        $filters['term_assignment_id']=$filters['term_assignment_id']??$terms->firstWhere('lifecycle_status','started')?->id??$terms->first()?->id;
        $term=$terms->firstWhere('id',(int)($filters['term_assignment_id']??0));
        if(!empty($filters['term_assignment_id'])&&!$term)throw ValidationException::withMessages(['term_assignment_id'=>'Choose an available GEP academic year / term.']);
        $filters['report']=$report;$filters['tab']='records';
        $today=now('Asia/Phnom_Penh')->toDateString();
        $filters['from']=$filters['from']??$term?->start_date??substr($today,0,7).'-01';
        $filters['to']=$filters['to']??$today;
        if($filters['to']<$filters['from'])$filters['from']=$filters['to'];
        if($request->filled('from')&&$request->filled('to')&&$request->input('to')<$request->input('from'))throw ValidationException::withMessages(['to'=>'To Date must be on or after From Date.']);
        // Current enrollment placements and immutable attendance placements both remain reportable.
        $enrollments=$this->enrollmentQuery($filters,$campuses->pluck('id'))->whereIn('enrollment_status',['active','completed','graduated','withdrawn'])
            ->where(fn($q)=>$q->whereNull('enrolled_on')->orWhereDate('enrolled_on','<=',$filters['to']))
            ->where(fn($q)=>$q->where('enrollment_status','!=','withdrawn')->orWhereNull('withdrawn_on')->orWhereDate('withdrawn_on','>=',$filters['from']));
        $history=DB::table('tb_gep_attendance')->whereIn('campus_id',$campuses->pluck('id'))->where('term_assignment_id',$filters['term_assignment_id']??0)->whereNull('deleted_at')
            ->whereBetween('attendance_date',[$filters['from'],$filters['to']]);
        $placements=DB::query()->fromSub((clone $enrollments)->select([...self::FIELDS,'gep_student_id'])->toBase()->union((clone $history)->select([...self::FIELDS,'gep_student_id'])),'report_placements');
        $requested=$filters;
        $options=$this->options($placements,$filters,$campuses);
        if($exportAction)foreach([...self::FIELDS,'student_id'] as $key)if(!empty($requested[$key])&&($filters[$key]??null)!=$requested[$key])throw ValidationException::withMessages([$key=>'The report selection changed. Refresh the report before exporting.']);
        foreach(self::FIELDS as $field)if(!empty($filters[$field]))$enrollments->where($field,$filters[$field]);
        if(!empty($filters['student_id']))$enrollments->where('gep_student_id',$filters['student_id']);
        // Statistics always counts every recorded status. A detail filter never changes statistics totals.
        unset($filters['status']);
        $marks=$this->records($filters,$campuses->pluck('id'))->select('a.*','s.student_identifier','s.profile','c.campus_name_en','l.level_name','cl.class_name','ct.type_name','g.session_name')
            ->orderBy('a.attendance_date')->orderBy('a.id')->get();
        $summary=$marks->countBy('status');
        $student=null;$studentRecords=collect();$statistics=collect();
        if($report==='detail'){
            if(!empty($filters['student_id'])){
                $profile=$options['students']->firstWhere('id',(int)$filters['student_id']);
                $placement=$marks->last()??$enrollments->orderByDesc('id')->first();
                if($profile)$student=$this->studentRow($profile,$placement);
                $studentRecords=$marks->whereIn('status',['T','E','U'])->reverse()->values();
            }else $summary=collect();
        }else{
            $enrolled=$enrollments->orderBy('id')->get()->keyBy('gep_student_id');
            $grouped=$marks->groupBy('gep_student_id');
            $profiles=GepStudent::whereIn('id',$enrolled->keys()->merge($grouped->keys())->unique())->get();
            $statistics=$profiles->map(function($profile)use($enrolled,$grouped){
                $studentMarks=$grouped->get($profile->id,collect());$counts=$studentMarks->countBy('status');
                return $this->studentRow($profile,$studentMarks->last()??$enrolled->get($profile->id))+[
                    'P'=>(int)($counts['P']??0),'T'=>(int)($counts['T']??0),'E'=>(int)($counts['E']??0),'U'=>(int)($counts['U']??0),
                    'absent'=>(int)($counts['E']??0)+(int)($counts['U']??0),'recorded'=>$studentMarks->count(),
                ];
            })->sortBy(fn($r)=>mb_strtolower($r['name_en'].' '.$r['code']))->values();
        }
        $perPage=$filters['perPage']??15;$allRows=$report==='detail'?$studentRecords:$statistics;
        $size=$exportAction||$perPage==='all'?max(1,$allRows->count()):(int)$perPage;$page=$exportAction?1:max(1,$request->integer('page',1));
        $records=new LengthAwarePaginator($allRows->forPage($page,$size)->values(),$allRows->count(),$size,$page,['path'=>route('gep.academic.index',['academicMenu'=>'attendance']),'query'=>$filters]);
        $termLabel=$term?$term->academicYear->academic_year.' / '.$term->term->term_name:'Select a term';
        $scopeLabel=collect(self::FIELDS)->map(function($key)use($filters,$options){$field=['campus_id'=>'campus_name_en','level_id'=>'level_name','class_id'=>'class_name','class_type_id'=>'type_name','group_id'=>'session_name'][$key];return !empty($filters[$key])?$options[$key]->firstWhere('id',(int)$filters[$key])?->$field:null;})->filter()->implode(' / ');
        $exportFlags=collect(['print','excel','pdf'])->mapWithKeys(fn($action)=>[$action=>$campuses->when(!empty($filters['campus_id']),fn($c)=>$c->where('id',(int)$filters['campus_id']))->every(fn($c)=>Access::allows($request->user(),$action,(int)$c->id))])->all();
        return compact('filters','report','campuses','terms','term','options','records','perPage','summary','student','statistics','studentRecords','exportFlags','termLabel','scopeLabel')+
            ['statuses'=>self::STATUSES,'tab'=>'records','reports'=>array_filter(self::REPORTS,fn($key)=>Access::allows($request->user(),$key),ARRAY_FILTER_USE_KEY),
                'dateRange'=>CarbonImmutable::parse($filters['from'])->format('d-M-Y').' to '.CarbonImmutable::parse($filters['to'])->format('d-M-Y')];
    }

    private function studentRow(GepStudent $profile,$placement): array
    {
        $enrollment=$placement instanceof GepEnrollment;
        return ['id'=>$profile->id,'code'=>$profile->student_identifier,'name_en'=>$profile->profile['full_name_en']??'',
            'name_kh'=>$profile->profile['full_name_kh']??'','gender'=>$profile->profile['gender']??'','photo_url'=>$profile->photo_url,
            'campus'=>$enrollment?$placement->campus?->campus_name_en:($placement->campus_name_en??''),
            'level'=>$enrollment?$placement->level?->level_name:($placement->level_name??''),
            'class'=>$enrollment?$placement->schoolClass?->class_name:($placement->class_name??''),
            'class_type'=>$enrollment?$placement->classType?->type_name:($placement->type_name??''),
            'group'=>$enrollment?$placement->group?->session_name:($placement->session_name??'')];
    }

    public function download(Request $request,string $report,string $format)
    {
        abort_unless(isset(self::REPORTS[$report])&&in_array($format,['print','xlsx','pdf'],true),404);
        $action=$format==='xlsx'?'excel':$format;abort_unless(Access::allows($request->user(),$action),403);
        $copy=$request->duplicate([...$request->query->all(),'report'=>$report,'tab'=>'records']);$copy->setUserResolver(fn()=>$request->user());
        $data=$this->payload($copy,$action);
        if(!$data['term'])throw ValidationException::withMessages(['term_assignment_id'=>'Select a term before exporting.']);
        if($report==='detail'&&!$data['student'])throw ValidationException::withMessages(['student_id'=>'Select a student before exporting the attendance detail.']);
        // Export scope must match the visible report; never silently omit campuses without an export grant.
        $viewCampuses=Access::campuses($request->user(),$report)->when(!empty($data['filters']['campus_id']),fn($c)=>$c->where('id',(int)$data['filters']['campus_id']));
        abort_unless($viewCampuses->every(fn($c)=>Access::allows($request->user(),$action,(int)$c->id)),403);
        $data['logo']=app(\App\Support\GepReportBranding::class)->logo();
        if($format==='print')return response()->view('gep.attendance-report-print',$data)->header('Cache-Control','private, no-store');
        $export=app(\App\Support\GepAttendanceReportExport::class);$bytes=$format==='pdf'?$export->pdf($data):$export->xlsx($data);
        return response($bytes,200,['Content-Type'=>$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition'=>'attachment; filename="gep-attendance-'.$report.'.'.$format.'"','Cache-Control'=>'private, no-store']);
    }
}
