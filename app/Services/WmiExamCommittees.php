<?php
namespace App\Services;

use App\Models\{WmiYear,WmiExamCenter,WmiExamCommittee,WmiRegistration,WmiInvigilatorAssignment,BrandingSetting};
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Validation\{Rule,ValidationException};

class WmiExamCommittees
{
    public const GROUPS=[
        'supervision'=>'Examination Center Supervision','central'=>'Central Exam Committee','security'=>'Security Committee',
        'controllers'=>'Exam Controllers','invigilating'=>'Invigilating Committee','data-entry'=>'Exam Data Entry Committee',
    ];
    public const DUTIES=[
        'supervision'=>'Oversee the examination process, exam controllers and invigilators, and the secure handling of examination materials.',
        'central'=>'Coordinate candidate registration, examination materials and communication with the examination center.',
        'security'=>'Maintain safety, access control and order throughout the examination center.',
        'controllers'=>'Control the exam process, invigilators and students in the assigned rooms.',
        'invigilating'=>'Supervise students taking the examination in the assigned rooms.',
        'data-entry'=>'Enter and verify examination data and support the accurate preparation of examination results.',
    ];
    public function defaults(): array
    {
        return ['details'=>['issue_date'=>now()->toDateString(),'prepared_name'=>'','prepared_position'=>'','approver_name'=>'','approver_position'=>'','issue_location'=>'Phnom Penh'],
            'members'=>[],'meetings'=>[],'invigilator_users'=>[]];
    }
    private function fail(string $message,string $key='committee'): never{throw ValidationException::withMessages([$key=>$message]);}
    public function rooms(int $year,int $center): array
    {
        return WmiRegistration::where('wmi_year_id',$year)->where('wmi_exam_center_id',$center)->whereNotNull('room_no')->distinct()->orderBy('room_no')->pluck('room_no')->map(fn($n)=>(int)$n)->all();
    }
    public function invigilators(int $year,int $center): array
    {
        return WmiInvigilatorAssignment::with(['person','substitute'])->where('wmi_year_id',$year)->where('wmi_exam_center_id',$center)->orderBy('room_no')->orderBy('slot')->get()->map(function($duty){
            $person=$duty->effectivePerson();
            return ['group'=>'invigilating','name'=>$person?->name??'Unassigned substitute','position'=>$person?->position??'','campus'=>$person?->campus??'','phone'=>$person?->phone??'',
                'title'=>'Invigilator','rooms'=>[(int)$duty->room_no],'slot'=>(int)$duty->slot,'overall'=>false,'quantity'=>1,'person_id'=>$person?->id,'attendance'=>$duty->attendance];
        })->all();
    }
    private function validateContent(array $input,array $rooms): array
    {
        $data=Validator::make($input,[
            'declaration_number'=>'nullable|string|max:100','details'=>'required|array:issue_date,prepared_name,prepared_position,approver_name,approver_position,issue_location,prepared_staff_id,approver_staff_id',
            'details.prepared_staff_id'=>'nullable|integer|min:1','details.approver_staff_id'=>'nullable|integer|min:1',
            'details.issue_date'=>'required|date_format:Y-m-d','details.prepared_name'=>'nullable|string|max:180','details.prepared_position'=>'nullable|string|max:180',
            'details.approver_name'=>'nullable|string|max:180','details.approver_position'=>'nullable|string|max:180','details.issue_location'=>'required|string|max:180',
            'members'=>'present|array|max:200','members.*'=>'array:group,staff_id,user_id,name,position,campus,phone,title,rooms,overall,quantity',
            'members.*.user_id'=>['nullable','integer',Rule::exists('users','id')->where('status',1)],
            'invigilator_users'=>'sometimes|array|max:2000','invigilator_users.*'=>['nullable','integer',Rule::exists('users','id')->where('status',1)],
            'members.*.group'=>['required',Rule::in(array_keys(self::GROUPS))],'members.*.staff_id'=>'nullable|integer|min:1',
            'members.*.name'=>'required|string|max:255','members.*.position'=>'required|string|max:180','members.*.campus'=>'nullable|string|max:150',
            'members.*.phone'=>'nullable|string|max:40','members.*.title'=>'required|string|max:100','members.*.overall'=>'required|boolean','members.*.quantity'=>'required|integer|min:1|max:1000',
            'members.*.rooms'=>'present|array|max:1000','members.*.rooms.*'=>['integer',Rule::in($rooms)],
            'meetings'=>'present|array|max:10','meetings.*'=>'array:date,time,location,groups','meetings.*.date'=>'required|date_format:Y-m-d',
            'meetings.*.time'=>'required|date_format:H:i','meetings.*.location'=>'required|string|max:255','meetings.*.groups'=>'required|array|min:1|max:6','meetings.*.groups.*'=>['required',Rule::in(array_keys(self::GROUPS))],
        ])->validate();
        foreach(['prepared','approver'] as $role){
            if(!empty($data['details'][$role.'_staff_id'])){
                $staff=\App\Models\Staff::with('position')->where('status',true)->find($data['details'][$role.'_staff_id']);
                if(!$staff)$this->fail('Select an active HRM staff member.','details.'.$role.'_staff_id');
                $data['details'][$role.'_name']=$staff->name_en?:$staff->name_kh;
                $data['details'][$role.'_position']=$staff->position?->name??'';
            }
        }
        foreach($data['members'] as $index=>&$member){
            if(!empty($member['staff_id'])&&!\App\Models\Staff::whereKey($member['staff_id'])->where('status',true)->exists())$this->fail('Select an active staff member or use a manual entry.','members.'.$index.'.staff_id');
            $member['name']=trim($member['name']);$member['position']=trim($member['position']);$member['title']=trim($member['title']);
            $member['rooms']=array_values(array_unique(array_map('intval',$member['rooms'])));sort($member['rooms']);$member['overall']=(bool)$member['overall'];
            if($member['group']!=='controllers'&&$member['rooms'])$this->fail('Assign rooms to controllers here. Invigilator rooms are managed in Assign Invigilators.');
            if($member['group']==='controllers'&&!$member['overall']&&!$member['rooms'])$this->fail('Select rooms or Overall for each exam controller.');
            if(!$member['name']||!$member['position']||!$member['title'])$this->fail('Enter the name, position and committee title for every member.');
        }
        unset($member);
        $data['declaration_number']=trim($data['declaration_number']??'')?:null;
        return $data;
    }
    /** The year lock uses the same ordering as the existing invigilator service. */
    private function locked(WmiYear $year,WmiExamCenter $center): void
    {
        WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
        $locked=WmiExamCenter::whereKey($center->id)->lockForUpdate()->firstOrFail();
        abort_unless((int)$locked->wmi_year_id===(int)$year->id,422,'Choose an exam center in the selected WMI year.');
    }
    private function checkVersion(WmiExamCommittee $record,int $version): void
    {
        if($record->version!==$version)$this->fail('This declaration changed. Reload before saving or changing its status.');
    }
    public function save(WmiYear $year,WmiExamCenter $center,array $input,?int $id,int $version,?int $actor): WmiExamCommittee
    {
        return DB::transaction(function()use($year,$center,$input,$id,$version,$actor){
            $this->locked($year,$center);
            $record=$id?WmiExamCommittee::where('wmi_year_id',$year->id)->where('wmi_exam_center_id',$center->id)->lockForUpdate()->findOrFail($id):null;
            if($record){$this->checkVersion($record,$version);if($record->status!=='draft')$this->fail('Only draft declarations can be edited. Return an approved declaration to draft, or create a revision of an issued declaration.');}
            elseif(WmiExamCommittee::where('wmi_exam_center_id',$center->id)->exists())$this->fail('A declaration already exists for this exam center. Reload it before editing.');
            elseif($version!==0)$this->fail('Reload this exam center before creating its first declaration.');
            $data=$this->validateContent($input,$this->rooms($year->id,$center->id));
            $people=array_column($this->invigilators($year->id,$center->id),'person_id');
            foreach(array_keys($data['invigilator_users']??[]) as $personId)if(!in_array((int)$personId,$people,true))$this->fail('Link accounts only to the current exam center invigilators.','invigilator_users');
            if($data['declaration_number']&&WmiExamCommittee::where('wmi_year_id',$year->id)->where('declaration_number',$data['declaration_number'])->where('wmi_exam_center_id','!=',$center->id)->exists())$this->fail('This declaration number is already used by another exam center.','declaration_number');
            $record??=new WmiExamCommittee(['wmi_year_id'=>$year->id,'wmi_exam_center_id'=>$center->id,'revision'=>1,'status'=>'draft','created_by'=>$actor]);
            $record->fill(['declaration_number'=>$data['declaration_number'],'content'=>array_intersect_key($data,array_flip(['details','members','meetings','invigilator_users'])),'updated_by'=>$actor,'version'=>$version+1])->save();
            return $record->fresh();
        });
    }
    public function material(WmiExamCommittee $record): array
    {
        $year=$record->year;$center=$record->center;$rooms=$this->rooms($year->id,$center->id);$invigilators=$this->invigilators($year->id,$center->id);
        $policies=app(WmiPolicyDocuments::class)->approvedForCenter($year->id,$center->id);
        $schedule=collect($policies)->firstWhere('kind','schedule')['content']??null;
        $source=['year'=>$year->only(['year','contest_date','exam_start','exam_end']),'center'=>$center->only(['name','location']),'rooms'=>$rooms,'invigilators'=>$invigilators];
        if($policies)$source['policies']=$policies;
        $groups=[];foreach(self::GROUPS as $key=>$label)$groups[$key]=['label'=>$label,'duty'=>self::DUTIES[$key],'members'=>array_values(array_filter($record->content['members'],fn($m)=>$m['group']===$key))];
        $groups['invigilating']['members']=[...$groups['invigilating']['members'],...$invigilators];
        return ['year'=>(int)$year->year,'center'=>$center->name,'location'=>$center->location,'exam_date'=>$schedule['exam_date']??$year->contest_date?->format('Y-m-d'),'exam_start'=>$schedule['exam_start']??substr($year->exam_start??'',0,5),'exam_end'=>$schedule['exam_end']??substr($year->exam_end??'',0,5),'policies'=>$policies,
            'declaration_number'=>$record->declaration_number,'revision'=>$record->revision,'rooms'=>$rooms,'room_count'=>count($rooms),'details'=>$record->content['details'],'meetings'=>$record->content['meetings'],'groups'=>$groups,'source_hash'=>hash('sha256',json_encode($source))];
    }
    private function validateReady(WmiExamCommittee $record,array $snapshot): void
    {
        $this->validateContent(['declaration_number'=>$record->declaration_number,...$record->content],$snapshot['rooms']);
        if(!$record->declaration_number)$this->fail('Enter a declaration number before approval.');
        foreach(['prepared_name','prepared_position','approver_name','approver_position'] as $key)if(!filled($snapshot['details'][$key]??null))$this->fail('Complete Prepared By and Approved By before approval.');
        if(!$snapshot['exam_date']||!$snapshot['exam_start']||!$snapshot['exam_end'])$this->fail('Approve a center schedule in Schedule & Policies, or set the examination date and start/end times in WMI Settings.');
        if(!$snapshot['rooms'])$this->fail('Allocate candidate rooms for this exam center before approval.');
        foreach($snapshot['groups'] as $group)if(!$group['members'])$this->fail('Add at least one member to '.$group['label'].' before approval.');
        $coverage=[];$people=[];
        foreach($snapshot['groups']['invigilating']['members'] as $member){
            if(!isset($member['slot']))continue;
            if(!$member['person_id'])$this->fail('Select a present substitute for each absent invigilator.');
            if(isset($people[$member['person_id']]))$this->fail('An invigilator is assigned to more than one room or slot.');$people[$member['person_id']]=true;
            $coverage[$member['rooms'][0]][]=$member['slot'];
        }
        foreach($snapshot['rooms'] as $room){$slots=$coverage[$room]??[];sort($slots);if($slots!==[1,2])$this->fail('Room '.$room.' must have two invigilators assigned in Settings.');}
        if(array_diff(array_keys($coverage),$snapshot['rooms']))$this->fail('An invigilator assignment references a room with no candidates. Review room assignments.');
        $controllers=$snapshot['groups']['controllers']['members'];$overall=collect($controllers)->contains(fn($m)=>$m['overall']);
        $covered=array_merge(...array_map(fn($m)=>$m['rooms'],$controllers));
        if(!$overall&&array_diff($snapshot['rooms'],$covered))$this->fail('Assign a controller to each room, or add an Overall controller.');
    }
    public function transition(WmiExamCommittee $committee,string $action,int $version,?int $actor): WmiExamCommittee
    {
        return DB::transaction(function()use($committee,$action,$version,$actor){
            $this->locked($committee->year,$committee->center);
            $record=WmiExamCommittee::lockForUpdate()->findOrFail($committee->id);$this->checkVersion($record,$version);
            if($action==='approve'){
                if($record->status!=='draft')$this->fail('Only draft declarations can be approved.');
                $snapshot=$this->material($record);$this->validateReady($record,$snapshot);
                $snapshot=app(WmiCommitteeNotifications::class)->linkAssignments($snapshot,$record->content);
                $branding=BrandingSetting::current();$snapshot['footer']=strip_tags($branding->footer_text??'Western International School');$snapshot['logo']=null;
                $path=$branding->report_logo_1_path;
                if($path&&Storage::disk('public')->exists($path)&&Storage::disk('public')->size($path)<=2*1024*1024){$mime=Storage::disk('public')->mimeType($path);if(in_array($mime,['image/png','image/jpeg','image/webp'],true))$snapshot['logo']='data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));}
                $record->fill(['status'=>'approved','snapshot'=>$snapshot,'approved_by'=>$actor,'approved_at'=>now()]);
            }elseif($action==='issue'){
                if($record->status!=='approved')$this->fail('Approve the declaration before issuing it.');
                if(!hash_equals($record->snapshot['source_hash'],$this->material($record)['source_hash']))$this->fail('The exam schedule, policies, rooms or invigilators changed after approval. Return to draft and approve the updated declaration.');
                $record->fill(['status'=>'issued','issued_by'=>$actor,'issued_at'=>now()]);
            }elseif($action==='draft'){
                if($record->status!=='approved')$this->fail('Only approved declarations can be returned to draft.');
                $record->fill(['status'=>'draft','snapshot'=>null,'approved_by'=>null,'approved_at'=>null]);
            }elseif($action==='revise'){
                if($record->status!=='issued')$this->fail('Create revisions from an issued declaration.');
                if(WmiExamCommittee::where('wmi_exam_center_id',$record->wmi_exam_center_id)->where('revision','>',$record->revision)->exists())$this->fail('A newer revision exists. Open it from Declaration History.');
                return WmiExamCommittee::create(['wmi_year_id'=>$record->wmi_year_id,'wmi_exam_center_id'=>$record->wmi_exam_center_id,'revision'=>$record->revision+1,'version'=>0,'status'=>'draft','declaration_number'=>$record->declaration_number,'content'=>$record->content,'created_by'=>$actor,'updated_by'=>$actor]);
            }else abort(404);
            $record->version++;$record->updated_by=$actor;$record->save();
            if($action==='approve')app(WmiCommitteeNotifications::class)->approved($record);
            return $record->fresh();
        });
    }
}
