<?php
namespace App\Services;

use App\Models\{WmiYear,WmiExamCenter,WmiRegistration,WmiInvigilator,WmiInvigilatorAssignment};
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;

class WmiInvigilators
{
    public const HEADERS=['exam_center','room_no','slot','code','name','gender','phone','position','campus','attendance','substitute_code','substitute_name','substitute_gender','substitute_phone','substitute_position','substitute_campus'];

    private function fail(string $message): never{throw ValidationException::withMessages(['assignment'=>$message]);}

    public function save(WmiYear $year,array $rows,int $version,?int $userId): int
    {
        return DB::transaction(function()use($year,$rows,$version,$userId){
            $locked=WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
            if((int)$locked->invigilator_version!==$version)$this->fail('Assignments changed. Reload this page before saving or importing.');
            $slots=[];$profiles=[];
            foreach($rows as $index=>$input){
                $line=$index+2;
                $row=[];foreach(self::HEADERS as $key){
                    $value=trim((string)($input[$key]??''));
                    $row[$key]=preg_match("/^'[=+@-]/",$value)?substr($value,1):$value;
                }
                $row['attendance']=strtolower($row['attendance']?:'present');
                foreach(['gender','substitute_gender'] as $key)$row[$key]=match(strtolower($row[$key])){'male','m'=>'M','female','f'=>'F',default=>$row[$key]};
                foreach(['code','substitute_code'] as $key)$row[$key]=strtoupper($row[$key]);
                foreach(['phone','substitute_phone'] as $key)if(preg_match("/^'[=+@-]/",$row[$key]))$row[$key]=substr($row[$key],1);
                $rules=['exam_center'=>'required|string|max:255','room_no'=>'required|integer|min:1|max:9999','slot'=>'required|integer|in:1,2','attendance'=>'required|in:present,absent'];
                foreach([''=>'required','substitute_'=>$row['attendance']==='absent'?'required':'nullable'] as $prefix=>$required){
                    $rules[$prefix.'code']=$required.'|regex:/^[A-Z0-9][A-Z0-9_-]{0,59}$/';
                    $rules[$prefix.'name']=$required.'|string|max:255';$rules[$prefix.'gender']=$required.'|in:M,F';
                    $rules[$prefix.'phone']=$required.'|string|max:40|regex:/^[+0-9][0-9 ().-]{4,39}$/';
                    $rules[$prefix.'position']=$required.'|string|max:150';$rules[$prefix.'campus']=$required.'|string|max:150';
                }
                $validator=Validator::make($row,$rules);
                if($validator->fails())$this->fail('Row '.$line.': '.implode(' ',$validator->errors()->all()));
                $centers=WmiExamCenter::where('wmi_year_id',$year->id)->where('name',$row['exam_center'])->lockForUpdate()->get();
                if($centers->count()!==1)$this->fail('Row '.$line.': Choose an exam center belonging to the selected WMI year.');
                $center=$centers->first();
                if(!WmiRegistration::where('wmi_year_id',$year->id)->where('wmi_exam_center_id',$center->id)->where('room_no',$row['room_no'])->exists())$this->fail('Row '.$line.': Room '.$row['room_no'].' has no allocated candidates at this exam center. Assign rooms and seats first.');
                $key=$center->id.':'.$row['room_no'].':'.$row['slot'];
                if(isset($slots[$key]))$this->fail('Row '.$line.': The room and invigilator slot are repeated.');$slots[$key]=true;
                $person=$this->person($year,$row,'',$profiles,$line);
                $substitute=$row['attendance']==='absent'?$this->person($year,$row,'substitute_',$profiles,$line):null;
                if($substitute?->id===$person->id)$this->fail('Row '.$line.': An absent invigilator cannot substitute for themselves.');
                WmiInvigilatorAssignment::updateOrCreate(['wmi_exam_center_id'=>$center->id,'room_no'=>(int)$row['room_no'],'slot'=>(int)$row['slot']],
                    ['wmi_year_id'=>$year->id,'invigilator_id'=>$person->id,'attendance'=>$row['attendance'],'substitute_id'=>$substitute?->id,'updated_by'=>$userId]);
            }
            $all=WmiInvigilatorAssignment::with(['person','substitute'])->where('wmi_year_id',$year->id)->get();
            $original=[];$effective=[];$absent=$all->where('attendance','absent')->pluck('invigilator_id')->all();
            foreach($all as $duty){
                if(isset($original[$duty->invigilator_id]))$this->fail($duty->person->name.' already has another room assignment for this WMI examination.');
                $original[$duty->invigilator_id]=true;
                $person=$duty->effectivePerson();
                if(!$person||in_array($person->id,$absent,true))$this->fail('A substitute must be present and cannot be marked absent in another assignment.');
                if(isset($effective[$person->id]))$this->fail($person->name.' is already assigned to another room or slot for this WMI examination.');
                $effective[$person->id]=true;
            }
            $locked->increment('invigilator_version');
            return count($rows);
        });
    }

    private function person(WmiYear $year,array $row,string $prefix,array &$profiles,int $line): WmiInvigilator
    {
        $code=$row[$prefix.'code'];$values=[];
        foreach(['name','gender','phone','position','campus'] as $field)$values[$field]=$row[$prefix.$field];
        if(isset($profiles[$code])&&$profiles[$code]!==$values)$this->fail('Row '.$line.': Conflicting details for invigilator code '.$code.'.');
        $profiles[$code]=$values;
        // Reuse the same code when editing a person. Avoid accidental duplicate people under different codes.
        if(WmiInvigilator::where('wmi_year_id',$year->id)->where('code','!=',$code)->whereRaw('LOWER(name) = ?',[mb_strtolower($values['name'])])->where('phone',$values['phone'])->exists())$this->fail('Row '.$line.': This person already exists. Use their existing invigilator code.');
        return WmiInvigilator::updateOrCreate(['wmi_year_id'=>$year->id,'code'=>$code],$values);
    }

    public function readCsv(string $path): array
    {
        $handle=fopen($path,'rb');$rows=[];
        try{
            $header=fgetcsv($handle,0,',','"','');
            if($header)$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
            if($header!==self::HEADERS)$this->fail('CSV headers do not match. Download and use the sample CSV template.');
            while(($cells=fgetcsv($handle,0,',','"',''))!==false){
                if(count($cells)===1&&trim((string)$cells[0])==='')continue;
                if(count($cells)!==count($header))$this->fail('Row '.(count($rows)+2).': Incorrect number of CSV columns.');
                foreach($cells as $cell)if(!mb_check_encoding((string)$cell,'UTF-8'))$this->fail('Save the file as CSV UTF-8 before importing.');
                $rows[]=array_combine($header,$cells);if(count($rows)>1000)$this->fail('Import up to 1,000 assignments at a time.');
            }
        }finally{fclose($handle);}
        if(!$rows)$this->fail('The CSV contains no assignments.');return $rows;
    }

    public function remove(WmiYear $year,WmiInvigilatorAssignment $assignment,int $version): void
    {
        DB::transaction(function()use($year,$assignment,$version){
            $locked=WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
            if((int)$locked->invigilator_version!==$version)$this->fail('Assignments changed. Reload before removing.');
            abort_unless((int)$assignment->wmi_year_id===$year->id,404);
            $assignment->delete();$locked->increment('invigilator_version');
        });
    }
}
