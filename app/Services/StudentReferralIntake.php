<?php
namespace App\Services;

use App\Models\{StudentSupportCase,StudentSupportDocument};
use App\Support\StudentSupportPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};

class StudentReferralIntake
{
    public function create(Request $r,string $program,int $campus): StudentSupportCase
    {
        abort_unless(Access::allows($r->user(),'refer',$campus),403);
        $audience=null;$relationship=null;
        if($r->has('meeting_audience')){
            $choice=$r->validate(['meeting_audience'=>'required|in:student,parent,student_parent,guardian,student_guardian','parent_selection'=>'nullable|array|max:2','parent_selection.*'=>'in:mother,father|distinct']);
            $audience=$choice['meeting_audience'];$attendees=[];
            if(in_array($audience,['student','student_parent','student_guardian'],true))$attendees[]='student';
            if(in_array($audience,['parent','student_parent'],true)){
                $r->validate(['parent_selection'=>'required|array|min:1|max:2']);
                $attendees=[...$attendees,...$choice['parent_selection']];
            }
            if(in_array($audience,['guardian','student_guardian'],true)){
                $r->validate(['guardian_relationship_id'=>['required','integer',Rule::exists('student_support_discipline_options','id')->where(fn($q)=>$q->where('program',$program)->where('kind','relationship')->where('active',true))]]);
                $relationship=app(StudentDiscipline::class)->option($program,$r->integer('guardian_relationship_id'),'relationship');
                $r->merge(['guardian_relationship'=>$relationship->name_en]);$attendees[]='guardian';
            }
            $r->merge(['meeting_with'=>$attendees]);
        }
        $d=$r->validate(['enrollment_id'=>'required|integer','academic_year_id'=>'required|integer','kind'=>['required',Rule::in($r->input('referral_context')==='discipline'?['discipline']:['discipline','counselling'])],'title'=>'nullable|string|max:180',
            'occurred_on'=>'required|date_format:Y-m-d|before_or_equal:today','priority'=>'nullable|in:normal,high,urgent','category_id'=>'required|integer','specific_ids'=>'required|array|min:1|max:30','specific_ids.*'=>'integer|distinct',
            'meeting_with'=>'required|array|min:1|max:4','meeting_with.*'=>['required',Rule::in(['student','mother','father','guardian']),'distinct'],
            'guardian_name'=>'nullable|required_if:meeting_with.*,guardian|string|max:150','guardian_relationship'=>'nullable|string|max:100','guardian_phone'=>'nullable|string|max:40',
            'description_html'=>'required|string|max:100000','level_id'=>'nullable|integer','consequence_id'=>'nullable|integer','additional_comment'=>'nullable|string|max:4000','additional_comment_html'=>'nullable|string|max:100000',
            'involved_roles'=>'nullable|array|max:15','involved_roles.*'=>'integer|distinct',
            'involved_people'=>'nullable|array|max:30','involved_people.*'=>['required','string','distinct','regex:/^(?:homeroom|[1-9][0-9]*)$/'],
            'homeroom_name'=>'nullable|string|max:150','homeroom_phone'=>'nullable|string|max:40',
            'intake_status'=>['required',Rule::in($r->has('meeting_audience')?['in_progress','closed']:['referred','open','in_progress','monitoring','closed'])],'closure_summary'=>'nullable|string|max:4000',
            'attachments'=>'nullable|array|max:10','attachments.*'=>'file|mimes:jpg,jpeg,png,webp,pdf|max:10240','editor_images'=>'nullable|array|max:5','editor_images.*'=>'image|mimes:jpg,jpeg,png,webp|max:10240']);
        $d['priority']=$d['priority']??'normal';
        if(in_array('guardian',$d['meeting_with'],true))$r->validate(['guardian_name'=>'required|string|max:150','guardian_relationship'=>'required|string|max:100','guardian_phone'=>'required|string|max:40']);
        $support=app(StudentSupport::class);$student=$support->enrollment($program,$d['enrollment_id'],$campus);
        $placement=$program==='wis'?\App\Models\StudentEnrollment::whereKey($d['enrollment_id'])->where('academic_year_id',$d['academic_year_id']):\App\Models\GepEnrollment::whereKey($d['enrollment_id'])->whereHas('termAssignment',fn($q)=>$q->where('academic_year_id',$d['academic_year_id']));
        $support->require($placement->exists(),'enrollment_id','Select a student in the chosen academic year.');
        $policy=app(StudentDiscipline::class);$category=$policy->option($program,$d['category_id'],'category');$issues=[];
        foreach($d['specific_ids'] as $id){$issue=$policy->option($program,$id,'issue');$support->require($issue->parent_id===$category->id,'specific_ids','Specific issues must belong to the selected category.');$issues[]=$issue;}
        $d['title']=filled($d['title']??null)?$d['title']:mb_substr(implode(' / ',array_map(fn($issue)=>$issue->name_en,$issues))?:$category->name_en,0,180);
        $parents=[];
        if($audience&&in_array($audience,['parent','student_parent'],true)){
            $details=app(StudentReferralLookup::class)->detail($r);
            foreach(array_intersect($d['meeting_with'],['mother','father']) as $role){
                $contact=$details['parents'][$role];
                $support->require(filled($contact['name_en'])||filled($contact['name_kh'])||filled($contact['phone']),'parent_selection','Select a parent with recorded contact information.');
                $parents[$role]=$contact;
            }
        }
        $level=filled($d['level_id']??null)?$policy->option($program,$d['level_id'],'level'):null;
        $consequence=filled($d['consequence_id']??null)?$policy->option($program,$d['consequence_id'],'consequence'):null;
        if($consequence){$levels=json_decode($consequence->level_ids??'[]',true);$support->require($d['kind']==='discipline'&&$level&&(!$levels||in_array($level->id,$levels,true)),'consequence_id','Select a compatible discipline level and consequence.');}
        $roles=[];foreach($d['involved_roles']??[] as $id)$roles[]=$policy->option($program,$id,'role');
        $people=collect($d['involved_people']??[]);
        $staffIds=$people->reject(fn($id)=>$id==='homeroom')->map(fn($id)=>(int)$id)->values();
        $involvedStaff=app(StudentReferralStaff::class)->query($campus)->whereIn('id',$staffIds)->get();
        $support->require($involvedStaff->count()===$staffIds->count(),'involved_people','Select active staff from the selected campus or Central.');
        $staffSnapshot=$involvedStaff->map(fn($person)=>['id'=>$person->id,'name_en'=>$person->name_en,'name_kh'=>$person->name_kh,'position'=>$person->position?->name,'photo_path'=>$person->photo_path])->all();
        $homeroom=null;
        if($people->contains('homeroom')){
            $contact=$r->validate(['homeroom_name'=>'required|string|max:150','homeroom_phone'=>'required|string|max:40']);
            $homeroom=['name'=>$contact['homeroom_name'],'phone'=>$contact['homeroom_phone']];
        }
        if($d['intake_status']!=='referred')abort_unless(Access::allows($r->user(),$d['kind'].'-manage',$campus),403);
        if($d['intake_status']==='closed'){
            $r->validate(['closure_summary'=>'required|string|max:4000']);
            // Resolving the concern does not approve or apply the saved proposal.
        }
        if($consequence?->requires_document)$support->require(count($r->file('attachments',[]))+count($r->file('editor_images',[]))>0,'attachments','Attach a supporting image or PDF for this consequence.');
        $clean=app(StudentReferralRichText::class)->clean($d['description_html']);
        $plain=app(StudentReferralRichText::class)->text($clean);
        $support->require($plain!==''&&mb_strlen($plain)<=8000,'description_html','Enter the purpose of the meeting, up to 8,000 characters.');
        $commentHtml=app(StudentReferralRichText::class)->clean($d['additional_comment_html']??'');
        if($r->has('additional_comment_html'))$d['additional_comment']=app(StudentReferralRichText::class)->text($commentHtml);
        $support->require(mb_strlen($d['additional_comment']??'')<=4000,'additional_comment_html','Enter an additional comment of up to 4,000 characters.');
        $paths=[];$notice=[];
        try{return DB::transaction(function()use($r,$program,$campus,$d,$student,$category,$issues,$level,$consequence,$roles,$staffSnapshot,$homeroom,$plain,$support,$audience,$relationship,$parents,&$paths,&$notice){
            $case=StudentSupportCase::create([...$student,'program'=>$program,'campus_id'=>$campus,'created_by'=>$r->user()->id,'kind'=>$d['kind'],'category'=>$category->name_en,'title'=>$d['title'],'description'=>$plain,'priority'=>$d['priority'],'occurred_on'=>$d['occurred_on'],'status'=>$d['intake_status'],
                'assigned_to'=>$d['intake_status']==='referred'?null:$r->user()->id,'closure_summary'=>$d['intake_status']==='closed'?$d['closure_summary']:null,'closed_at'=>$d['intake_status']==='closed'?now():null]);
            $imageUrls=[];$files=[];
            foreach(['attachments','editor_images'] as $field)foreach($r->file($field,[]) as $index=>$file){
                $pdf=$file->getMimeType()==='application/pdf';$optimizer=$pdf?app(GradeSkippingPdfCompressor::class):app(GradeSkippingImageOptimizer::class);
                $prepared=$pdf?$optimizer->prepare($file,true):$optimizer->prepare($file,39999);
                try{
                    $ext=$pdf?'pdf':'webp';$path='student-support/'.$case->id.'/'.Str::uuid().'.'.$ext;
                    $bytes=file_get_contents($prepared['path']);
                    if(!Storage::disk('local')->put($path,$bytes))throw new \RuntimeException('Unable to save referral attachment.');
                    $paths[]=$path;$name=mb_substr(pathinfo(basename($file->getClientOriginalName()),PATHINFO_FILENAME),0,150).'.'.$ext;
                    $doc=StudentSupportDocument::create(['case_id'=>$case->id,'created_by'=>$r->user()->id,'path'=>$path,'name'=>$name,'mime'=>$pdf?'application/pdf':'image/webp','size'=>strlen($bytes)]);
                    $files[]=['id'=>$doc->id,'name'=>$name,'original_size'=>$prepared['original_size'],'size'=>strlen($bytes),'compressed'=>$prepared['compressed']];
                    if($field==='editor_images')$imageUrls[(string)$index]=route('student-discipline.referral-image',$doc);
                    if($pdf&&!$prepared['compressed'])$notice[]=$name;
                }finally{if(!empty($prepared['temporary_path']))Storage::disk('local')->delete($prepared['temporary_path']);}
            }
            $guardian=in_array('guardian',$d['meeting_with'],true)?['name'=>$d['guardian_name'],'relationship'=>$d['guardian_relationship'],'phone'=>$d['guardian_phone'],'relationship_id'=>$relationship?->id,'relationship_kh'=>$relationship?->name_kh]:null;
            $case->update(['referral_data'=>['category'=>$category,'issues'=>$issues,'level'=>$level,'consequence'=>$consequence,'consequence_status'=>$consequence?'proposed':null,'meeting_with'=>$d['meeting_with'],'guardian'=>$guardian,'roles'=>$roles,'additional_comment'=>$d['additional_comment']??null,
                'involved_staff'=>$staffSnapshot,'homeroom_teacher'=>$homeroom,
                'description_html'=>app(StudentReferralRichText::class)->clean($d['description_html'],$imageUrls),'additional_comment_html'=>app(StudentReferralRichText::class)->clean($d['additional_comment_html']??'',$imageUrls),'meeting_audience'=>$audience,'parents'=>$parents,'files'=>$files,'pdf_unchanged'=>$notice]]);
            $support->audit($r,'referral.created',$case,metadata:['structured'=>true,'proposed_consequence'=>$consequence?->code,'status'=>$case->status]);return $case;
        });}catch(\Throwable $error){foreach($paths as $path)Storage::disk('local')->delete($path);throw $error;}
    }
}
