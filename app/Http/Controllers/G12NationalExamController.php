<?php
namespace App\Http\Controllers;
use App\Models\{BrandingSetting,G12ExamRecord,G12ExamCenter,G12ExamFile,G12ExamImport,SchoolInfo,User};
use App\Support\{G12NationalExamPermissions as Access,G12NationalExamFields as Fields,ScholarshipExport};
use App\Services\{G12CertificateImage,G12NationalExams,G12NationalExamFiles,G12ScoringImports,G12ResultImageOcr,G12ResultReports};
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,File,Storage,Validator};
use Illuminate\Validation\{Rule,ValidationException};
class G12NationalExamController {
    public function __construct(private G12NationalExams $exams,private G12NationalExamFiles $files,private G12ScoringImports $scoringImports,private G12ResultImageOcr $resultOcr,private G12CertificateImage $certificateImages,private G12ResultReports $resultReports){}
    private function tab(Request $request): string {
        $tab=$request->route('section')??$request->input('section',$request->input('tab'));$tabs=array_keys(Access::submenus());
        if(!$tab)$tab=Access::allows($request->user(),'records')?'records':collect($tabs)->first(fn($t)=>Access::allows($request->user(),$t));
        abort_unless(in_array($tab,$tabs,true)&&Access::allows($request->user(),$tab),403);return $tab;
    }
    public function index(Request $request){
        $tab=$this->tab($request);if($tab==='exam-language')return redirect()->route('g12-national-exams.exam-language');$permissions=[];foreach(Access::catalog() as $action=>$label)$permissions[$action]=Access::allows($request->user(),$action);
        return view('g12-national-exams.index',compact('tab','permissions'));
    }
    private function query(Request $request,string $action){
        $data=$request->validate(['academic_year'=>'nullable|string|max:9','language_exam'=>'nullable|string|max:80','class_selected'=>'nullable|string|max:150','campus_id'=>'nullable|integer','center_id'=>'nullable|integer','record_id'=>'nullable|integer','grade'=>'nullable|string|max:80','result_status'=>'nullable|in:pending,passed,failed','certificate_status'=>'nullable|in:awaiting,available,collected,not_applicable,review','certificate_type'=>'nullable|in:soft,hard','search'=>'nullable|string|max:150']);
        $data+= $request->validate(['room'=>'nullable|string|max:80','seat'=>'nullable|string|max:80']);
        $ids=in_array($action,['records','results','results-export','certificates'],true)?Access::reportCampuses($request->user(),$action):Access::campusIds($request->user(),$action);
        return G12ExamRecord::whereIn('campus_id',$ids)
            ->when($data['academic_year']??null,fn($q,$v)=>$q->where('academic_year',$v))->when($data['campus_id']??null,fn($q,$v)=>$q->where('campus_id',$v))
            ->when($data['center_id']??null,fn($q,$v)=>$q->where('center_id',$v))->when($data['record_id']??null,fn($q,$v)=>$q->whereKey($v))->when($data['grade']??null,fn($q,$v)=>$q->where('grade',$v))
            ->when($data['language_exam']??null,fn($q,$v)=>$q->where('data->language_exam',$v))
            ->when($request->filled('room'),fn($q)=>$q->where('data->g12_exam_room',$data['room']))
            ->when($request->filled('seat'),fn($q)=>$q->where('data->g12_exam_seat',$data['seat']))
            ->when($data['class_selected']??null,fn($q,$v)=>$q->where(fn($classes)=>$classes->where('data->class_sellected',$v)->orWhere('data->class_selected',$v)))
            ->when($data['result_status']??null,fn($q,$v)=>$q->where('result_status',$v))
            ->when($data['search']??null,fn($q,$v)=>$q->where(fn($s)=>$s->where('student_code','like','%'.$v.'%')->orWhere('name_en','like','%'.$v.'%')->orWhere('name_kh','like','%'.$v.'%')->orWhere('data->phone_number','like','%'.$v.'%')))
            ->when(($data['certificate_status']??null)||($data['certificate_type']??null),fn($q)=>$q->whereHas('certificates',fn($s)=>$s->when($data['certificate_status']??null,fn($t,$v)=>$t->where('status',$v))->when($data['certificate_type']??null,fn($t,$v)=>$t->where('type',$v))));
    }
    public function meta(Request $request){
        $tab=$this->tab($request);$ids=in_array($tab,['records','results','certificates'],true)?Access::reportCampuses($request->user(),$tab):Access::campusIds($request->user(),$tab);
        $students=G12ExamRecord::whereIn('campus_id',$ids);
        $examData=$students->clone()->get(['data']);
        $examLanguages=$examData->map(fn($record)=>trim((string)($record->data['language_exam']??'')))->filter()->unique()->sortBy(fn($value)=>mb_strtolower($value))->values();
        $selectedClasses=$examData->map(fn($record)=>trim((string)($record->data['class_sellected']??$record->data['class_selected']??'')))->filter()->unique()->sortBy(fn($value)=>mb_strtolower($value))->values();
        $result=['create_campuses'=>Access::campusIds($request->user(),'create'),'edit_campuses'=>Access::campusIds($request->user(),'edit'),'campuses'=>SchoolInfo::whereIn('id',$ids)->orderBy('campus_name_en')->get(['id','campus_name_en']),
            'campuses_by_year'=>$students->clone()->select('academic_year','campus_id')->distinct()->get()->groupBy('academic_year')->map(fn($rows)=>$rows->pluck('campus_id')->values()),
            'centers'=>G12ExamCenter::orderBy('name')->get(),'years'=>$students->clone()->distinct()->orderByDesc('academic_year')->pluck('academic_year'),
            'grades'=>$students->clone()->whereNotNull('grade')->distinct()->orderBy('grade')->pluck('grade'),
            'exam_languages'=>$examLanguages,'selected_classes'=>$selectedClasses,
            'students'=>$students->orderBy('name_kh')->orderBy('name_en')->get(['id','name_kh','name_en','student_code','academic_year']),
            'fields'=>Fields::GROUPS,'document_fields'=>Fields::DOCUMENT_FIELDS];
        if($tab==='certificates')$result['exam_seats']=$students->clone()->get(['academic_year','campus_id','center_id','grade','data'])->map(fn($record)=>[
            'academic_year'=>$record->academic_year,'campus_id'=>$record->campus_id,'center_id'=>$record->center_id,'grade'=>$record->grade,
            'room'=>(string)($record->data['g12_exam_room']??''),'seat'=>(string)($record->data['g12_exam_seat']??''),
        ])->unique(fn($row)=>json_encode($row))->values();
        if($tab==='scoring')$result['ocr']=$this->resultOcr->status($request->user());
        return response()->json($result);
    }
    public function list(Request $request){
        $tab=$this->tab($request);abort_unless(in_array($tab,['records','assign-centers','scoring','results','certificates','reports'],true),403);
        $request->validate(['per_page'=>['nullable',Rule::in(['15','25','50','100','all'])],'page'=>'nullable|integer|min:1']);
        $q=$this->query($request,$tab)->with(['center','campus','certificates']);
        if($tab==='certificates')$q->with(['files'=>fn($files)=>$files->latest('id')]);
        if(in_array($tab,['assign-centers','scoring','results'],true)){
            $q->orderBy(SchoolInfo::select('campus_name_en')->whereColumn('tb_school_info.id','tb_g12_exam_record.campus_id'))
                ->orderBy('grade')->orderBy('name_kh')->orderBy('id');
        }else{
            $q->orderBy('name_en')->orderBy('id');
        }
        $summary=match($tab){
            'records'=>$this->recordSummary(clone $q),
            'assign-centers'=>$this->assignmentSummary(clone $q),
            'scoring'=>$this->scoringSummary(clone $q),
            'results'=>$this->scoringSummary(clone $q),
            'certificates'=>$this->certificateCandidateSummary(clone $q),
            default=>null,
        };
        $size=$request->input('per_page','15');$perPage=$size==='all'?max(1,$q->clone()->count()):(int)$size;
        $page=min(max(1,$request->integer('page',1)),max(1,(int)ceil($q->clone()->count()/$perPage)));
        $result=$q->paginate($perPage,['*'],'page',$page);$records=$result->getCollection();
        $creatorEvents=DB::table('tb_g12_exam_event')->whereIn('record_id',$records->modelKeys())->whereIn('action',['create-record','import-record'])->orderBy('id')->get(['record_id','user_id','created_at'])->unique('record_id')->keyBy('record_id');
        $creators=User::with(['position','activeCampus','staffProfile.position','staffProfile.primaryCampus'])->whereIn('id',$creatorEvents->pluck('user_id')->filter()->unique())->get()->keyBy('id');
        $records->transform(function($record)use($request,$creatorEvents,$creators){
            $event=$creatorEvents->get($record->id);$creator=$event?$creators->get($event->user_id):null;$staff=$creator?->staffProfile;
            return $this->summary($record,$request)+['added_by'=>[
                'name'=>$staff?->name_en?:$creator?->name?:'System',
                'position'=>$staff?->position?->name?:$creator?->position?->name?:'—',
                'campus'=>$staff?->primaryCampus?->campus_name_en?:$creator?->activeCampus?->campus_name_en?:'—',
                'date'=>$event?->created_at?:$record->created_at?->toISOString(),
            ]];
        });
        $payload=$result->toArray();if($summary!==null)$payload['summary']=$summary;return response()->json($payload);
    }
    private function certificateCandidateSummary($query): array {
        $counts=(clone $query)->reorder()->toBase()->selectRaw("COUNT(*) as total, SUM(CASE WHEN result_status = 'passed' THEN 1 ELSE 0 END) as passed, SUM(CASE WHEN result_status = 'failed' THEN 1 ELSE 0 END) as failed")->first();
        $total=(int)$counts->total;$passed=(int)$counts->passed;$failed=(int)$counts->failed;
        $summary=['total'=>$total,'passed'=>$passed,'failed'=>$failed,'pending'=>max(0,$total-$passed-$failed),'passed_percentage'=>$total?round($passed/$total*100,1):0,'failed_percentage'=>$total?round($failed/$total*100,1):0];
        $eligible=$query->reorder()->withoutEagerLoads()->where('result_status','passed')->with(['certificates'=>fn($q)=>$q->select('record_id','type','status')])->get(['tb_g12_exam_record.id']);
        foreach(['soft','hard'] as $type){
            $stats=['total'=>0,'collected'=>0,'not_yet'=>0,'awaiting'=>0,'available'=>0,'review'=>0,'not_applicable'=>0];
            foreach($eligible as $record){
                $status=$record->certificates->firstWhere('type',$type)?->status??'awaiting';
                if($status==='not_applicable'){$stats['not_applicable']++;continue;}
                $stats['total']++;
                if($status==='collected')$stats['collected']++;
                elseif(in_array($status,['awaiting','available'],true)){$stats['not_yet']++;$stats[$status]++;}
                else $stats['review']++;
            }
            foreach(['collected','not_yet','review'] as $status)$stats[$status.'_percentage']=$stats['total']?round($stats[$status]/$stats['total']*100,1):0;
            $summary[$type]=$stats;
        }
        return $summary;
    }
    private function assignmentSummary($query): array {
        $records=$query->reorder()->get(['id','center_id','data']);
        $summary=['total'=>$records->count(),'male'=>0,'female'=>0,
            'centers'=>['assigned'=>0,'blank'=>0],'rooms'=>['assigned'=>0,'blank'=>0],'seats'=>['assigned'=>0,'blank'=>0]];
        foreach($records as $record){
            $gender=mb_strtolower(trim((string)($record->data['gender']??'')));
            if(in_array($gender,['male','m','ប','ប្រុស'],true))$summary['male']++;
            elseif(in_array($gender,['female','f','ស','ស្រី'],true))$summary['female']++;
            $summary['centers'][filled($record->center_id)?'assigned':'blank']++;
            $summary['rooms'][filled(trim((string)($record->data['g12_exam_room']??'')))?'assigned':'blank']++;
            $summary['seats'][filled(trim((string)($record->data['g12_exam_seat']??'')))?'assigned':'blank']++;
        }
        return $summary;
    }
    private function recordSummary($query): array {
        $query->setEagerLoads(['campus'=>fn($campus)=>$campus->select('id','campus_name_en')]);
        $records=$query->reorder()->get(['id','campus_id','data']);
        $summary=['total'=>$records->count(),'male'=>0,'female'=>0,'groups'=>['science_khmer'=>0,'science_english'=>0,'social_khmer'=>0,'social_english'=>0],'campuses'=>[]];
        foreach($records as $record){
            $gender=mb_strtolower(trim((string)($record->data['gender']??'')));
            if(in_array($gender,['male','m','ប','ប្រុស'],true))$summary['male']++;elseif(in_array($gender,['female','f','ស','ស្រី'],true))$summary['female']++;
            $language=mb_strtolower(trim((string)($record->data['language_exam']??'')));
            $languageGroup=str_contains($language,'english')||str_contains($language,'អង់គ្លេស')?'english':(str_contains($language,'khmer')||str_contains($language,'ខ្មែរ')?'khmer':null);
            $class=mb_strtolower(trim((string)($record->data['class_sellected']??$record->data['class_selected']??'')));
            $classGroup=str_contains($class,'social')||str_contains($class,'សង្គម')?'social':(str_contains($class,'science')||str_contains($class,'វិទ្យា')?'science':null);
            if($classGroup&&$languageGroup)$summary['groups'][$classGroup.'_'.$languageGroup]++;
            $campus=trim((string)($record->campus?->campus_name_en??$record->data['campus']??'Other Campus'))?:'Other Campus';
            $summary['campuses'][$campus]=($summary['campuses'][$campus]??0)+1;
        }
        uksort($summary['campuses'],fn($left,$right)=>strnatcasecmp($left,$right));
        return $summary;
    }
    private function scoringSummary($query): array {
        $records=$query->reorder()->get(['id','overall_grade','data']);
        $summary=[
            'total'=>$records->count(),'male'=>0,'female'=>0,
            'selections'=>['science'=>0,'social'=>0],
            'languages'=>['khmer'=>0,'english'=>0],
            'groups'=>['science_khmer'=>0,'social_khmer'=>0,'science_english'=>0,'social_english'=>0],
            'grades'=>[],
        ];
        foreach(array_merge(range('A','F'),['pending']) as $grade)$summary['grades'][$grade]=['total'=>0,'percentage'=>0,'male'=>0,'female'=>0];
        foreach($records as $record){
            $gender=$this->genderGroup($record->data['gender']??'');
            if($gender)$summary[$gender]++;
            $selection=$this->selectionGroup($record->data['class_sellected']??$record->data['class_selected']??'');
            if($selection)$summary['selections'][$selection]++;
            $language=$this->languageGroup($record->data['language_exam']??'');
            if($language)$summary['languages'][$language]++;
            if($selection&&$language)$summary['groups'][$selection.'_'.$language]++;
            $letterGrade=$this->normalizedGrade($record->overall_grade??$record->data['g12_letter_grade']??'');
            $grade=array_key_exists($letterGrade,$summary['grades'])?$letterGrade:'pending';
            $summary['grades'][$grade]['total']++;
            if($gender)$summary['grades'][$grade][$gender]++;
        }
        foreach($summary['grades'] as &$grade)$grade['percentage']=$summary['total']>0?round(($grade['total']/$summary['total'])*100,1):0;
        unset($grade);
        return $summary;
    }
    private function genderGroup(mixed $value): ?string {
        $gender=mb_strtolower(trim((string)$value));
        if(in_array($gender,['male','m','ប','ប្រុស'],true))return 'male';
        if(in_array($gender,['female','f','ស','ស្រី'],true))return 'female';
        return null;
    }
    private function languageGroup(mixed $value): ?string {
        $language=mb_strtolower(trim((string)$value));
        if(str_contains($language,'english')||str_contains($language,'អង់គ្លេស'))return 'english';
        if(str_contains($language,'khmer')||str_contains($language,'ខ្មែរ'))return 'khmer';
        return null;
    }
    private function selectionGroup(mixed $value): ?string {
        $selection=mb_strtolower(trim((string)$value));
        if(str_contains($selection,'social')||str_contains($selection,'សង្គម'))return 'social';
        if(str_contains($selection,'science')||str_contains($selection,'វិទ្យា'))return 'science';
        return null;
    }
    private function scoringSubjects(G12ExamRecord $record): array {
        $language=mb_strtolower(trim((string)($record->data['language_exam']??'')));
        $selected=mb_strtolower(trim((string)($record->data['class_sellected']??$record->data['class_selected']??'')));
        $isKhmer=str_contains($language,'khmer')||str_contains($language,'ខ្មែរ');
        $isSocial=str_contains($selected,'social')||str_contains($selected,'សង្គម');
        $isScience=!$isSocial&&(str_contains($selected,'science')||str_contains($selected,'វិទ្យា'));
        if($isSocial)$subjects=['khmer'=>'Khmer','math'=>'Math','earthscience'=>'Earth Science','geography'=>'Geography','history'=>'History','values'=>'Values'];
        elseif($isScience)$subjects=['khmer'=>'Khmer','math'=>'Math','biology'=>'Biology','history'=>'History','chemistry'=>'Chemistry','physics'=>'Physics'];
        else $subjects=[];
        if($isKhmer)$subjects['english']='English';
        return $subjects;
    }
    private function normalizedScore(mixed $value): string {
        if($value===null||trim((string)$value)==='')return '';
        return rtrim(rtrim(number_format((float)$value,3,'.',''),'0'),'.');
    }
    private function normalizedGrade(mixed $value): string {
        return mb_strtoupper(trim((string)($value??'')));
    }
    private function fileSummary(G12ExamFile $file): array {
        $isImage=str_starts_with($file->mime,'image/');
        $summary=$file->only(['id','kind','original_name','mime','size','thumbnail_size','width','height','created_at']);
        if(isset(\App\Support\G12CertificateFilename::SUFFIXES[$file->kind]))$summary['original_name']=\App\Support\G12CertificateFilename::make($file->record,$file->kind,$file->mime==='application/pdf'?'pdf':'webp');
        return $summary+[
            'url'=>route('g12-national-exams.file',$file),
            'preview_url'=>$isImage&&isset(\App\Support\G12CertificateFilename::SUFFIXES[$file->kind])?route('g12-national-exams.file',['file'=>$file,'format'=>'jpg','inline'=>1]):route('g12-national-exams.file',$file),
            'thumbnail_url'=>$file->thumbnail_path?route('g12-national-exams.file',['file'=>$file,'variant'=>'thumbnail']):route('g12-national-exams.file',$file),
            'download'=>route('g12-national-exams.file',['file'=>$file,'download'=>1]),
            'download_jpg'=>$isImage?route('g12-national-exams.file',['file'=>$file,'format'=>'jpg','download'=>1]):null,
            'is_image'=>$isImage,
            'optimized'=>(bool)$file->thumbnail_path,
        ];
    }
    private function summary(G12ExamRecord $r,Request $request): array {
        $subjectScores=collect($this->scoringSubjects($r))->map(fn($label,$key)=>['key'=>$key,'label'=>$label,'value'=>$r->data['lettergrade_'.$key]??''])->values()->all();
        $certificateEligible=$r->result_status!=='failed';
        return ['id'=>$r->id,'version'=>$r->version,'name_en'=>$r->name_en,'name_kh'=>$r->name_kh,'student_code'=>$r->student_code,'academic_year'=>$r->academic_year,
            'campus'=>$r->campus?->campus_name_en,'center'=>$r->center?->name,'grade'=>$r->grade,'overall_grade'=>$r->overall_grade,'result_status'=>$r->result_status,
            'room'=>$r->data['g12_exam_room']??'','seat'=>$r->data['g12_exam_seat']??'','photo_url'=>$r->photo_path?route('g12-national-exams.photo',$r):null,
            'dob'=>$r->data['dob']??'','mother_name'=>$r->data['mother_name']??'','mother_occupation'=>$r->data['mother_occupation']??'',
            'father_name'=>$r->data['father_name']??'','father_occupation'=>$r->data['father_occupation']??'',
            'g9_exam_center'=>$r->data['g9_exam_center']??'','g9_exam_date'=>Fields::examDate($r->data['g9_exam_date']??''),
            'g9_exam_room'=>$r->data['g9_exam_room']??'','g9_exam_seat'=>$r->data['g9_exam_seat']??'',
            'language_exam'=>$r->data['language_exam']??'','class_selected'=>$r->data['class_sellected']??$r->data['class_selected']??'','g12_exam_date'=>$r->data['g12_exam_date']??'','score_rank'=>$r->data['g12_score_rank']??'',
            'subject_scores'=>$subjectScores,
            'phone_number'=>$r->data['phone_number']??'','campus_id'=>$r->campus_id,'center_id'=>$r->center_id,
            'certificates'=>$r->certificates,'certificate_eligible'=>$certificateEligible,
            'documents'=>$r->relationLoaded('files')&&Access::allows($request->user(),'documents-view',$r->campus_id)?$r->files->unique('kind')->mapWithKeys(fn($file)=>[$file->kind=>$this->fileSummary($file)]):[],
            'can_edit'=>Access::allows($request->user(),'edit',$r->campus_id),'can_assign'=>Access::allows($request->user(),'assign-centers-manage',$r->campus_id),'can_score'=>Access::allows($request->user(),'scoring-manage',$r->campus_id),
            'can_upload_documents'=>$certificateEligible&&Access::allows($request->user(),'documents-upload',$r->campus_id),'can_manage_collection'=>$certificateEligible&&Access::allows($request->user(),'collection',$r->campus_id),'can_correct_collection'=>$certificateEligible&&Access::allows($request->user(),'collection-correct',$r->campus_id),'can_view_documents'=>Access::allows($request->user(),'documents-view',$r->campus_id)];
    }
    public function show(Request $request,G12ExamRecord $record){
        abort_unless(in_array((int)$record->campus_id,Access::reportCampuses($request->user(),'records'),true)||Access::allows($request->user(),'scoring',$record->campus_id)||in_array((int)$record->campus_id,Access::reportCampuses($request->user()),true)||in_array((int)$record->campus_id,Access::reportCampuses($request->user(),'certificates'),true)||Access::allows($request->user(),'reports',$record->campus_id),403);
        $record->load(['center','campus','certificates','files'=>fn($files)=>$files->latest('id')]);$data=$this->summary($record,$request)+['data'=>$record->data,'campus_id'=>$record->campus_id,'center_id'=>$record->center_id,'photo_filename'=>$record->photo_filename,'document_folder'=>$record->document_folder];
        $data['files']=Access::allows($request->user(),'documents-view',$record->campus_id)?$record->files->map(fn($file)=>$this->fileSummary($file))->values():[];
        $data['history']=DB::table('tb_g12_exam_event')->where('record_id',$record->id)->latest('id')->limit(30)->get(['action','user_id','created_at']);
        foreach(['collection','collection-correct','documents-upload','documents-view'] as $action)$data['permissions'][$action]=Access::allows($request->user(),$action,$record->campus_id);
        return response()->json($data)->header('Cache-Control','no-store, private');
    }
    public function save(Request $request,?G12ExamRecord $record=null){
        $input=$request->validate(['data'=>'required|array','campus_id'=>'required|integer','center_id'=>'nullable|integer','version'=>'nullable|integer']);
        $allowed=array_merge(array_keys(Fields::labels()),array_values(Fields::DOCUMENT_FIELDS));$data=collect($input['data'])->only($allowed)->all();
        $saved=$this->exams->save($request->user(),$data+collect($input)->only(['campus_id','center_id','version'])->all(),$record);
        return response()->json(['message'=>'Student exam record saved.','id'=>$saved->id]);
    }
    public function saveExamAssignment(Request $request,G12ExamRecord $record){
        $this->exams->authorize($request->user(),'assign-centers-manage',$record->campus_id);
        $input=$request->validate([
            'center_id'=>['nullable','integer',Rule::exists('tb_g12_exam_center','id')->where('active',true)],
            'room'=>'nullable|string|max:80','seat'=>'nullable|string|max:80','version'=>'required|integer|min:1',
        ]);
        $saved=DB::transaction(function()use($request,$record,$input){
            $record=G12ExamRecord::lockForUpdate()->findOrFail($record->id);
            $this->exams->authorize($request->user(),'assign-centers-manage',$record->campus_id);
            if((int)$input['version']!==$record->version)$this->exams->fail('This assignment was changed in another window. Refresh the list and try again.');
            $center=filled($input['center_id']??null)?G12ExamCenter::where('active',true)->findOrFail((int)$input['center_id']):null;
            $before=['center_id'=>$record->center_id,'room'=>$record->data['g12_exam_room']??'','seat'=>$record->data['g12_exam_seat']??''];
            $data=$record->data;$data['g12_exam_center']=$center?->name??'';$data['g12_exam_room']=trim((string)($input['room']??''));$data['g12_exam_seat']=trim((string)($input['seat']??''));
            $record->update(['center_id'=>$center?->id,'data'=>$data,'version'=>$record->version+1]);
            $this->exams->event($request->user(),'exam-center-assigned',['before'=>$before,'after'=>['center_id'=>$record->center_id,'room'=>$data['g12_exam_room'],'seat'=>$data['g12_exam_seat']]],$record->id);
            return $record->fresh('center');
        });
        return response()->json(['message'=>'Exam assignment saved.','version'=>$saved->version,'center'=>$saved->center?->name,'room'=>$saved->data['g12_exam_room']??'','seat'=>$saved->data['g12_exam_seat']??'']);
    }
    public function saveScores(Request $request,G12ExamRecord $record){
        $this->exams->authorize($request->user(),'scoring-manage',$record->campus_id);
        $grades=['A','B','C','D','E','F','a','b','c','d','e','f'];
        $input=$request->validate([
            'scores'=>'required|array','scores.*'=>['nullable','string',Rule::in($grades)],
            'score_rank'=>'nullable|numeric|min:0|max:999.999|decimal:0,3',
            'letter_grade'=>['nullable','string',Rule::in($grades)],'version'=>'required|integer|min:1',
        ],[
            'scores.*.in'=>'Each subject grade must be A, B, C, D, E, or F.',
            'letter_grade.in'=>'The Letter Grade must be A, B, C, D, E, or F.',
            'score_rank.decimal'=>'Score / Rank can have no more than three decimal places.',
        ]);
        $subjects=$this->scoringSubjects($record);$unexpected=array_diff(array_keys($input['scores']),array_keys($subjects));
        if($unexpected)throw ValidationException::withMessages(['scores'=>'Scores may be entered only for the subjects assigned to this exam language and selected class.']);
        $saved=DB::transaction(function()use($request,$record,$input,$subjects){
            $record=G12ExamRecord::lockForUpdate()->findOrFail($record->id);$this->exams->authorize($request->user(),'scoring-manage',$record->campus_id);
            if((int)$input['version']!==$record->version)$this->exams->fail('These scores were changed in another window. Refresh the list and try again.');
            $currentSubjects=$this->scoringSubjects($record);
            if(array_keys($currentSubjects)!==array_keys($subjects))$this->exams->fail('The exam language or selected class changed. Refresh the list before entering scores.');
            $data=$record->data;$before=['scores'=>[],'score_rank'=>$data['g12_score_rank']??'','letter_grade'=>$record->overall_grade??''];
            $after=['scores'=>[],'score_rank'=>$this->normalizedScore($input['score_rank']??''),'letter_grade'=>$this->normalizedGrade($input['letter_grade']??'')];
            foreach($subjects as $key=>$label){
                $field='lettergrade_'.$key;$before['scores'][$key]=$data[$field]??'';
                if(array_key_exists($key,$input['scores']))$data[$field]=$this->normalizedGrade($input['scores'][$key]);
                $after['scores'][$key]=$data[$field]??'';
            }
            $data['g12_score_rank']=$after['score_rank'];$data['g12_letter_grade']=$after['letter_grade'];
            $record->update(['data'=>$data,'overall_grade'=>$after['letter_grade']?:null,'result_status'=>$this->exams->status($after['letter_grade']),'version'=>$record->version+1]);
            $this->exams->syncCertificateEligibility($record);
            $this->exams->event($request->user(),'scores-updated',['before'=>$before,'after'=>$after],$record->id);return $record->fresh();
        });
        return response()->json(['message'=>'Grades saved.','version'=>$saved->version,'score_rank'=>$saved->data['g12_score_rank']??'','letter_grade'=>$saved->overall_grade??'','result_status'=>$saved->result_status,
            'scores'=>collect($this->scoringSubjects($saved))->mapWithKeys(fn($label,$key)=>[$key=>$saved->data['lettergrade_'.$key]??''])]);
    }
    public function scoringCsvExport(Request $request){
        $this->exams->authorize($request->user(),'scoring-csv-export');
        $records=$this->query($request,'scoring-csv-export')->with(['center','campus'])->orderBy('campus_id')->orderBy('grade')->orderBy('name_kh')->get();
        $rows=$this->scoringImports->exportRows($records);$headers=$this->scoringImports->headers();$filename='g12-scoring-'.($request->input('academic_year')?:now()->format('Y-m-d')).'.csv';
        return response()->streamDownload(function()use($rows,$headers){$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,$headers);foreach($rows as $row)fputcsv($out,$row);fclose($out);},$filename,['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
    public function scoringCsvPreview(Request $request){
        $request->validate(['file'=>'required|file|extensions:csv,txt|max:20480']);$batch=$this->scoringImports->preview($request->user(),$request->file('file'));
        return response()->json(['id'=>$batch->id,'preview'=>$batch->summary]);
    }
    public function scoringCsvInspect(Request $request,G12ExamImport $batch){return response()->json(['id'=>$batch->id,'preview'=>$this->scoringImports->inspect($request->user(),$batch)]);}
    public function scoringCsvConfirm(Request $request,G12ExamImport $batch){$request->validate(['confirmed'=>'required|accepted']);return response()->json(['message'=>'CSV scores imported.','summary'=>$this->scoringImports->confirm($request->user(),$batch)]);}
    public function ocrSettings(Request $request){$this->exams->authorize($request->user(),'scoring-ocr-settings');return response()->json($this->resultOcr->status($request->user()));}
    public function saveOcrSettings(Request $request){
        $input=$request->validate(['enabled'=>'required|boolean','monthly_limit'=>'required|integer|min:1|max:999','school_aliases'=>'nullable|string|max:2000','credentials'=>'nullable|file|extensions:json|max:1024']);
        return response()->json(['message'=>'Image scanning settings saved.','ocr'=>$this->resultOcr->saveSetting($request->user(),$input,$request->file('credentials'))]);
    }
    public function ocrUpload(Request $request){
        $input=$request->validate(['academic_year'=>'required|string|max:9','center_id'=>'required|integer|exists:tb_g12_exam_center,id','language_exam'=>'required|string|max:80','class_selected'=>'required|string|max:150','room'=>'nullable|string|max:80','images'=>'required|array|min:1|max:250','images.*'=>'required|image|mimes:jpeg,jpg,png,webp|max:20480']);
        $images=$request->file('images');unset($input['images']);$batch=$this->resultOcr->upload($request->user(),$input,$images);return response()->json($this->resultOcr->preview($request->user(),$batch));
    }
    public function ocrProcess(Request $request,G12ExamImport $batch){return response()->json($this->resultOcr->processNext($request->user(),$batch));}
    public function ocrInspect(Request $request,G12ExamImport $batch){return response()->json($this->resultOcr->preview($request->user(),$batch));}
    public function ocrConfirm(Request $request,G12ExamImport $batch){
        $grades=['A','B','C','D','E','F',''];$input=$request->validate(['rows'=>'required|array|min:1','rows.*.record_id'=>'nullable|integer|exists:tb_g12_exam_record,id','rows.*.scores'=>'required|array','rows.*.scores.*'=>['nullable','string',Rule::in($grades)],'rows.*.score_rank'=>'nullable|numeric|min:0|max:999.999|decimal:0,3','rows.*.letter_grade'=>['nullable','string',Rule::in($grades)],'rows.*.version'=>'nullable|integer|min:1']);
        return response()->json(['message'=>'Scanned scores imported.','summary'=>$this->resultOcr->confirm($request->user(),$batch,$input['rows'])]);
    }
    public function saveCenter(Request $request,?G12ExamCenter $center=null){
        $this->exams->authorize($request->user(),'centers-manage');$data=$request->validate(['name'=>'required|string|max:255','active'=>'required|boolean']);
        $data['name_key']=Fields::centerKey($data['name']);if(G12ExamCenter::where('name_key',$data['name_key'])->when($center,fn($q)=>$q->where('id','!=',$center->id))->exists())$this->exams->fail('That exam center already exists.');
        $center??=new G12ExamCenter();$center->fill($data)->save();$this->exams->event($request->user(),'center-saved',$center->toArray());return response()->json(['message'=>'Exam center saved.']);
    }
    public function centerStatus(Request $request,G12ExamCenter $center){
        $this->exams->authorize($request->user(),'centers-manage');$data=$request->validate(['active'=>'required|boolean']);$previous=$center->active;
        $center->active=$data['active'];$center->save();$this->exams->event($request->user(),'center-status-updated',['center_id'=>$center->id,'source_id'=>$center->source_id,'name'=>$center->name,'from'=>$previous,'to'=>$center->active]);
        return response()->json(['message'=>$center->active?'Exam center activated.':'Exam center deactivated.','active'=>$center->active]);
    }
    public function centers(Request $request){
        $this->exams->authorize($request->user(),'centers');
        $data=$request->validate(['search'=>'nullable|string|max:150','per_page'=>['nullable',Rule::in(['10','25','50','100'])],'page'=>'nullable|integer|min:1','sort_by'=>['nullable',Rule::in(['source_id','name'])],'sort_dir'=>['nullable',Rule::in(['asc','desc'])]]);
        $sortBy=$data['sort_by']??'name';$sortDir=$data['sort_dir']??'asc';
        $query=G12ExamCenter::query()->when($data['search']??null,fn($q,$search)=>$q->where(fn($match)=>$match->where('name','like','%'.$search.'%')->orWhere('source_id','like','%'.$search.'%')))->orderBy($sortBy,$sortDir)->orderBy('id');
        $perPage=(int)($data['per_page']??10);$lastPage=max(1,(int)ceil($query->clone()->count()/$perPage));$page=min($request->integer('page',1),$lastPage);
        return response()->json($query->paginate($perPage,['id','source_id','name','active'],'page',$page));
    }
    public function preview(Request $request){
        $request->validate(['file'=>'required|file|extensions:xlsx|max:20480']);$batch=$this->exams->preview($request->user(),$request->file('file'));
        return response()->json(['id'=>$batch->id,'preview'=>$this->exams->inspect($request->user(),$batch)]);
    }
    public function template(Request $request){
        $this->exams->authorize($request->user(),'import');
        $campus=SchoolInfo::whereIn('id',Access::campusIds($request->user(),'import'))->orderBy('campus_name_en')->value('campus_name_en')??'';
        $centers=G12ExamCenter::where('active',true)->orderBy('name')->get(['source_id','name'])->toArray();
        $bytes=app(\App\Support\G12NationalExamTemplate::class)->generate($campus,$centers);
        return response($bytes,200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="g12-national-exams-import-template.xlsx"','Cache-Control'=>'private, no-store']);
    }
    public function inspect(Request $request,G12ExamImport $batch){
        $data=$request->validate(['maps'=>'nullable|array','maps.campuses'=>'nullable|array','maps.centers'=>'nullable|array']);
        return response()->json(['id'=>$batch->id,'preview'=>$this->exams->inspect($request->user(),$batch,$data['maps']??[])]);
    }
    public function confirm(Request $request,G12ExamImport $batch){
        $data=$request->validate(['confirmed'=>'required|accepted','maps'=>'nullable|array','versions'=>'required|array']);
        $result=$this->exams->confirm($request->user(),$batch,$data['maps']??[],$data['versions']);return response()->json(['message'=>'MoEYS import completed.','summary'=>$result]);
    }
    public function history(Request $request){
        $this->exams->authorize($request->user(),'imports');return response()->json(G12ExamImport::where('user_id',$request->user()->id)->latest('id')->limit(100)->get(['id','kind','filename','status','summary','created_at','confirmed_at']));
    }
    public function upload(Request $request,G12ExamRecord $record){
        $data=$request->validate(['kind'=>['required',Rule::in(G12NationalExamFiles::KINDS)],'file'=>'required|file|max:20480','replace'=>'nullable|boolean']);
        $file=$this->files->store($request->user(),$record,$data['kind'],$request->file('file')->get(),$request->file('file')->getClientOriginalName(),$request->boolean('replace'));
        return response()->json(['message'=>'File uploaded and optimized; previous versions are retained.','file'=>$this->fileSummary($file)]);
    }
    public function collection(Request $request,G12ExamRecord $record,string $type){
        $request->validate(['file'=>'nullable|file|max:20480']);$this->files->collection($request->user(),$record,$type,$request->except('file'),$request->file('file'));
        return response()->json(['message'=>'Certificate tracking saved.']);
    }
    private function assertValidPhotoUploads(Request $request): void {
        foreach((array)$request->file('files',[]) as $index=>$file){
            if(!$file instanceof UploadedFile||$file->isValid())continue;
            $name=$file->getClientOriginalName()?:'The selected file';$message=match($file->getError()){
                UPLOAD_ERR_INI_SIZE=>"{$name} exceeds the upload limit used by the website's PHP-FPM process (PHP error 1). Check for PHP-FPM pool or per-directory overrides.",
                UPLOAD_ERR_FORM_SIZE=>"{$name} exceeds the upload limit declared by the upload form (PHP error 2).",
                UPLOAD_ERR_PARTIAL=>"{$name} was only partially uploaded (PHP error 3). Check the connection and retry, or use a smaller ZIP.",
                UPLOAD_ERR_NO_FILE=>"No file was received for {$name} (PHP error 4). Choose the file again.",
                UPLOAD_ERR_NO_TMP_DIR=>"The server has no usable temporary upload directory (PHP error 6). Ask the administrator to check PHP's temporary folder.",
                UPLOAD_ERR_CANT_WRITE=>"The server could not write {$name} to temporary storage (PHP error 7). Check free disk space and temporary-folder permissions.",
                UPLOAD_ERR_EXTENSION=>"A PHP extension stopped the upload of {$name} (PHP error 8). Check the PHP-FPM log.",
                default=>"The server rejected {$name} before the photo importer could read it (PHP upload error {$file->getError()}).",
            };
            throw ValidationException::withMessages(["files.{$index}"=>$message]);
        }
    }
    public function photoPreview(Request $request){
        $this->assertValidPhotoUploads($request);
        $request->validate(['academic_year'=>'required|string|max:9','files'=>'required|array|min:1|max:100','files.*'=>'required|file|max:204800'],[
            'files.required'=>'Choose photos or a ZIP before previewing.',
            'files.*.uploaded'=>'The server rejected this upload before the photo importer could read it. Try a smaller ZIP or ask your server administrator to increase the upload limit.',
            'files.*.max'=>'Each ZIP upload must be no larger than 200 MB.',
        ]);
        $batch=$this->files->preview($request->user(),$request->input('academic_year'),$request->file('files'));
        $entries=collect($batch->payload['entries'])->map(fn($e,$i)=>collect($e)->only(['name','record_id','student','status','size'])->all()+['index'=>$i])->values();
        return response()->json(['id'=>$batch->id,'entries'=>$entries,'year'=>$batch->payload['year']]);
    }
    public function photoProcess(Request $request,G12ExamImport $batch,int $index){
        $data=$request->validate(['record_id'=>'nullable|integer','replace'=>'required|boolean']);return response()->json($this->files->process($request->user(),$batch,$index,$data['record_id']??null,$data['replace']));
    }
    public function file(Request $request,G12ExamFile $file){
        if($file->kind==='portrait')abort_unless(collect(['records','assign-centers','scoring','results','certificates','photos','reports'])->contains(fn($a)=>Access::allows($request->user(),$a,$file->record->campus_id)),403);
        else $this->exams->authorize($request->user(),'documents-view',$file->record->campus_id);
        $request->validate(['variant'=>'nullable|in:thumbnail','format'=>'nullable|in:jpg','quality'=>'nullable|integer|min:70|max:100']);
        if($request->input('variant')==='thumbnail'&&$request->input('format')!=='jpg'){
            $path=$file->thumbnail_path?:$file->path;abort_unless(Storage::disk('local')->exists($path),404);
            return Storage::disk('local')->response($path,'certificate-thumbnail.webp',['Content-Type'=>$file->thumbnail_path?'image/webp':$file->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, max-age=3600'],'inline');
        }
        abort_unless(Storage::disk('local')->exists($file->path),404);
        if($request->input('format')==='jpg'){
            abort_unless(str_starts_with($file->mime,'image/'),422);
            $certificate=isset(\App\Support\G12CertificateFilename::SUFFIXES[$file->kind]);
            $jpeg=$this->certificateImages->jpeg(Storage::disk('local')->get($file->path),$certificate?100:$request->integer('quality',94));
            $base=preg_replace('/[^A-Za-z0-9._-]+/','-',pathinfo($file->original_name,PATHINFO_FILENAME));$downloadName=trim($base,'-.')?:'certificate';
            $name=$certificate?\App\Support\G12CertificateFilename::make($file->record,$file->kind,'jpg'):$downloadName.'-high-quality.jpg';
            $disposition=\Symfony\Component\HttpFoundation\HeaderUtils::makeDisposition($request->boolean('inline')?'inline':'attachment',$name,\Illuminate\Support\Str::ascii($name));
            return response($jpeg,200,['Content-Type'=>'image/jpeg','Content-Length'=>(string)strlen($jpeg),'Content-Disposition'=>$disposition,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-store, private']);
        }
        $name=isset(\App\Support\G12CertificateFilename::SUFFIXES[$file->kind])?\App\Support\G12CertificateFilename::make($file->record,$file->kind,$file->mime==='application/pdf'?'pdf':'webp'):($file->kind==='portrait'?basename($file->path):$file->original_name);
        return Storage::disk('local')->response($file->path,$name,['Content-Type'=>$file->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-store, private'],$request->boolean('download')?'attachment':'inline');
    }
    public function photo(Request $request,G12ExamRecord $record){
        abort_unless(in_array((int)$record->campus_id,Access::reportCampuses($request->user(),'records'),true)||Access::allows($request->user(),'assign-centers',$record->campus_id)||Access::allows($request->user(),'scoring',$record->campus_id)||in_array((int)$record->campus_id,Access::reportCampuses($request->user()),true)||in_array((int)$record->campus_id,Access::reportCampuses($request->user(),'certificates'),true)||Access::allows($request->user(),'photos',$record->campus_id)||Access::allows($request->user(),'reports',$record->campus_id),403);
        abort_unless($record->photo_path&&Storage::disk('local')->exists($record->photo_path),404);
        return Storage::disk('local')->response($record->photo_path,null,['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-store, private']);
    }
    public function report(Request $request){
        if($request->input('tab')==='results'||$request->filled('report_type'))return $this->resultReport($request);
        $this->exams->authorize($request->user(),'export');$request->validate(['format'=>['required',Rule::in(['print','xlsx','pdf'])]]);
        $records=$this->query($request,'export')->with(['center','campus','certificates'])->orderBy('academic_year')->orderBy('name_en')->get();
        $format=$request->input('format');
        if(in_array($format,['print','pdf'],true)){
            $imageData=function(string $disk,?string $path): ?string {
                if(!$path||!Storage::disk($disk)->exists($path))return null;
                $mime=Storage::disk($disk)->mimeType($path)?:'application/octet-stream';
                return 'data:'.$mime.';base64,'.base64_encode(Storage::disk($disk)->get($path));
            };
            $branding=BrandingSetting::current();$reportLogo=$imageData('public',$branding->report_logo_1_path);
            $photoUrls=$records->mapWithKeys(fn($record)=>[$record->id=>$imageData('local',$record->photo_path)]);
            $filters=$request->only(['academic_year','language_exam','class_selected','campus_id','grade','search']);
            $reportCampus=filled($filters['campus_id']??null)?SchoolInfo::find($filters['campus_id']):null;
            $fontPath=public_path('fonts/khmer/KhmerOSsiemreap.ttf');
            $khmerFontData=is_file($fontPath)?'data:font/truetype;base64,'.base64_encode(file_get_contents($fontPath)):null;
            $data=compact('records','reportLogo','photoUrls','filters','reportCampus','khmerFontData')+['pdfExport'=>$format==='pdf','reportDate'=>now('Asia/Bangkok')];
            if($format==='print')return view('g12-national-exams.report',$data);
            File::ensureDirectoryExists(storage_path('fonts'),0755,true);
            return Pdf::loadView('g12-national-exams.report',$data)->setPaper('a4','landscape')->download('g12-list-of-candidates.pdf');
        }
        $labels=Fields::labels();$rows=[array_values($labels)+[]];$rows[0]=array_merge(array_values($labels),['Soft Certificate Status','Soft Collected Date','Hard Certificate Status','Hard Collected Date']);
        foreach($records as $r){$values=$r->data;foreach(['academic_year'=>$r->academic_year,'student_id'=>$r->student_code,'campus'=>$r->campus?->campus_name_en,'g12_exam_center'=>$r->center?->name] as $k=>$v)$values[$k]=$v;
            $soft=$r->certificates->firstWhere('type','soft');$hard=$r->certificates->firstWhere('type','hard');
            $rows[]=array_merge(array_map(fn($key)=>(string)($values[$key]??''),array_keys($labels)),[$soft?->status??'',$soft?->collected_date??'',$hard?->status??'',$hard?->collected_date??'']);}
        return response(app(ScholarshipExport::class)->xlsx($rows),200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="g12-national-exams.xlsx"']);
    }
    private function resultReport(Request $request){
        $this->exams->authorize($request->user(),'results-export');
        $input=$request->validate(['format'=>['required',Rule::in(['print','xlsx','pdf'])],'report_type'=>['required',Rule::in(array_keys(G12ResultReports::TYPES))]]);
        $request->validate(['report_date'=>['nullable','date_format:Y-m-d'],'report_location'=>['nullable','string','max:150']]);
        $records=$this->query($request,'results-export')->with(['center','campus','certificates'])->orderBy('academic_year')->orderBy('name_kh')->get();
        $report=$this->resultReports->prepare($records,$input['report_type']);
        $filters=$request->only(['academic_year','language_exam','class_selected','campus_id','grade','result_status','search']);
        $selectedSchool=filled($filters['campus_id']??null)?SchoolInfo::find($filters['campus_id']):null;
        $selectedSchoolHeading='វិ. សាលាវេស្ទើនអន្តរជាតិ';
        if($selectedSchool){
            $campusName=trim($selectedSchool->campus_name_kh?:$selectedSchool->campus_name_en?:'');
            if($campusName!=='')$selectedSchoolHeading.=' ('.$campusName.')';
        }
        $recordSchoolNames=$records->map(fn($record)=>trim((string)($record->data['school_name']??'')))->filter()->unique()->values();
        if($selectedSchool&&filled($filters['language_exam']??null)&&$recordSchoolNames->isNotEmpty())$selectedSchoolHeading=$recordSchoolNames->implode(' / ');
        if(!$selectedSchool)$selectedSchoolHeading='វិ. សាលាវេស្ទើនអន្តរជាតិ';
        if(filled($filters['campus_id']??null))$filters['campus']=SchoolInfo::find($filters['campus_id'])?->campus_name_en;
        unset($filters['campus_id']);
        $statisticsDates=[];
        if($input['report_type']==='statistics-doeys'){
            [$statisticsDates['khmerLunarDate'],$statisticsDates['khmerSolarDate']]=app(ReportsController::class)->moeysKhmerDateLines($request->input('report_date'),$selectedSchool,$request->input('report_location','រាជធានីភ្នំពេញ'));
        }
        if($input['format']==='xlsx'){
            $filename=$this->resultReports->filename($input['report_type'],'xlsx');
            $workbook=in_array($input['report_type'],['grade-a','grade-a-campus','result-list'],true)
                ?app(\App\Support\G12GradeAWorkbook::class)->generate($report,$filters)
                :app(\App\Support\G12StatisticsWorkbook::class)->generate($report+['selectedSchoolName'=>$selectedSchoolHeading,'reportDate'=>now('Asia/Bangkok')]+$statisticsDates,$filters);
            return response($workbook,200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="'.$filename.'"']);
        }
        $fontPath=public_path('fonts/khmer/KhmerOSsiemreap.ttf');$khmerFontData=is_file($fontPath)?'data:font/truetype;base64,'.base64_encode(file_get_contents($fontPath)):null;
        $muolFontPath=public_path('fonts/khmer/KhmerOSmuollight.ttf');$khmerMuolFontData=is_file($muolFontPath)?'data:font/truetype;base64,'.base64_encode(file_get_contents($muolFontPath)):null;
        $data=$report+['filters'=>$filters,'selectedSchoolName'=>$selectedSchoolHeading,'reportLogo'=>app(ScholarshipExport::class)->reportLogo(1),'khmerFontData'=>$khmerFontData,'khmerMuolFontData'=>$khmerMuolFontData,'reportDate'=>now('Asia/Bangkok'),'pdfExport'=>$input['format']==='pdf'];
        $data+=$statisticsDates;
        if($input['format']==='print')return view('g12-national-exams.result-report',$data);
        if(in_array($input['report_type'],array_keys(G12ResultReports::TYPES),true))return response(app(\App\Support\G12GradeAPdf::class)->render($data),200,[
            'Content-Type'=>'application/pdf',
            'Content-Disposition'=>'attachment; filename="'.$this->resultReports->filename($input['report_type'],'pdf').'"',
        ]);
        File::ensureDirectoryExists(storage_path('fonts'),0755,true);
        return Pdf::loadView('g12-national-exams.result-report',$data)->setPaper('a4',$report['orientation'])->download($this->resultReports->filename($input['report_type'],'pdf'));
    }
}
