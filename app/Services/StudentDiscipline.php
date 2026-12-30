<?php
namespace App\Services;

use App\Models\{StudentSupportCase,StudentSupportEncounter,User,SchoolInfo};
use App\Support\StudentSupportPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentDiscipline
{
    public const KINDS=['category'=>'Issue categories','issue'=>'Specific issues','level'=>'Disciplinary levels','consequence'=>'Consequences','role'=>'Involved / referral roles','relationship'=>'Assign Relationship'];

    public static function seed(string $program): void
    {
        $categories=[
            'ACADEMIC'=>['Academic','Homework not submitted','Incomplete lesson notes','Cheating in examinations','Unauthorized use of AI','Plagiarism'],
            'BEHAVIOUR'=>['Behaviour','Bullying','Inappropriate language','Sleeping in class','Disruptive classroom behaviour','Other behaviour concern'],
            'DRESS'=>['Dress Code Violation','Uniform','Shoes','Sports dress code'],
            'DEVICE'=>['Device Policy Violation','Games or social media during lessons','Unauthorized phone use','Cyberbullying'],
            'RISK'=>['Risky Behaviour','Fighting or violence','Vaping or smoking','Alcohol','Substance use','Harassment','Gang involvement','Other safety concern'],
        ];
        $add=static function($kind,$code,$name,$order,$parent=null,$active=true)use($program){return DB::table('student_support_discipline_options')->insertGetId(['program'=>$program,'kind'=>$kind,'code'=>$code,'name_en'=>$name,'parent_id'=>$parent,'sort_order'=>$order,'active'=>$active,'requires_approval'=>true,'requires_document'=>false,'created_at'=>now(),'updated_at'=>now()]);};
        $categoryOrder=0;
        foreach($categories as $code=>$names){$id=$add('category',$code,array_shift($names),++$categoryOrder);foreach($names as $i=>$name)$add('issue',$code.'_'.($i+1),$name,$i+1,$id);}
        for($i=1;$i<=5;$i++)$add('level','LEVEL-'.$i,'Level '.$i,$i);
        for($i=1;$i<=7;$i++)$add('consequence',sprintf('DO-%02d',$i),sprintf('DO-%02d',$i),$i,null,false);
        foreach(['HOMEROOM'=>'Homeroom Teacher','KH-COORD'=>'Khmer Coordinator','VSP'=>'Vice School Principal','COUNSELLOR'=>'School Counsellor','SP'=>'School Principal'] as $code=>$name)$add('role',$code,$name,1);
    }
    public function options(string $program)
    {
        return DB::table('student_support_discipline_options')->where('program',$program)->orderBy('sort_order')->orderBy('id')->get();
    }
    public function central(User $user): bool
    {
        return $user->isSuperAdmin()||$user->is_global||$user->roles()->where('is_global',true)->where('status',1)->exists();
    }
    public function saveOption(Request $r,string $program,int $campus): void
    {
        abort_unless($this->central($r->user())&&Access::allows($r->user(),'policy',$campus),403);
        if(in_array($r->input('kind'),['category','issue','level','consequence'],true))$r->merge(['code'=>null]);
        $d=$r->validate(['option_id'=>'nullable|integer','version'=>'nullable|integer','kind'=>['required',Rule::in(array_keys(self::KINDS))],
            'code'=>[in_array($r->input('kind'),['category','issue','level','consequence'],true)?'nullable':'required','string','max:40','regex:/^[A-Z0-9_-]+$/'],'name_en'=>'required|string|max:200','name_kh'=>'nullable|string|max:200','description'=>'nullable|string|max:4000',
            'description_kh'=>'nullable|string|max:4000',
            'parent_id'=>'nullable|integer','sort_order'=>'required|integer|min:0|max:9999','active'=>'required|boolean','requires_approval'=>'nullable|boolean','requires_document'=>'nullable|boolean',
            'level_ids'=>'nullable|array|max:10','level_ids.*'=>'integer|distinct','consequence_ids'=>'nullable|array|max:200','consequence_ids.*'=>'integer|distinct']);
        DB::transaction(function()use($r,$program,$campus,$d){
            $old=isset($d['option_id'])?DB::table('student_support_discipline_options')->where('program',$program)->where('id',$d['option_id'])->lockForUpdate()->first():null;
            abort_if(isset($d['option_id'])&&!$old,404);
            if(in_array($d['kind'],['category','issue','level','consequence'],true))$d['code']=$old?->code??(match($d['kind']){'category'=>'CAT-','issue'=>'ISSUE-','level'=>'LEVEL-',default=>'CON-'}.strtoupper(str_replace('-','',(string)\Illuminate\Support\Str::uuid())));
            if($old){abort_unless((int)$old->version===(int)($d['version']??0),409,'Configuration changed. Reload before editing.');abort_unless($old->kind===$d['kind']&&$old->code===$d['code'],422,'Codes and option types cannot be changed. Retire the old option and create a new one.');}
            abort_if(DB::table('student_support_discipline_options')->where('program',$program)->where('code',$d['code'])->when($old,fn($q)=>$q->where('id','!=',$old->id))->exists(),422,'This code is already in use.');
            if($d['kind']==='issue')$this->option($program,$d['parent_id']??null,'category',false);
            if($d['kind']==='level')foreach($d['consequence_ids']??[] as $id)$this->option($program,$id,'consequence',false);
            $values=collect($d)->except(['option_id','version','level_ids','consequence_ids'])->all();
            $values['parent_id']=$d['kind']==='issue'?$d['parent_id']:null;
            $values['level_ids']=$d['kind']==='consequence'?($old->level_ids??'[]'):'[]';
            $values['requires_approval']=(bool)($d['requires_approval']??false);
            $values['requires_document']=(bool)($d['requires_document']??false);
            if($d['kind']==='level')$values['consequence_ids']=json_encode(array_map('intval',$d['consequence_ids']??[]));
            $values['updated_at']=now();$values['version']=($old->version??0)+1;
            if($old)DB::table('student_support_discipline_options')->where('id',$old->id)->update($values);
            else DB::table('student_support_discipline_options')->insert($values+['program'=>$program,'created_at'=>now()]);
            DB::table('student_support_events')->insert(['program'=>$program,'campus_id'=>$campus,'user_id'=>$r->user()->id,'action'=>'policy.updated','metadata'=>json_encode(['code'=>$d['code'],'before'=>$old,'after'=>$values]),'created_at'=>now(),'updated_at'=>now()]);
        });
    }
    public function setStatus(Request $r,string $program,int $campus): object
    {
        abort_unless($this->central($r->user())&&Access::allows($r->user(),'policy',$campus),403);
        $d=$r->validate(['option_id'=>'required|integer','version'=>'required|integer','active'=>'required|boolean']);
        return DB::transaction(function()use($r,$program,$campus,$d){
            $row=DB::table('student_support_discipline_options')->where('program',$program)->where('id',$d['option_id'])->lockForUpdate()->first();
            abort_unless($row,404);
            abort_unless((int)$row->version===(int)$d['version'],409,'Configuration changed. Reload before changing its status.');
            $values=['active'=>(bool)$d['active'],'version'=>$row->version+1,'updated_at'=>now()];
            DB::table('student_support_discipline_options')->where('id',$row->id)->update($values);
            DB::table('student_support_events')->insert(['program'=>$program,'campus_id'=>$campus,'user_id'=>$r->user()->id,'action'=>'policy.status-changed','metadata'=>json_encode(['code'=>$row->code,'before'=>$row,'after'=>$values]),'created_at'=>now(),'updated_at'=>now()]);
            return (object)['id'=>$row->id,'active'=>$values['active'],'version'=>$values['version']];
        });
    }
    public function deleteRelationship(Request $r,string $program,int $campus): void
    {
        abort_unless($this->central($r->user())&&Access::allows($r->user(),'policy',$campus),403);
        $d=$r->validate(['option_id'=>'required|integer','version'=>'required|integer']);
        DB::transaction(function()use($r,$program,$campus,$d){
            $row=DB::table('student_support_discipline_options')->where('program',$program)->where('kind','relationship')->where('id',$d['option_id'])->lockForUpdate()->first();
            abort_unless($row,404);
            abort_unless((int)$row->version===(int)$d['version'],409,'Relationship changed. Reload before deleting.');
            DB::table('student_support_discipline_options')->where('id',$row->id)->delete();
            DB::table('student_support_events')->insert(['program'=>$program,'campus_id'=>$campus,'user_id'=>$r->user()->id,'action'=>'relationship.deleted','metadata'=>json_encode(['before'=>$row]),'created_at'=>now(),'updated_at'=>now()]);
        });
    }
    public function option(string $program,$id,string $kind,bool $active=true): object
    {
        $row=DB::table('student_support_discipline_options')->where('program',$program)->where('kind',$kind)->where('id',$id)->when($active,fn($q)=>$q->where('active',true))->first();
        abort_unless($row,422,'Select an available '.$kind.'.');return $row;
    }
    public function staff(int $campus)
    {
        return User::where('status',1)->where(function($q)use($campus){$q->where('active_campus_id',$campus)->orWhereHas('campuses',fn($c)=>$c->where('tb_school_info.id',$campus));})->orderBy('name')->get(['id','name']);
    }
    public function record(Request $r,StudentSupportCase $case): StudentSupportEncounter
    {
        $support=app(StudentSupport::class);$support->caseAccess($r,$case,true);
        $d=$r->validate(['version'=>'required|integer','met_on'=>'required|date_format:Y-m-d|before_or_equal:today','incident_on'=>'required|date_format:Y-m-d|before_or_equal:met_on',
            'category_id'=>'required|integer','specific_ids'=>'required|array|min:1|max:30','specific_ids.*'=>'integer|distinct','description'=>'required|string|max:8000',
            'level_id'=>'nullable|integer','consequence_id'=>'nullable|integer','involved_roles'=>'nullable|array|max:10','involved_roles.*'=>'integer|distinct','involved_staff'=>'nullable|array|max:30','involved_staff.*'=>'integer|distinct',
            'parent_required'=>'required|boolean','parent_contacted'=>'required|boolean','contacted_on'=>'nullable|required_if:parent_contacted,1|date_format:Y-m-d|before_or_equal:today','contacted_by'=>'nullable|required_if:parent_contacted,1|integer',
            'contact_method'=>'nullable|required_if:parent_contacted,1|in:phone,meeting,message,other','contact_outcome'=>'nullable|required_if:parent_contacted,1|string|max:2000','parent_meeting'=>'required|boolean',
            'referral_role_id'=>'nullable|integer','referral_user_id'=>'nullable|required_with:referral_role_id|integer','referral_reason'=>'nullable|required_with:referral_role_id|string|max:2000','review_on'=>'nullable|date_format:Y-m-d|after_or_equal:met_on',
            'notes'=>'nullable|string|max:4000','attachment_ids'=>'nullable|array|max:20','attachment_ids.*'=>'integer|distinct']);
        return DB::transaction(function()use($support,$r,$case,$d){
            $case=$support->lockedCase($r,$case->id);$support->version($case,$d['version']);abort_if(in_array($case->status,['closed','referred']),422,'Assign and open the case before recording a meeting.');
            $category=$this->option($case->program,$d['category_id'],'category');$issues=[];
            foreach($d['specific_ids'] as $id){$issue=$this->option($case->program,$id,'issue');abort_unless($issue->parent_id===$category->id,422,'Specific issues must belong to the selected category.');$issues[]=$issue;}
            $level=filled($d['level_id']??null)?$this->option($case->program,$d['level_id'],'level'):null;
            $consequence=filled($d['consequence_id']??null)?$this->option($case->program,$d['consequence_id'],'consequence'):null;
            if($consequence){abort_unless($case->kind==='discipline'&&$level,422,'A disciplinary consequence requires a discipline case and level.');$levels=json_decode($consequence->level_ids??'[]',true);$assigned=isset($level->consequence_ids)?json_decode($level->consequence_ids,true):null;abort_if($assigned!==null?!in_array($consequence->id,$assigned,true):($levels&&!in_array($level->id,$levels,true)),422,'This consequence is not available for the selected level.');}
            $roles=[];foreach($d['involved_roles']??[] as $id)$roles[]=$this->option($case->program,$id,'role');
            $staff=$this->staff((int)$case->campus_id)->keyBy('id');$involved=[];
            foreach($d['involved_staff']??[] as $id){abort_unless($staff->has($id),422,'Select involved staff at this campus.');$involved[]=$staff[$id]->only(['id','name']);}
            $contacted=null;if($d['parent_contacted']){abort_unless($staff->has($d['contacted_by']),422,'Select the staff member who contacted the parent.');$contacted=$staff[$d['contacted_by']]->only(['id','name']);}
            $referral=null;if(filled($d['referral_role_id']??null)){
                $role=$this->option($case->program,$d['referral_role_id'],'role');abort_unless($staff->has($d['referral_user_id']),422,'Select a referral recipient at this campus.');
                $recipient=User::findOrFail($d['referral_user_id']);abort_unless($support->canRead($recipient,$case),422,'The referral recipient must have access to this case. Assign or hand over the case first.');
                $referral=['role'=>$role,'staff'=>$staff[$d['referral_user_id']]->only(['id','name'])];
            }else abort_if(filled($d['referral_user_id']??null)||filled($d['referral_reason']??null),422,'Select a referral role.');
            $attachments=[];foreach($d['attachment_ids']??[] as $id){abort_unless(Access::allows($r->user(),'documents',(int)$case->campus_id),403);$file=$case->documents()->findOrFail($id);$attachments[]=$file->only(['id','name']);}
            $payload=collect($d)->except(['version'])->all()+['category'=>$category,'issues'=>$issues,'level'=>$level,'consequence'=>$consequence,'roles'=>$roles,'staff'=>$involved,'contact_staff'=>$contacted,'referral'=>$referral,'attachments'=>$attachments];
            if(!$d['parent_contacted'])foreach(['contacted_on','contacted_by','contact_method','contact_outcome'] as $field)$payload[$field]=null;
            $row=StudentSupportEncounter::create(['case_id'=>$case->id,'met_on'=>$d['met_on'],'incident_on'=>$d['incident_on'],'category_id'=>$category->id,'consequence_id'=>$consequence?->id,
                'data'=>$payload,'status'=>$consequence?($consequence->requires_approval?'pending':'approved'):'recorded','created_by'=>$r->user()->id]);
            $case->update(['category'=>$category->name_en,'review_on'=>$d['review_on']??$case->review_on,'version'=>$case->version+1]);
            $support->audit($r,'encounter.recorded',$case,metadata:['encounter_id'=>$row->id]);return $row;
        });
    }
    public function decision(Request $r,StudentSupportEncounter $encounter): void
    {
        $support=app(StudentSupport::class);$case=$encounter->supportCase;$support->caseAccess($r,$case);
        $d=$r->validate(['version'=>'required|integer','action'=>'required|in:approve,reject,apply,cancel','reason'=>'required|string|max:2000','applied_on'=>'nullable|required_if:action,apply|date_format:Y-m-d|before_or_equal:today']);
        DB::transaction(function()use($support,$case,$r,$encounter,$d){
            $case=StudentSupportCase::whereKey($case->id)->lockForUpdate()->firstOrFail();$support->caseAccess($r,$case);abort_if($case->status==='closed',422,'Reopen the case before changing a decision.');
            $row=StudentSupportEncounter::whereKey($encounter->id)->lockForUpdate()->firstOrFail();$support->version($row,$d['version']);
            if(in_array($d['action'],['approve','reject'])){abort_unless(Access::allows($r->user(),'approve',(int)$case->campus_id),403);abort_unless($row->status==='pending',422);$status=$d['action']==='approve'?'approved':'rejected';}
            else{abort_unless(Access::allows($r->user(),$case->kind.'-manage',(int)$case->campus_id),403);$status=$d['action']==='apply'?'applied':'cancelled';abort_if(in_array($row->status,['cancelled','rejected']),422);
                if($status==='applied'){
                    abort_unless($row->status==='approved'&&$row->consequence_id,422,'Only an approved consequence can be applied.');abort_if($d['applied_on']<$row->met_on->toDateString(),422,'Application date cannot precede the meeting.');
                    if($row->data['consequence']['requires_document']??false){$ids=collect($row->data['attachments']??[])->pluck('id');abort_unless($ids->isNotEmpty()&&$case->documents()->whereIn('id',$ids)->count()===$ids->count(),422,'Attach the required document before applying the consequence.');}
                }
            }
            $before=$row->status;$row->update(['status'=>$status,'reviewed_by'=>$r->user()->id,'review_reason'=>$d['reason'],'applied_on'=>$status==='applied'?$d['applied_on']:$row->applied_on,'version'=>$row->version+1]);
            $support->audit($r,'encounter.'.$status,$case,metadata:['encounter_id'=>$row->id,'from'=>$before,'reason'=>$d['reason']]);
        });
    }
}
