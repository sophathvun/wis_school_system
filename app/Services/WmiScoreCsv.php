<?php

namespace App\Services;

use App\Models\{WmiAward,WmiRegistration,WmiYear};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WmiScoreCsv
{
    public const HEADERS=['registration_reference','student_name','score_a','score_b','award','top_scorer'];

    public function import(string $path,int $yearId,int $userId,bool $canSelectTopScorers): int
    {
        $handle=fopen($path,'rb');$rows=[];
        try{
            $headers=fgetcsv($handle,0,',','"','');
            if(!$headers)$this->fail('The CSV is empty.');
            $headers=array_map(fn($value)=>trim((string)$value),$headers);$headers[0]=ltrim($headers[0],"\xEF\xBB\xBF");
            if(count(array_unique($headers))!==count($headers)||array_diff(self::HEADERS,$headers)||array_diff($headers,[...self::HEADERS,'attendance']))$this->fail('Use the Scores & Results CSV template with unchanged column headings.');
            $line=1;
            while(($cells=fgetcsv($handle,0,',','"',''))!==false){
                $line++;
                if(!array_filter($cells,fn($v)=>trim((string)$v)!==''))continue;
                if(count($cells)!==count($headers))$this->fail("Row {$line}: incorrect number of cells.");
                $row=array_combine($headers,array_map(fn($v)=>trim((string)$v),$cells));
                if(!mb_check_encoding(implode('',$row),'UTF-8'))$this->fail("Row {$line}: save as CSV UTF-8.");
                $row['attendance']=strtolower($row['attendance']??(strtoupper($row['score_a'])==='A'&&strtoupper($row['score_b'])==='A'?'absent':'present'));
                if(!in_array($row['attendance'],['present','absent'],true))$this->fail("Row {$line}: attendance must be Present or Absent.");
                foreach(['score_a','score_b'] as $field){
                    if($row['attendance']==='absent'){
                        if(!in_array(strtoupper($row[$field]),['','A','0','0.0','0.00'],true))$this->fail("Row {$line}: absent scores must be A, blank, or zero.");
                        $row[$field]=null;
                    }elseif(!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/',$row[$field])||(float)$row[$field]>100)$this->fail("Row {$line}: {$field} must be between 0 and 100, with at most two decimal places.");
                }
                $flag=strtolower($row['top_scorer']);
                if(!in_array($flag,['yes','no','1','0','true','false'],true))$this->fail("Row {$line}: top_scorer must be Yes or No.");
                $row['top_scorer']=in_array($flag,['yes','1','true'],true);
                if($row['attendance']==='absent'&&($row['award']!==''||$row['top_scorer']))$this->fail("Row {$line}: absent students cannot have an award or Top Scorer selection.");
                if(!$canSelectTopScorers&&$row['top_scorer'])$this->fail("Row {$line}: Select Top Scorers permission is required.");
                $rows[]=['line'=>$line,'data'=>$row];
                if(count($rows)>5000)$this->fail('Import at most 5,000 results at once.');
            }
        }finally{fclose($handle);}
        if(!$rows)$this->fail('The CSV contains no results.');
        return DB::transaction(function()use($rows,$yearId,$userId,$canSelectTopScorers){
            WmiYear::whereKey($yearId)->lockForUpdate()->firstOrFail();
            $awards=WmiAward::where('status',true)->sharedLock()->get();
            $seen=[];$updates=[];
            foreach($rows as ['line'=>$line,'data'=>$row]){
                $matches=WmiRegistration::where('wmi_year_id',$yearId)->where('reference',$row['registration_reference'])->lockForUpdate()->get();
                if($matches->count()!==1)$this->fail("Row {$line}: registration reference must match one candidate in the selected WMI Year.");
                $candidate=$matches->first();
                if(mb_strtolower(trim($candidate->student_name))!==mb_strtolower($row['student_name']))$this->fail("Row {$line}: student name does not match the registration reference.");
                if(isset($seen[$candidate->id]))$this->fail("Row {$line}: duplicate candidate.");
                $seen[$candidate->id]=true;
                $award=null;
                if($row['award']!==''){
                    $found=$awards->filter(fn($a)=>mb_strtolower(trim($a->name))===mb_strtolower($row['award']));
                    if($found->count()!==1)$this->fail("Row {$line}: award must match an active Assign Award name, or be blank for no award.");
                    $award=$found->first();
                }
                if($row['top_scorer']&&!$award)$this->fail("Row {$line}: a Top Scorer must have an award.");
                $existing=DB::table('wmi_scores')->where('registration_id',$candidate->id)->first();
                $values=['attendance'=>$row['attendance'],'score_a'=>$row['score_a'],'score_b'=>$row['score_b'],'award_id'=>$award?->id,'award'=>$award?->name,
                    'top_scorer'=>$canSelectTopScorers?$row['top_scorer']:(bool)($existing?->top_scorer??false),
                    'version'=>($existing?->version??0)+1,'updated_by'=>$userId,'updated_at'=>now()];
                if(!$canSelectTopScorers&&($existing?->score_a!=$row['score_a']||$existing?->score_b!=$row['score_b']||!$award))$values['top_scorer']=false;
                $updates[$candidate->id]=$values;
            }
            $final=DB::table('wmi_scores')->whereIn('registration_id',WmiRegistration::where('wmi_year_id',$yearId)->select('id'))->get()->keyBy('registration_id');
            foreach($updates as $id=>$values)$final->put($id,(object)$values);
            $top=$final->filter(fn($score)=>$score->top_scorer);
            if($top->map(fn($s)=>round((float)$s->score_a+(float)$s->score_b,2))->unique()->count()>1)$this->fail('Joint Top Scorers across this WMI Year must have equal total scores. Include existing Top Scorers in the CSV to change their selection.');
            foreach($updates as $id=>$values){
                $exists=DB::table('wmi_scores')->where('registration_id',$id)->exists();
                if($exists)DB::table('wmi_scores')->where('registration_id',$id)->update($values);
                else DB::table('wmi_scores')->insert($values+['registration_id'=>$id,'created_at'=>now()]);
            }
            return count($updates);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file'=>$message]);
    }
}
