<?php
namespace App\Services;
use App\Models\{WmiPolicyDocument,WmiYear,WmiExamCenter,BrandingSetting};
use Illuminate\Support\Facades\{DB,Schema,Storage,Validator};
use Illuminate\Validation\ValidationException;

class WmiPolicyDocuments
{
    public const KINDS=['schedule'=>'Contest Schedule','candidate'=>'Candidate Exam Policy','invigilator'=>'Invigilator Duties','controller'=>'Controller Duties'];
    public function defaults(string $kind,WmiYear $year): array
    {
        $rules=match($kind){
            'candidate'=>[
                'Wear your school uniform and Exam ID Card.',
                'Bring only pencils (2B), an eraser and a ruler. Smartphones, electronic devices and calculators are not allowed.',
                'Arrive at the exam center 30 minutes before the examination starts.',
                'Do not arrive later than 15 minutes before the examination time. Otherwise, you may not be allowed to take the exam.',
                'Do not cheat or use the phone while taking the test. Otherwise, you will be disqualified and dismissed from the exam.',
                'Sit in your assigned seat as written on your card.',
                'Write your name, room number and seat number on the answer sheet.',
                'Write your answers on your answer sheet.',
                'Leave the answer sheet on the table when the time is up.',
            ],
            'controller'=>[
                'Arrive at the exam center 30 minutes before the start of the exam.',
                'Collect exam papers from the central exam committee and distribute them to the invigilators at exam rooms 5 minutes before the exam starts.',
                'Check the invigilators’ management of all student documents and bags.',
                'Check the student seat arrangement of invigilators. Change the seat plan if the current plan is not appropriate.',
                'Make sure student attendance checking is done properly.',
                'Help keep good order during exams.',
                'Solve all exam-related problems and incidents which may happen.',
                'Stop or suspend invigilators who do not follow the exam policies and report to the exam center head.',
                'Check the number of exam papers with invigilators before they submit them to the central exam committee.',
            ],
            'invigilator'=>[
                'Arrive at the exam center and sign on the attendance sheet 30 minutes before the start of the exam.',
                'Go to the assigned room 15 minutes before the start of the exam.',
                'Collect all student documents and put them aside.',
                'Ask students to turn off their cell phones and ensure that they have only the permitted materials: pencils, an eraser and a ruler. Smartphones, electronic devices and calculators are not allowed.',
                'Ask students to sit at the assigned seat as written on their exam ID cards.',
                'Check class attendance appropriately and ask students to sign on the attendance sheet.',
                'Do not leave the class unattended, chat, use the phone, or help students answer questions.',
                'Instruct students on how to properly fill in the circles on the answer sheet.',
                'Collect all exam papers, even unanswered ones.',
                'Count the papers and put them in ascending seat-number order before giving them to the central exam committee when all answer sheets are collected.',
                'Allow students to leave only after you are sure all exam papers are collected.',
                'Do not allow any students to leave early.',
                'Ask exam controllers to assist if there are any incidents.',
            ],default=>[],
        };
        return ['title'=>match($kind){'candidate'=>'WMI Exam Rules','controller'=>'Exam Controller Duties','invigilator'=>'Invigilating Policy',default=>'Contest Schedule'},
            'intro'=>match($kind){'candidate'=>'Students must:','controller'=>'Controllers shall:','invigilator'=>'The invigilators shall:',default=>''},
            'rules'=>$rules,'issue_date'=>now()->toDateString(),'issuer'=>'WMI Organizing Committee',
            'exam_date'=>$year->contest_date?->format('Y-m-d'),'exam_start'=>substr($year->exam_start??'',0,5),'exam_end'=>substr($year->exam_end??'',0,5),
            'section_a'=>'Logical Reasoning','section_b'=>'Applications','remarks'=>'',
            'notes'=>['Electronic devices like calculators, computers, smart watches, or mobile phones are not allowed.','This schedule is subject to change based on necessity.']];
    }
    public function scope(string $kind,?int $center): string{return $kind==='schedule'?'schedule:'.$center:$kind;}
    private function fail(string $message): never{throw ValidationException::withMessages(['document'=>$message]);}
    public function save(WmiYear $year,?WmiExamCenter $center,string $kind,array $input,?int $id,int $version,?int $actor): WmiPolicyDocument
    {
        abort_unless(isset(self::KINDS[$kind]),422);
        if($kind==='schedule')abort_unless($center&&(int)$center->wmi_year_id===$year->id,422,'Select an exam center in this WMI year.');else $center=null;
        return DB::transaction(function()use($year,$center,$kind,$input,$id,$version,$actor){
            WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();$scope=$this->scope($kind,$center?->id);
            $record=$id?WmiPolicyDocument::where('wmi_year_id',$year->id)->where('scope',$scope)->lockForUpdate()->findOrFail($id):null;
            if($record&&($record->status!=='draft'||$record->version!==$version))$this->fail('Only the current draft can be saved. Reload this document.');
            if(!$record&&(WmiPolicyDocument::where('wmi_year_id',$year->id)->where('scope',$scope)->exists()||$version!==0))$this->fail('A document already exists. Open its latest revision.');
            $data=Validator::make($input,[
                'title'=>'required|string|max:180','intro'=>'nullable|string|max:300','issue_date'=>'required|date_format:Y-m-d','issuer'=>'required|string|max:180',
                'rules'=>'nullable|string|max:30000','notes'=>'nullable|string|max:5000','remarks'=>'nullable|string|max:1000',
                'exam_date'=>($kind==='schedule'?'required':'nullable').'|date_format:Y-m-d',
                'exam_start'=>($kind==='schedule'?'required':'nullable').'|date_format:H:i','exam_end'=>($kind==='schedule'?'required':'nullable').'|date_format:H:i',
                'section_a'=>($kind==='schedule'?'required':'nullable').'|string|max:180','section_b'=>($kind==='schedule'?'required':'nullable').'|string|max:180',
            ])->validate();
            if($kind==='schedule'&&$data['exam_end']<=$data['exam_start'])$this->fail('Exam end time must be after its start time.');
            foreach(['rules','notes'] as $key){$data[$key]=array_values(array_filter(array_map('trim',preg_split('/\R/',$data[$key]??'')),fn($line)=>$line!==''));if(count($data[$key])>100)$this->fail('Use no more than 100 lines per list.');}
            if($kind!=='schedule'&&!$data['rules'])$this->fail('Enter at least one policy or duty.');
            $record??=new WmiPolicyDocument(['wmi_year_id'=>$year->id,'wmi_exam_center_id'=>$center?->id,'kind'=>$kind,'scope'=>$scope,'revision'=>1,'created_by'=>$actor]);
            $record->fill(['content'=>$data,'version'=>$version+1])->save();return $record->fresh();
        });
    }
    public function transition(WmiPolicyDocument $document,string $action,int $version,?int $actor): WmiPolicyDocument
    {
        return DB::transaction(function()use($document,$action,$version,$actor){
            WmiYear::whereKey($document->wmi_year_id)->lockForUpdate()->firstOrFail();$record=WmiPolicyDocument::lockForUpdate()->findOrFail($document->id);
            if($record->version!==$version)$this->fail('This document changed. Reload before continuing.');
            if($action==='approve'){
                if($record->status!=='draft')$this->fail('Only drafts can be approved.');
                $content=$record->content;$content['school_logo']=$this->schoolLogo();$content['wmi_logo']=$this->wmiLogo();$content['approved_center']=$record->center?->name;$content['approved_year']=$record->year->year;
                $record->fill(['status'=>'approved','content'=>$content,'approved_by'=>$actor,'approved_at'=>now(),'version'=>$version+1])->save();return $record->fresh();
            }
            abort_unless($action==='revise',404);
            if($record->status!=='approved'||WmiPolicyDocument::where('wmi_year_id',$record->wmi_year_id)->where('scope',$record->scope)->where('revision','>',$record->revision)->exists())$this->fail('Open the latest approved revision before creating a new draft.');
            return WmiPolicyDocument::create(['wmi_year_id'=>$record->wmi_year_id,'wmi_exam_center_id'=>$record->wmi_exam_center_id,'kind'=>$record->kind,'scope'=>$record->scope,'revision'=>$record->revision+1,'version'=>0,'content'=>$record->content,'created_by'=>$actor]);
        });
    }
    public function schoolLogo(): ?string
    {
        $path=BrandingSetting::current()->report_logo_1_path;
        if($path&&Storage::disk('public')->exists($path)&&Storage::disk('public')->size($path)<=2*1024*1024){$mime=Storage::disk('public')->mimeType($path);if(in_array($mime,['image/png','image/jpeg','image/webp']))return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));}return null;
    }
    public function wmiLogo(): string{return 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')));}
    public function snapshot(WmiPolicyDocument $record): array
    {
        $approved=$record->status==='approved';
        return ['id'=>$record->id,'kind'=>$record->kind,'revision'=>$record->revision,'status'=>$record->status,'year'=>$approved?($record->content['approved_year']??$record->year->year):$record->year->year,'center'=>$approved?($record->content['approved_center']??$record->center?->name):$record->center?->name,'content'=>$record->content];
    }
    public function approvedForCenter(int $year,int $center): array
    {
        if(!Schema::hasTable('wmi_policy_documents'))return [];
        return WmiPolicyDocument::with(['year','center'])->where('wmi_year_id',$year)->where('status','approved')->where(fn($q)=>$q->whereNull('wmi_exam_center_id')->orWhere('wmi_exam_center_id',$center))->orderByDesc('revision')->get()->unique('scope')->map(fn($record)=>$this->snapshot($record))->values()->all();
    }
    public function visible(array $document,array $assignments): array
    {
        $roles=array_column($assignments,'group');
        return array_values(array_filter($document['policies']??[],fn($policy)=>in_array($policy['kind'],['schedule','candidate'])||($policy['kind']==='invigilator'&&in_array('invigilating',$roles))||($policy['kind']==='controller'&&in_array('controllers',$roles))));
    }
}
