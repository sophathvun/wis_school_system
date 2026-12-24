<?php
namespace App\Services;

use App\Models\{WmiYear,WmiRegistration,WmiAnswerPaper,WmiAnswerKey,WmiAnswerSheet,WmiAnswerScan,ScholarshipAnswerSheet};
use App\Support\WmiAnswerSheetLayout;
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Validation\ValidationException;

class WmiAnswerSheets
{
    public function __construct(private WmiAnswerSheetLayout $layout){}
    private function fail(string $message): never{throw ValidationException::withMessages(['answer_sheet'=>$message]);}
    private function event(WmiAnswerPaper $paper,string $action,int $user,array $details=[]): void
    {DB::table('wmi_answer_events')->insert(['paper_id'=>$paper->id,'action'=>$action,'user_id'=>$user,'details'=>json_encode($details),'created_at'=>now(),'updated_at'=>now()]);}
    private function lock(WmiAnswerPaper $paper): WmiAnswerPaper
    {WmiYear::whereKey($paper->wmi_year_id)->lockForUpdate()->firstOrFail();return WmiAnswerPaper::whereKey($paper->id)->lockForUpdate()->firstOrFail();}

    public function paper(array $input,int $user): WmiAnswerPaper
    {
        $data=Validator::make($input,['wmi_year_id'=>'required|integer|exists:wmi_years,id','grade'=>'required|in:K,1,2,3,4,5,6,7,8,9,10,11,12','set'=>'required|in:A,B','question_count'=>'required|integer|min:1|max:100','choice_count'=>'required|integer|min:2|max:6','choice_style'=>'required|in:letters,numbers','points'=>'required|numeric|min:0.01|max:100','version'=>'required|integer|min:0'])->validate();
        if(round($data['question_count']*$data['points'],2)>100)$this->fail('Each set must have a maximum score of 100 or less.');
        return DB::transaction(function()use($data,$user){
            WmiYear::whereKey($data['wmi_year_id'])->lockForUpdate()->firstOrFail();
            $paper=WmiAnswerPaper::where('wmi_year_id',$data['wmi_year_id'])->where('grade',$data['grade'])->where('set',$data['set'])->first();
            if(($paper?->version??0)!==(int)$data['version'])$this->fail('This grade/set already exists or changed. Select its paper and reload before editing.');
            if($paper&&($paper->sheets()->exists()||$this->recorded($paper)))$this->fail('This setup is linked to students or recorded scores. It is protected; answer-key revisions remain available.');
            $paper??=new WmiAnswerPaper(collect($data)->only(['wmi_year_id','grade','set'])->all());
            $paper->fill(['question_count'=>$data['question_count'],'choices'=>array_map('strval',array_slice($data['choice_style']==='letters'?range('A','Z'):range(1,6),0,$data['choice_count'])),'draft_answers'=>null,'draft_points'=>array_fill(0,$data['question_count'],(float)$data['points']),'version'=>($paper->version??0)+1])->save();
            $this->event($paper,'paper-saved',$user,$data);return $paper;
        });
    }

    private function keyValues(WmiAnswerPaper $paper,array $answers,array $points): array
    {
        if(count($answers)!==$paper->question_count||count($points)!==$paper->question_count)$this->fail('Provide an answer and score for every question.');
        $answers=array_values($answers);$points=array_values($points);
        foreach($answers as $answer)if(!is_scalar($answer)||!in_array((string)$answer,$paper->choices,true))$this->fail('Choose one valid answer for every question.');
        foreach($points as $point)if(!is_numeric($point)||(float)$point<=0||(float)$point>100||round((float)$point,2)!=(float)$point)$this->fail('Question points must be positive numbers with up to two decimals.');
        if(round(array_sum($points),2)>100)$this->fail('The points for each set must total 100 or less.');
        return [array_map('strval',$answers),array_map('floatval',$points)];
    }

    public function key(WmiAnswerPaper $paper,array $answers,array $points,int $version,int $user): void
    {
        DB::transaction(function()use($paper,$answers,$points,$version,$user){
            $paper=$this->lock($paper);if($paper->version!==$version)$this->fail('The paper changed. Reload before saving its key.');
            [$answers,$points]=$this->keyValues($paper,$answers,$points);
            $paper->update(['draft_answers'=>$answers,'draft_points'=>$points,'version'=>$paper->version+1]);$this->event($paper,'key-draft-saved',$user,['answers'=>$answers,'points'=>$points]);
        });
    }
    public function approve(WmiAnswerPaper $paper,int $version,int $user): void
    {
        DB::transaction(function()use($paper,$version,$user){
            $paper=$this->lock($paper);if($paper->version!==$version)$this->fail('The paper changed. Reload before approving.');
            if(count($paper->draft_answers??[])!==$paper->question_count||count($paper->draft_points??[])!==$paper->question_count)$this->fail('Save Draft Key before approving. The answers and scores entered in the popup must be saved first.');
            [$answers,$points]=$this->keyValues($paper,$paper->draft_answers??[],$paper->draft_points??[]);
            $latest=$paper->latestKey;
            if($latest&&$latest->answers===$answers&&$latest->points==$points)$this->fail('This answer key is already approved.');
            $key=WmiAnswerKey::create(['paper_id'=>$paper->id,'revision'=>($latest?->revision??0)+1,'answers'=>$answers,'points'=>$points,'approved_by'=>$user]);
            $paper->increment('version');$this->event($paper,'key-approved',$user,['key_id'=>$key->id,'revision'=>$key->revision]);
        });
    }

    public function snapshot(WmiAnswerPaper $paper,WmiRegistration $candidate,int $layoutVersion=WmiAnswerSheetLayout::VERSION): array
    {
        $candidate->loadMissing(['year','center']);
        $class=trim(preg_replace('/^grade\s*/i','',(string)$candidate->current_grade))?:$candidate->grade_contest;
        $studentDetails=($candidate->student_source==='western'&&$candidate->student_code?'ID: '.$candidate->student_code.' | ':'').'Grade '.$class;
        $snapshot=['layout_version'=>$layoutVersion,'exam_title'=>'WMI PRELIMINARY ROUND','qr_prefix'=>'WMI-AS:','year'=>(string)$candidate->year->year,'date'=>$candidate->year->contest_date?->format('F j, Y')??'',
            'name'=>$candidate->student_name,'student_code'=>$candidate->student_source==='western'?$candidate->student_code:'','code'=>(string)$candidate->id,
            'grade'=>$candidate->grade_contest,'class_label'=>$class,'student_details'=>$studentDetails,'campus'=>$candidate->campus_study,'center'=>$candidate->center->name,'center_id'=>$candidate->wmi_exam_center_id,
            'room'=>$candidate->room_no,'seat'=>$candidate->seat_no,'subject'=>'Set '.$paper->set,'paper_version'=>$paper->set,'question_count'=>$paper->question_count,'choices'=>$paper->choices,'points'=>0,'max_score'=>100];
        if($layoutVersion===WmiAnswerSheetLayout::VERSION){$candidate->loadMissing('school');$snapshot['school']=$candidate->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':($candidate->school?->name_en??'');}
        return $snapshot;
    }
    public function current(WmiAnswerSheet $sheet): bool
    {return hash_equals($sheet->fingerprint,hash('sha256',json_encode($this->snapshot($sheet->paper,$sheet->registration,$sheet->snapshot['layout_version']??8))));}

    public function issue(WmiAnswerPaper $paper,array $ids,int $version,int $user): array
    {
        return DB::transaction(function()use($paper,$ids,$version,$user){
            $paper=$this->lock($paper);if($paper->version!==$version)$this->fail('The paper changed. Reload before printing.');
            if(!$paper->latestKey||$paper->latestKey->answers!=$paper->draft_answers||$paper->latestKey->points!=$paper->draft_points)$this->fail('Approve the current answer key before issuing sheets.');
            if(!$ids||count($ids)>500||count(array_unique($ids))!==count($ids))$this->fail('Select 1 to 500 distinct candidates.');
            $candidates=WmiRegistration::with(['year','center'])->whereIn('id',$ids)->where('wmi_year_id',$paper->wmi_year_id)->where('grade_contest',$paper->grade)->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderBy('seat_no')->orderBy('id')->lockForUpdate()->get();
            if($candidates->count()!==count($ids))$this->fail('Select candidates from this paper’s WMI year and contest grade.');
            $sheets=[];
            foreach($candidates as $candidate){
                if(!$candidate->room_no||!$candidate->seat_no)$this->fail('Assign a room and seat to every selected candidate first.');
                $snapshot=$this->snapshot($paper,$candidate);$fingerprint=hash('sha256',json_encode($snapshot));
                $sheets[]=WmiAnswerSheet::firstOrCreate(['paper_id'=>$paper->id,'registration_id'=>$candidate->id,'fingerprint'=>$fingerprint],['snapshot'=>$snapshot,'token'=>bin2hex(random_bytes(12))]);
            }
            $this->event($paper,'sheets-issued',$user,['sheet_ids'=>collect($sheets)->pluck('id')->all()]);return $sheets;
        });
    }
    public function svg(WmiAnswerSheet $sheet): string
    {
        $proxy=new ScholarshipAnswerSheet(['snapshot'=>$sheet->snapshot,'token'=>$sheet->token]);
        $logo='data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')));
        $svg=$this->layout->svg($proxy,$logo);
        return str_replace(['SCHOLARSHIP EXAMINATION','Academic Year:','Student scholarship answer sheet'],['WMI PRELIMINARY ROUND','WMI Year:','WMI answer sheet'],$svg);
    }

    public function printBatch(WmiAnswerPaper $paper,array $ids,int $version,bool $both,int $user): array
    {
        return DB::transaction(function()use($paper,$ids,$version,$both,$user){
            $paper=$this->lock($paper);if($paper->version!==$version)$this->fail('The paper changed. Reload before printing.');
            if(!$ids||count($ids)>2000||count(array_unique($ids))!==count($ids))$this->fail('Choose 1 to 2,000 students. For larger groups, filter by exam center or room.');
            $papers=collect([$paper]);
            if($both){
                $papers=WmiAnswerPaper::where('wmi_year_id',$paper->wmi_year_id)->where('grade',$paper->grade)->whereIn('set',['A','B'])->orderBy('set')->lockForUpdate()->get();
                if($papers->count()!==2)$this->fail('Create and approve both Set A and Set B for this WMI year and grade before double-sided printing.');
            }
            $orderedIds=WmiRegistration::whereIn('id',$ids)->where('wmi_year_id',$paper->wmi_year_id)->where('grade_contest',$paper->grade)->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderBy('seat_no')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if(count($orderedIds)!==count($ids))$this->fail('Select students from this paper\'s WMI year and contest grade.');
            $sets=[];
            foreach($papers as $set){
                if(!$set->latestKey||$set->latestKey->answers!=$set->draft_answers||$set->latestKey->points!=$set->draft_points)$this->fail('Approve the current answer key for Set '.$set->set.' before printing.');
                $sheets=[];foreach(array_chunk($orderedIds,500) as $chunk)$sheets=array_merge($sheets,$this->issue($set,$chunk,$set->version,$user));
                $sets[]=collect($sheets)->keyBy('registration_id');
            }
            $pages=[];foreach($orderedIds as $id)foreach($sets as $set)$pages[]=$set->get($id);
            return $pages;
        });
    }

    public function multiplePrintBatch($papers,array $ids,array $versions,int $user): array
    {
        return DB::transaction(function()use($papers,$ids,$versions,$user){
            if($papers->isEmpty())$this->fail('Select at least one paper.');
            $yearId=$papers->first()->wmi_year_id;WmiYear::whereKey($yearId)->lockForUpdate()->firstOrFail();
            $papers=WmiAnswerPaper::with('latestKey')->whereIn('id',$papers->modelKeys())->orderBy('id')->lockForUpdate()->get();
            if($papers->contains(fn($p)=>$p->wmi_year_id!==$yearId))$this->fail('Select papers from one WMI year.');
            $groups=$papers->groupBy('grade');$layouts=[];
            foreach($groups as $group)$layouts[]=implode('', $group->pluck('set')->sort()->all());
            if(count(array_unique($layouts))!==1)$this->fail('For double-sided printing, select Set A and Set B for every chosen grade. For one-sided printing, select the same single set for every grade.');
            $duplex=$layouts[0]==='AB';
            foreach($papers as $paper){
                if((int)($versions[$paper->id]??0)!==$paper->version)$this->fail('A selected paper changed. Reload before printing.');
                if(!$paper->latestKey||$paper->latestKey->answers!=$paper->draft_answers||$paper->latestKey->points!=$paper->draft_points)$this->fail('Approve Grade '.$paper->grade.' Set '.$paper->set.' before printing.');
            }
            if(!$ids||count($ids)>2000||count(array_unique($ids))!==count($ids))$this->fail('Choose 1 to 2,000 matching students. Filter by exam center or room for larger groups.');
            $candidates=WmiRegistration::whereIn('id',$ids)->where('wmi_year_id',$yearId)->whereIn('grade_contest',$groups->keys())->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderBy('seat_no')->orderBy('id')->lockForUpdate()->get();
            if($candidates->count()!==count($ids))$this->fail('Some candidates do not match the selected papers.');
            $sheets=[];
            foreach($papers as $paper){
                $gradeIds=$candidates->where('grade_contest',$paper->grade)->pluck('id')->all();
                foreach(array_chunk($gradeIds,500) as $chunk)foreach($this->issue($paper,$chunk,$paper->version,$user) as $sheet)$sheets[$sheet->registration_id][$paper->set]=$sheet;
            }
            $pages=[];foreach($candidates as $candidate)foreach(['A','B'] as $set)if(isset($sheets[$candidate->id][$set]))$pages[]=$sheets[$candidate->id][$set];
            return ['duplex'=>$duplex,'sheets'=>$pages];
        });
    }

    public function link(WmiAnswerPaper $paper,int $version,int $user): int
    {
        return DB::transaction(function()use($paper,$version,$user){
            $paper=$this->lock($paper);if($paper->version!==$version)$this->fail('This paper changed. Reload before linking students.');
            $ids=WmiRegistration::where('wmi_year_id',$paper->wmi_year_id)->where('grade_contest',$paper->grade)->orderBy('id')->pluck('id')->all();
            if(!$ids)$this->fail('No candidates are registered for this grade.');
            foreach(array_chunk($ids,500) as $chunk)$this->issue($paper,$chunk,$version,$user);
            return count($ids);
        });
    }
    private function recorded(WmiAnswerPaper $paper): bool
    {
        $field=$paper->set==='A'?'score_a':'score_b';
        return $paper->scans()->exists()||DB::table('wmi_scores')->whereIn('registration_id',WmiRegistration::select('id')->where('wmi_year_id',$paper->wmi_year_id)->where('grade_contest',$paper->grade))
            ->where(fn($q)=>$q->whereNotNull($field)->orWhere('attendance','absent'))->exists();
    }
    public function unlink(WmiAnswerPaper $paper,int $version,int $user): int
    {
        return DB::transaction(function()use($paper,$version,$user){
            $paper=$this->lock($paper);if($paper->version!==$version)$this->fail('This paper changed. Reload before unlinking.');
            if($this->recorded($paper))$this->fail('A scan or recorded score prevents unlinking. Use an answer-key revision instead.');
            $sheets=$paper->sheets()->get();if($sheets->isEmpty())$this->fail('No students are linked to this paper.');
            $this->event($paper,'students-unlinked',$user,['sheet_ids'=>$sheets->modelKeys()]);
            $paper->sheets()->delete();$paper->increment('version');return $sheets->count();
        });
    }
    public function remove(WmiAnswerPaper $paper,int $version,int $user): void
    {
        DB::transaction(function()use($paper,$version,$user){
            $paper=$this->lock($paper);if($paper->version!==$version)$this->fail('This paper changed. Reload before deleting.');
            if($paper->sheets()->exists()||$this->recorded($paper))$this->fail('Linked papers, scans and recorded scores are protected.');
            $details=['paper_id'=>$paper->id,'year'=>$paper->wmi_year_id,'grade'=>$paper->grade,'set'=>$paper->set,'user_id'=>$user];
            DB::table('wmi_answer_events')->where('paper_id',$paper->id)->delete();WmiAnswerKey::where('paper_id',$paper->id)->delete();$paper->delete();
            DB::afterCommit(fn()=>\Illuminate\Support\Facades\Log::notice('Unused WMI answer paper deleted',$details));
        });
    }

    public function upload(WmiAnswerPaper $paper,string $bytes,int $user): WmiAnswerScan
    {
        $sheet=null;$readError=null;$decoded=false;
        foreach([WmiAnswerSheetLayout::VERSION,8] as $layoutVersion){
            try{$identity=$this->layout->read($bytes,['layout_version'=>$layoutVersion,'question_count'=>0,'choices'=>[]]);
                $decoded=true;$sheet=WmiAnswerSheet::where('token',$identity['token'])->where('paper_id',$paper->id)->first();
                if($sheet)break;
            }catch(ValidationException $e){$readError=$e;}
        }
        if(!$sheet&&!$decoded&&$readError)throw $readError;
        if(!$sheet)$this->fail('This sheet does not belong to the selected WMI grade and set.');
        $path=null;
        try{return DB::transaction(function()use($paper,$sheet,$bytes,$user,&$path){
            $paper=$this->lock($paper);$sheet->load(['paper','registration']);if(!$this->current($sheet))$this->fail('Room, seat or candidate details changed. Reprint a current sheet.');
            $key=$paper->latestKey;if(!$key)$this->fail('Approve the answer key first.');
            $hash=hash('sha256',$bytes);
            if(WmiAnswerScan::where('sheet_id',$sheet->id)->where('key_id',$key->id)->where('image_hash',$hash)->exists())$this->fail('This image was already uploaded. Open its existing scan.');
            $detected=$this->layout->read($bytes,['question_count'=>$paper->question_count,'choices'=>$paper->choices,'layout_version'=>$sheet->snapshot['layout_version'],'student_sheet'=>true]);
            $path='wmi-answer-scans/'.\Illuminate\Support\Str::uuid().'.png';
            if(!Storage::disk('local')->put($path,$bytes))$this->fail('Unable to store the scan.');
            $scan=WmiAnswerScan::create(['sheet_id'=>$sheet->id,'key_id'=>$key->id,'image_path'=>$path,'image_hash'=>$hash,'detected'=>$detected['responses'],'flags'=>$detected['flags'],'absence'=>$detected['absence'],
                'score_version'=>(int)(DB::table('wmi_scores')->where('registration_id',$sheet->registration_id)->value('version')??0),'uploaded_by'=>$user]);
            $this->event($paper,'scan-uploaded',$user,['scan_id'=>$scan->id]);return $scan;
        });}catch(\Throwable $e){if($path)Storage::disk('local')->delete($path);throw $e;}
    }

    public function recheck(WmiAnswerScan $scan,int $user): void
    {
        DB::transaction(function()use($scan,$user){
            $paper=$this->lock($scan->sheet->paper);$scan=WmiAnswerScan::whereKey($scan->id)->lockForUpdate()->firstOrFail();
            if($scan->status!=='pending')$this->fail('Accepted scans cannot be rechecked. Upload a new image for a correction.');
            if(!$this->current($scan->sheet))$this->fail('This sheet is outdated. Reprint it.');
            $detected=$this->layout->read(Storage::disk('local')->get($scan->image_path),['question_count'=>$paper->question_count,'choices'=>$paper->choices,'layout_version'=>$scan->sheet->snapshot['layout_version'],'student_sheet'=>true]);
            $scan->update(['key_id'=>$paper->latestKey->id,'detected'=>$detected['responses'],'flags'=>$detected['flags'],'absence'=>$detected['absence'],'score_version'=>(int)(DB::table('wmi_scores')->where('registration_id',$scan->sheet->registration_id)->value('version')??0)]);
            $this->event($paper,'scan-rechecked',$user,['scan_id'=>$scan->id]);
        });
    }

    public function accept(WmiAnswerScan $scan,array $responses,int $version,bool $replace,string $reason,string $attendance,int $user): void
    {
        DB::transaction(function()use($scan,$responses,$version,$replace,$reason,$attendance,$user){
            $paper=$this->lock($scan->sheet->paper);$scan=WmiAnswerScan::whereKey($scan->id)->lockForUpdate()->firstOrFail();
            $candidate=WmiRegistration::whereKey($scan->sheet->registration_id)->lockForUpdate()->firstOrFail();
            if($scan->status!=='pending')$this->fail('This scan has already been accepted.');
            if(!$this->current($scan->sheet))$this->fail('This sheet is outdated. Reprint it.');
            if($paper->latestKey->id!==$scan->key_id)$this->fail('A newer answer key is available. Recheck this scan.');
            $existing=DB::table('wmi_scores')->where('registration_id',$candidate->id)->lockForUpdate()->first();
            if(($existing?->version??0)!==$version||$scan->score_version!==$version)$this->fail('Scores changed after upload. Recheck this scan before accepting it.');
            $field=$paper->set==='A'?'score_a':'score_b';
            if($existing&&($existing->$field!==null||$existing->attendance!==$attendance)&&(!$replace||mb_strlen(trim($reason))<5))$this->fail('Confirm replacement and enter a reason to replace a score or change attendance.');
            if(count($responses)!==$paper->question_count)$this->fail('Review every question.');
            $responses=array_map(fn($a)=>$a===''?null:$a,array_values($responses));
            foreach($responses as $answer)if($answer!==null&&(!is_scalar($answer)||!in_array((string)$answer,$paper->choices,true)))$this->fail('One or more responses are invalid.');
            $detectedAbsent=($scan->absence['state']??'present')==='absent';
            if(($responses!==$scan->detected||$detectedAbsent!==($attendance==='absent')||in_array($scan->absence['state']??'',['conflict','unclear']))&&mb_strlen(trim($reason))<5)$this->fail('Enter a reason for corrected responses or attendance.');
            $score=0;
            if($attendance!=='absent')foreach($responses as $i=>$answer)if($answer!==null&&(string)$answer===$scan->key->answers[$i])$score+=$scan->key->points[$i];
            $values=[$field=>round($score,2),'attendance'=>$attendance,'version'=>$version+1,'updated_by'=>$user,'updated_at'=>now(),'top_scorer'=>false];
            if($attendance==='absent')$values=array_replace($values,['score_a'=>null,'score_b'=>null,'award'=>null,'award_id'=>null]);
            if($existing)DB::table('wmi_scores')->where('id',$existing->id)->update($values);
            else DB::table('wmi_scores')->insert($values+['registration_id'=>$candidate->id,'created_at'=>now()]);
            $scan->update(['responses'=>$responses,'score'=>round($score,2),'attendance'=>$attendance,'status'=>'accepted','verified_by'=>$user,'reason'=>$reason?:null]);
            $this->event($paper,'scan-accepted',$user,['scan_id'=>$scan->id,'registration_id'=>$candidate->id,'field'=>$field,'score'=>$score,'attendance'=>$attendance,'previous'=>$existing?(array)$existing:null,'reason'=>$reason]);
        });
    }
}
