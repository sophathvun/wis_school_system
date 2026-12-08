<?php
namespace App\Http\Controllers;

use App\Models\{GepGraduation,GepEnrollment,GepLevel,GepClass,GepTermAssignment,GepCertificateSetting,GepCertificateTemplate,SchoolInfo};
use App\Support\{GepReportPermissions,GepCertificateLayout,GepCertificatePdf};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GepCertificateReportController
{
    public function can(Request $request,string $action,?int $campusId=null): bool
    {
        if(!GepReportPermissions::allows($request->user(),'graduated-certificates'))return false;
        if($request->user()->isSuperAdmin())return true;
        if($campusId!==null)return GepReportPermissions::allows($request->user(),'graduated-certificates',$campusId)&&$request->user()->hasPermission('gep-reports.graduated-certificates.'.$action,$campusId);
        foreach([null,...$request->user()->accessibleCampuses()->pluck('tb_school_info.id')->all()] as $campus)if($request->user()->hasPermission('gep-reports.graduated-certificates.'.$action,$campus))return true;
        return false;
    }
    public function payload(Request $request,bool $export=false): array
    {
        abort_unless(GepReportPermissions::allows($request->user(),'graduated-certificates'),403);
        $filters=$request->validate(['term_assignment_id'=>'nullable|integer|min:1','term_assignment_ids'=>'nullable|array|max:100','term_assignment_ids.*'=>'required|integer|min:1|distinct','campus_id'=>'nullable|integer|min:1','level_class'=>'nullable|regex:/^\d+:\d+$/','student_id'=>'nullable|integer|min:1','student_ids'=>'nullable|array|max:1000','student_ids.*'=>'required|integer|min:1|distinct','perPage'=>'nullable|in:30,50,75,100,all','frame'=>'nullable|in:0,1','certificate_show_qr'=>'nullable|in:0,1']);
        $certificateShowQr=(string)($filters['certificate_show_qr']??'0')==='1';
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>[$t->academicYear->academic_year,$t->sort_order])->values();
        $termIds=array_map('intval',$filters['term_assignment_ids']??(!empty($filters['term_assignment_id'])?[$filters['term_assignment_id']]:[]));
        foreach($termIds as $termId)abort_unless($terms->contains('id',$termId),422);
        $filters['term_assignment_ids']=$termIds;unset($filters['term_assignment_id']);
        $filters['student_ids']=array_map('intval',$filters['student_ids']??(!empty($filters['student_id'])?[$filters['student_id']]:[]));unset($filters['student_id']);
        $campuses=SchoolInfo::where('status',1)->get()->filter(fn($c)=>GepReportPermissions::allows($request->user(),'graduated-certificates',(int)$c->id))->sortBy('campus_name_en')->values();
        abort_unless($campuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $query=GepGraduation::with('student')->where('status','completed')->whereNotNull('active_slot')->whereIn('campus_id',$campuses->pluck('id'))->whereIn('term_assignment_id',$termIds);
        $campuses=$campuses->whereIn('id',(clone $query)->distinct()->pluck('campus_id'))->values();
        if(!empty($filters['campus_id'])&&!$campuses->contains('id',(int)$filters['campus_id']))unset($filters['campus_id'],$filters['level_class'],$filters['student_ids']);
        if(!empty($filters['campus_id']))$query->where('campus_id',$filters['campus_id']);
        $all=$query->get();$levels=GepLevel::whereIn('id',$all->pluck('level_id'))->get()->keyBy('id');$classModels=GepClass::whereIn('id',$all->pluck('class_id'))->get()->keyBy('id');
        $termModels=$terms->keyBy('id');
        $all=$all->sortBy(fn($g)=>[$g->snapshot['display']['campus']??'',$termModels->get($g->term_assignment_id)?->academicYear->academic_year??'',(int)($termModels->get($g->term_assignment_id)?->sort_order??0),$levels->get($g->level_id)?->sort_order??0,$levels->get($g->level_id)?->level_name??'',$classModels->get($g->class_id)?->class_name??'',mb_strtolower(trim($g->student?->profile['full_name_en']??$g->snapshot['name_en']??'')),$g->id])->values();
        $classes=$all->unique(fn($g)=>$g->level_id.':'.$g->class_id)->map(fn($g)=>['value'=>$g->level_id.':'.$g->class_id,'label'=>($levels->get($g->level_id)?->level_name??$g->snapshot['display']['level']??'').' - '.($classModels->get($g->class_id)?->class_name??$g->snapshot['display']['class']??'')])->values();
        if(!empty($filters['level_class'])&&!$classes->contains('value',$filters['level_class']))unset($filters['level_class'],$filters['student_ids']);
        if(!empty($filters['level_class']))$all=$all->filter(fn($g)=>$g->level_id.':'.$g->class_id===$filters['level_class'])->values();
        $students=$all->map(fn($g)=>['value'=>$g->gep_student_id,'label'=>($g->student?->profile['full_name_en']??$g->snapshot['name_en']??'').' ('.($g->student?->student_identifier??$g->snapshot['identifier']??'').')'])->unique('value')->values();
        if(!empty($filters['student_ids'])){
            if(array_diff($filters['student_ids'],$students->pluck('value')->all()))throw ValidationException::withMessages(['student_ids'=>'Some selected students are not available in these terms, campus or level / class. Refresh the student selection.']);
            $all=$all->whereIn('gep_student_id',$filters['student_ids'])->values();
        }
        $termSettings=GepCertificateSetting::whereIn('term_assignment_id',$termIds)->get()->keyBy('term_assignment_id');
        $settings=count($termIds)===1?$termSettings->get($termIds[0]):null;
        $commonValue=function($key)use($termIds,$termSettings){$values=collect($termIds)->map(fn($id)=>$key==='given_date'?$termSettings->get($id)?->given_date?->toDateString():$termSettings->get($id)?->$key)->unique();return $values->count()===1?$values->first():null;};
        $commonGivenDate=$commonValue('given_date');$commonPrefix=$commonValue('number_prefix');
        $courseValues=collect($termIds)->map(fn($id)=>!empty($filters['level_class'])?($termSettings->get($id)?->courses[explode(':',$filters['level_class'])[0]]??''):'')->unique();
        $commonCourse=$courseValues->count()===1?$courseValues->first():'';
        $template=GepCertificateTemplate::find(1);$layout=GepCertificateLayout::resolve($template?->layout);
        $certificates=$all->map(function($g)use($termSettings,$levels){
            $settings=$termSettings->get($g->term_assignment_id);
            $level=$levels->get($g->level_id);$levelName=$level?->level_name??$g->snapshot['display']['level']??'';
            $short=trim($level?->short_name??'')?:$levelName;
            $course=$settings?->courses[(string)$g->level_id]??(preg_match('/(?:L|Level\s*)?12$/i',$short)?'Advanced Course ('.$short.')':$levelName);
            $date=$settings?->given_date;
            $values=['student_name'=>mb_strtoupper($g->student?->profile['full_name_en']??$g->snapshot['name_en']??''),'student_name_kh'=>$g->student?->profile['full_name_kh']??$g->snapshot['name_kh']??'',
                'certificate_number'=>$g->certificate_number?:'Not assigned','course'=>$course,'level'=>$levelName,'level_short'=>$short,'class'=>$g->snapshot['display']['class']??'','campus'=>$g->snapshot['display']['campus']??'','term'=>$g->snapshot['display']['term']??'',
                'given_date'=>$date?->format('F j, Y')??'[Issue Date]','given_day'=>$date?->format('j')??'[day]','given_month'=>$date?->format('F')??'[month]','given_year'=>$date?->format('Y')??'[year]'];
            return (object)['id'=>$g->id,'campus_id'=>$g->campus_id,'term_assignment_id'=>$g->term_assignment_id,'given_date'=>$date,'student_id'=>$g->gep_student_id,'student_code'=>$g->student?->student_identifier??$g->snapshot['identifier']??'','certificate_number'=>$g->certificate_number,'values'=>$values];
        });
        foreach($certificates as $index=>$certificate){
            $graduate=$all->firstWhere('id',$certificate->id);
            $certificate->certificate_verification_url=$graduate->qr_token&&filled($graduate->certificate_number)?\App\Support\GepCertificateQr::url($graduate->qr_token):null;
            $address=$certificate->certificate_verification_url?parse_url($certificate->certificate_verification_url):[];
            $certificate->certificate_verification_site=($address['host']??'').(isset($address['port'])?':'.$address['port']:'');
            $certificate->certificate_qr_image=$graduate->qr_token&&filled($graduate->certificate_number)&&(($export&&$certificateShowQr)||(!$export&&$index===0))?\App\Support\GepCertificateQr::image($graduate->qr_token):null;
        }
        if($export){
            abort_unless($certificates->isNotEmpty(),422,'No confirmed graduates match these filters.');
            abort_unless($certificates->every(fn($c)=>$c->given_date&&filled($c->certificate_number)),422,'Save the issue date for each selected term and assign certificate numbers before printing.');
        }
        $records=$certificates;$perPage=$filters['perPage']??30;
        if(!$export){$size=$perPage==='all'?max(1,$records->count()):(int)$perPage;$page=max(1,$request->integer('page',1));$records=new \Illuminate\Pagination\LengthAwarePaginator($records->forPage($page,$size)->values(),$records->count(),$size,$page,['path'=>$request->url(),'query'=>$request->query()]);}
        $ready=$certificates->isNotEmpty()&&$certificates->every(fn($c)=>$c->given_date&&filled($c->certificate_number));
        $canManageCertificateTemplate=$this->can($request,'edit-template');$certificateTemplateVersion=$template?->version??0;
        $certificateLayout=$layout;$termLabel=$terms->whereIn('id',$termIds)->map(fn($term)=>$term->academicYear->academic_year.' / '.$term->term->term_name)->implode(', ')?:'Select Academic Year / Terms';
        $canSaveDate=$this->can($request,'save-date');$canAssign=$this->can($request,'assign-numbers');$canEditPrefix=$this->can($request,'edit-prefix');$showFrame=($filters['frame']??'0')==='1';
        $assignableCount=$certificates->filter(fn($certificate)=>blank($certificate->certificate_number)&&$this->can($request,'assign-numbers',$certificate->campus_id))->count();
        return compact('filters','terms','campuses','classes','students','settings','termSettings','commonGivenDate','commonPrefix','commonCourse','assignableCount','certificates','records','perPage','ready','canManageCertificateTemplate','certificateTemplateVersion','certificateLayout','termLabel','canSaveDate','canAssign','canEditPrefix','showFrame','certificateShowQr');
    }
    public function index(Request $request){return response()->view('gep.graduation-certificates',$this->payload($request))->header('Cache-Control','private, no-store');}
    private function redirect(array $filters){return redirect()->route('gep.reports.section',['reportSection'=>'graduated-certificates',...$filters]);}
    public function save(Request $request)
    {
        $data=$request->validate(['action'=>'required|in:save-date,assign-numbers,edit-prefix','given_date'=>'nullable|date_format:Y-m-d','number_prefix'=>'nullable|regex:/^[A-Za-z0-9-]*$/|max:40','course_name'=>'nullable|string|max:160']);
        abort_unless($this->can($request,$data['action']),403);$scope=$this->payload($request);$termIds=$scope['filters']['term_assignment_ids'];abort_unless($termIds,422,'Select at least one term first.');
        $count=DB::transaction(function()use($request,$data,$scope,$termIds){
            if($data['action']==='assign-numbers')GepCertificateTemplate::whereKey(1)->lockForUpdate()->firstOrFail();
            // Lock terms in a stable order; the template lock serializes global number uniqueness.
            GepTermAssignment::whereIn('id',$termIds)->orderBy('id')->lockForUpdate()->get();
            $settingsByTerm=collect();
            foreach(collect($termIds)->sort() as $term)$settingsByTerm->put($term,GepCertificateSetting::firstOrCreate(['term_assignment_id'=>$term]));
            if($data['action']==='save-date'){
                if(empty($data['given_date']))throw ValidationException::withMessages(['given_date'=>'Choose the certificate issue date.']);
                if(filled($data['course_name']??null)&&empty($scope['filters']['level_class']))throw ValidationException::withMessages(['course_name'=>'Select a Level / Class before setting its course name.']);
                foreach($settingsByTerm as $settings){
                    $courses=$settings->courses??[];
                    if(filled($data['course_name']??null))$courses[explode(':',$scope['filters']['level_class'])[0]]=$data['course_name'];
                    $settings->update(['given_date'=>$data['given_date'],'courses'=>$courses]);
                }
                return 0;
            }
            if($data['action']==='edit-prefix'){
                foreach($settingsByTerm as $settings)$settings->update(['number_prefix'=>$data['number_prefix']??'']);
                return 0;
            }
            if($scope['certificates']->isEmpty())throw ValidationException::withMessages(['certificate'=>'No confirmed graduates match these filters.']);
            $count=0;
            foreach($scope['certificates'] as $certificate){
                $row=GepGraduation::whereKey($certificate->id)->lockForUpdate()->firstOrFail();
                if(!$this->can($request,'assign-numbers',(int)$row->campus_id))continue;
                if($row->status!=='completed'||$row->active_slot===null||filled($row->certificate_number))continue;
                if(!in_array((int)$row->term_assignment_id,$termIds,true))throw ValidationException::withMessages(['certificate'=>'A graduation changed terms. Refresh the report before assigning numbers.']);
                $settings=$settingsByTerm->get($row->term_assignment_id);
                if(!$settings->given_date||blank($settings->number_prefix))throw ValidationException::withMessages(['certificate'=>'Save an issue date and certificate prefix for every selected term before assigning numbers.']);
                if(blank($certificate->values['student_name']))throw ValidationException::withMessages(['certificate'=>'Every graduate must have an English name before assigning numbers.']);
                $sequence=$settings->next_sequence;
                do{$number=$settings->number_prefix.str_pad((string)++$sequence,3,'0',STR_PAD_LEFT);}while(GepGraduation::where('certificate_number',$number)->exists());
                $row->update(['certificate_number'=>$number]);$settings->next_sequence=$sequence;$count++;
            }
            foreach($settingsByTerm as $settings)if($settings->isDirty())$settings->save();
            return $count;
        });
        return $this->redirect($scope['filters'])->with('success',$data['action']==='assign-numbers'?"Assigned $count certificate numbers.":'Certificate settings saved.');
    }
    public function saveTemplate(Request $request)
    {
        abort_unless($this->can($request,'edit-template'),403);
        $data=$request->validate(['template_data'=>'required|string|max:40000','template_version'=>'required|integer|min:0']);
        try{$raw=json_decode($data['template_data'],true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw ValidationException::withMessages(['template_data'=>'Invalid certificate template.']);}
        if(!is_array($raw))throw ValidationException::withMessages(['template_data'=>'Invalid certificate template.']);
        $layout=GepCertificateLayout::validate($raw);
        DB::transaction(function()use($data,$layout){$template=GepCertificateTemplate::whereKey(1)->lockForUpdate()->firstOrFail();if($template->version!==(int)$data['template_version'])throw ValidationException::withMessages(['template_data'=>'The template was updated by another user. Refresh before editing again.']);$template->update(['layout'=>$layout,'version'=>$template->version+1]);});
        $scope=$request->only(['term_assignment_id','term_assignment_ids','campus_id','level_class','student_id','student_ids','certificate_show_qr']);
        return $this->redirect($scope)->with('success','GEP certificate template saved.');
    }
    public function download(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','pdf'],true),404);$data=$this->payload($request,true);
        if($format==='print')return response()->view('gep.graduation-certificate-print',$data)->header('Cache-Control','private, no-store');
        $bytes=app(GepCertificatePdf::class)->render($data['certificates'],$data['certificateLayout'],$data['showFrame'],$data['certificateShowQr']);
        return response($bytes)->header('Content-Type','application/pdf')->header('Content-Disposition','attachment; filename="gep-graduation-certificates.pdf"')->header('Cache-Control','private, no-store');
    }
}
