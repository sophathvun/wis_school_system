<?php

namespace App\Support;

use App\Models\{WmiYear,WmiExamCenter,WmiSchool,SchoolInfo,WmiRegistration};
use App\Http\Controllers\WmiRegistrationController;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};

class WmiStudentCsv
{
    public const HEADERS=['registration_reference','wmi_year','student_source','student_id','student_name','student_name_kh','date_of_birth','gender','current_grade','grade_contest','campus_study','campus_registered','school_name','exam_center','phone_number','telegram_number','email_address','wmi_id_number','room_no','seat_no','remark','registered_at'];

    public function read(string $path): array
    {
        $handle=fopen($path,'rb');$rows=[];
        try {
            $headers=fgetcsv($handle,0,',','"','');
            if(!$headers)throw ValidationException::withMessages(['file'=>'The CSV is empty.']);
            $headers=array_map(fn($v)=>trim((string)$v),$headers);$headers[0]=ltrim($headers[0],"\xEF\xBB\xBF");
            if(count(array_unique($headers))!==count($headers)||array_diff(self::HEADERS,$headers)||array_diff($headers,[...self::HEADERS,'registered_by']))
                throw ValidationException::withMessages(['file'=>'Use the Student History CSV template and keep all column headings unchanged.']);
            $line=1;
            while(($values=fgetcsv($handle,0,',','"',''))!==false){
                $line++;
                if(!array_filter($values,fn($v)=>trim((string)$v)!==''))continue;
                if(count($values)!==count($headers))throw ValidationException::withMessages(['file'=>"Row $line: the number of cells does not match the headings."]);
                $row=[];
                foreach(array_combine($headers,$values) as $key=>$value){
                    if(!mb_check_encoding((string)$value,'UTF-8'))throw ValidationException::withMessages(['file'=>"Row $line: save the file as CSV UTF-8."]);
                    $value=trim((string)$value);
                    // Reverse the formula protection applied by our own CSV export.
                    if(preg_match("/^'[=+@-]/",$value))$value=substr($value,1);
                    $row[$key]=$value===''?null:$value;
                }
                // Exported registrar names are informational. Import attribution
                // always remains the authenticated importing user.
                unset($row['registered_by']);
                $rows[]=['line'=>$line,'data'=>$row];
                if(count($rows)>5000)throw ValidationException::withMessages(['file'=>'Import at most 5,000 students at once.']);
            }
        }finally{fclose($handle);}
        if(!$rows)throw ValidationException::withMessages(['file'=>'The CSV contains no students.']);
        return $rows;
    }

    public function import(array $rows,int $yearId,int $userId): array
    {
        return DB::transaction(function()use($rows,$yearId,$userId){
            $year=WmiYear::whereKey($yearId)->lockForUpdate()->firstOrFail();
            $centers=WmiExamCenter::where('wmi_year_id',$yearId)->orderBy('id')->lockForUpdate()->get();
            $schools=WmiSchool::all();$campuses=SchoolInfo::all();
            $existing=WmiRegistration::where('wmi_year_id',$yearId)->get();
            $references=WmiRegistration::whereIn('reference',array_column(array_column($rows,'data'),'registration_reference'))->get()->keyBy(fn($r)=>mb_strtolower($r->reference));
            $pending=[];$errors=[];$seen=[];$skipped=0;
            $students=[];$ids=[];$seats=[];
            $identity=fn($r)=>$r->student_code!==null?'code:'.mb_strtolower($r->student_code):'person:'.json_encode([mb_strtolower($r->student_name),(string)$r->wmi_school_id,$r->date_of_birth?->format('Y-m-d'),$r->gender]);
            $remember=function($r)use(&$students,&$ids,&$seats,$identity){
                $students[$identity($r)]=true;
                if($r->wmi_id_number)$ids[mb_strtolower($r->wmi_id_number)]=true;
                if($r->room_no)$seats[implode(':',[$r->wmi_exam_center_id,$r->room_no,$r->seat_no])]=true;
            };
            foreach($existing as $record)$remember($record);
            $find=function($records,$field,$value,$label){
                $matches=$records->filter(fn($r)=>mb_strtolower(trim((string)$r->$field))===mb_strtolower(trim((string)$value)));
                if($matches->count()!==1)throw ValidationException::withMessages([$field=>"$label must match exactly one configured record."]);
                return $matches->first();
            };
            foreach($rows as ['line'=>$line,'data'=>$row]){
                try{
                    if(($row['student_source']??null)==='western')$row['school_name']='WESTERN INTERNATIONAL SCHOOL';
                    validator($row,[
                        'registration_reference'=>['required','string','max:45','regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
                        'wmi_year'=>['required',Rule::in([(string)$year->year,'WMI '.$year->year])],
                        'student_source'=>['required','in:western,other'],'student_id'=>['nullable','required_if:student_source,western','string','max:255'],
                        'student_name'=>['required','string','max:255'],'student_name_kh'=>['nullable','string','max:255'],
                        'date_of_birth'=>['nullable','date_format:Y-m-d','before_or_equal:today'],'gender'=>['required','in:M,F'],
                        'current_grade'=>['required','string','max:100'],'grade_contest'=>['required',Rule::in(WmiRegistrationController::GRADES)],
                        'campus_study'=>['required','string','max:255'],'campus_registered'=>['required','string','max:255'],
                        'school_name'=>['nullable','required_if:student_source,other','string','max:255'],'exam_center'=>['required','string','max:255'],
                        'phone_number'=>['nullable','string','max:40'],'telegram_number'=>['nullable','string','max:40'],'email_address'=>['nullable','email','max:255'],
                        'wmi_id_number'=>['nullable','string','max:80','not_regex:/^[=+@-]/'],
                        'room_no'=>['nullable','required_with:seat_no','integer','min:1','max:9999'],'seat_no'=>['nullable','required_with:room_no','integer','min:1','max:9999'],
                        'remark'=>['nullable','string','max:2000'],'registered_at'=>['nullable','date_format:Y-m-d H:i:s','before_or_equal:now'],
                    ])->validate();
                    $ref=$row['registration_reference'];
                    if(isset($seen[mb_strtolower($ref)]))throw ValidationException::withMessages(['reference'=>'Duplicate registration reference in this file.']);
                    $seen[mb_strtolower($ref)]=true;
                    $center=$find($centers,'name',$row['exam_center'],'Exam center for the selected WMI year');
                    $school=$row['student_source']==='other'?$find($schools,'name_en',$row['school_name'],'School'):null;
                    $campus=$row['campus_registered']==='Online'?null:$find($campuses,'campus_name_en',$row['campus_registered'],'Registration campus');
                    $data=$row;
                    foreach(['registration_reference','wmi_year','student_id','school_name','exam_center','registered_at'] as $key)unset($data[$key]);
                    $data+=['reference'=>$ref,'wmi_year_id'=>$yearId,'wmi_exam_center_id'=>$center->id,'wmi_school_id'=>$school?->id,'registrar_campus_id'=>$campus?->id,'student_code'=>$row['student_id']];
                    foreach(['room_no','seat_no'] as $key)$data[$key]=$data[$key]===null?null:(int)$data[$key];
                    if($row['registered_at'])$data['created_at']=$row['registered_at'];
                    $old=$references->get(mb_strtolower($ref));
                    if($old){
                        foreach($data as $key=>$value){
                            $saved=$key==='date_of_birth'?$old->date_of_birth?->format('Y-m-d'):($key==='created_at'?$old->created_at?->format('Y-m-d H:i:s'):$old->$key);
                            if((string)$saved!==(string)$value)throw ValidationException::withMessages(['reference'=>'This reference already exists with different data. Existing students are never overwritten by history import.']);
                        }
                        $skipped++;continue;
                    }
                    $record=new WmiRegistration($data);
                    if(isset($students[$identity($record)]))throw ValidationException::withMessages(['student'=>'This student is already registered for the selected WMI year.']);
                    if($data['wmi_id_number']&&isset($ids[mb_strtolower($data['wmi_id_number'])]))throw ValidationException::withMessages(['wmi_id_number'=>'Duplicate WMI ID for this year.']);
                    if($data['room_no']&&isset($seats[implode(':',[$center->id,$data['room_no'],$data['seat_no']])]))throw ValidationException::withMessages(['seat_no'=>'This room and seat are already assigned.']);
                    $remember($record);
                    $pending[]=$data;
                }catch(ValidationException $e){foreach($e->errors() as $messages)foreach($messages as $message)$errors[]="Row $line: $message";}
                if(count($errors)>=50)break;
            }
            if($errors)throw ValidationException::withMessages(['file'=>array_slice($errors,0,50)]);
            foreach($pending as $data)WmiRegistration::create($data+['registered_by'=>$userId]);
            return ['imported'=>count($pending),'skipped'=>$skipped];
        });
    }
}
