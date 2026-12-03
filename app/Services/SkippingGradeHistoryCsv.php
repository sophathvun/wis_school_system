<?php

namespace App\Services;

use App\Models\{AcademicYear,Grade,SchoolClass,Session,StudentEnrollment,StudentSkippingGrade,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SkippingGradeHistoryCsv
{
    public const HEADERS = ['student_id','campus','academic_year','source_grade','source_class','source_session',
        'target_academic_year','target_grade','target_class','target_session','application_date','approval_number','approval_date','parent_name','parent_phone','reason'];

    public function sample(): array
    {
        return [
            ['SAMPLE001','BCH','2024-2025','G2','A','III','2024-2025','G4','B','III','2024-09-02','HISTORY-001','2024-09-10','SOK DARA','012 345 678','Historical approval: skipped Grade 3'],
            ['SAMPLE002','BCH','2024-2025','G3','B','III','2025-2026','G5','A','III','2025-06-02','HISTORY-002','2025-06-10','CHAN SOK','097 123 4567','Historical approval: skipped Grade 4'],
        ];
    }

    public function encode(iterable $rows): string
    {
        $file=fopen('php://temp','r+');fwrite($file,"\xEF\xBB\xBF");
        fputcsv($file,self::HEADERS,',','"','');
        foreach($rows as $row)fputcsv($file,array_map(function($value){
            $value=(string)($value??'');
            return preg_match('/^[\s]*[=+@-]/u',$value)?"'".$value:$value;
        },$row),',','"','');
        rewind($file);$bytes=stream_get_contents($file);fclose($file);return $bytes;
    }

    public function exportRows($records): array
    {
        return $records->filter(fn($record)=>$record->status==='approved'&&($record->isHistorical()||!empty($record->student_snapshot['historical_import'])))->map(function($record){
            $s=$record->student_snapshot;
            return [$s['student_id'],$s['campus_en'],$s['academic_year'],$s['source_grade'],$s['source_class'],$s['source_session']??'',
                $s['target_academic_year']??$s['academic_year'],$s['target_grade'],$s['target_class'],$s['target_session']??'',
                $record->application_date?->toDateString(),$record->reference_number,$record->approval_date?->toDateString(),
                $record->parent_name,$record->parent_phone,$record->reason];
        })->values()->all();
    }

    public function import(User $user,string $path): int
    {
        app(StudentSkippingGradeService::class)->authorize($user,'approve');
        $file=fopen($path,'r');$header=fgetcsv($file,0,',','"','');
        if($header)$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
        if($header!==self::HEADERS){fclose($file);$this->invalid(1,'Use the exact columns from the sample CSV.');}
        $input=[];$line=1;
        try{
            while(($row=fgetcsv($file,0,',','"',''))!==false){
                $line++;if(count($row)===1&&trim((string)$row[0])==='')continue;
                if(count($input)>=500)$this->invalid($line,'Import at most 500 records per file.');
                if(count($row)!==count(self::HEADERS))$this->invalid($line,'Incorrect number of columns.');
                foreach($row as &$value){$value=trim((string)$value);if(str_starts_with($value,"'")&&preg_match('/^\s*[=+@-]/u',substr($value,1)))$value=substr($value,1);}unset($value);
                if(!mb_check_encoding(implode('',$row),'UTF-8'))$this->invalid($line,'Save the file as CSV UTF-8.');
                $input[$line]=array_combine(self::HEADERS,$row);
            }
        }finally{fclose($file);}
        if(!$input)$this->invalid(2,'The CSV contains no history records.');
        return DB::transaction(function()use($input,$user){
            foreach($input as $line=>$data){
                $validator=Validator::make($data,[
                    'student_id'=>'required|string|max:80','campus'=>'required|string|max:100','academic_year'=>['required','regex:/^\d{4}-\d{4}$/'],
                    'source_grade'=>'required|string|max:80','source_class'=>'required|string|max:80','source_session'=>'nullable|string|max:80',
                    'target_academic_year'=>'required|string|max:9','target_grade'=>'required|string|max:80','target_class'=>'required|string|max:80','target_session'=>'nullable|string|max:80',
                    'application_date'=>'required|date_format:Y-m-d','approval_number'=>'required|string|max:60',
                    'approval_date'=>'required|date_format:Y-m-d|after_or_equal:application_date','parent_name'=>'required|string|max:200','parent_phone'=>'nullable|string|max:50','reason'=>'nullable|string|max:5000',
                ]);
                if($validator->fails())$this->invalid($line,implode(' ',$validator->errors()->all()));
                $sources=StudentEnrollment::with(['student','campus','academicYear','grade','schoolClass','session'])
                    ->whereHas('student',fn($q)=>$q->where('student_id',$data['student_id']))
                    ->whereHas('campus',fn($q)=>$q->where('campus_name_en',$data['campus']))
                    ->whereHas('academicYear',fn($q)=>$q->regular()->where('academic_year',$data['academic_year'])->whereIn('lifecycle_status',['finished','archived']))
                    ->whereHas('grade',fn($q)=>$q->where(fn($g)=>$g->where('grade_short_name',$data['source_grade'])->orWhere('grade',$data['source_grade'])))
                    ->whereHas('schoolClass',fn($q)=>$q->where('class_name',$data['source_class']))
                    ->when($data['source_session']!=='',fn($q)=>$q->whereHas('session',fn($s)=>$s->where('session_short_name',$data['source_session'])))
                    ->whereNotIn('enrollment_status',['pending','cancelled','promotion_cancelled'])->lockForUpdate()->get();
                if($sources->count()!==1)$this->invalid($line,'Source placement must match exactly one existing enrollment in a finished or archived regular academic year. Check Student ID, campus, grade, class and session.');
                $e=$sources->first();
                // Lock the student too, preventing concurrent duplicate history uploads.
                DB::table('tb_student')->where('id',$e->student_id)->lockForUpdate()->first();
                $years=AcademicYear::regular()->where('academic_year',$data['target_academic_year'])->get();
                $grades=Grade::where(fn($q)=>$q->where('grade_short_name',$data['target_grade'])->orWhere('grade',$data['target_grade']))->get();
                if($years->count()!==1||$grades->count()!==1)$this->invalid($line,'Target academic year and grade must match existing records exactly.');
                $year=$years->first();$grade=$grades->first();
                if(strcmp($year->academic_year,$e->academicYear->academic_year)<0||(int)$grade->grade_order<=(int)$e->grade->grade_order)$this->invalid($line,'Target year cannot be earlier, and target grade must be higher than the source grade.');
                $classes=SchoolClass::where(fn($q)=>$q->where('grade_id',$grade->id)->orWhereNull('grade_id'))
                    ->where(fn($q)=>$q->where('academic_year_id',$year->id)->orWhereNull('academic_year_id'))->where('class_name',$data['target_class'])->get();
                if($classes->count()!==1)$this->invalid($line,'Target class must match one existing class for the target year and grade.');
                $session=null;
                if($data['target_session']!==''){
                    $sessions=Session::where('session_short_name',$data['target_session'])->get();
                    if($sessions->count()!==1)$this->invalid($line,'Target session must match one existing session.');$session=$sessions->first();
                }
                if($classes->first()->session_id && $classes->first()->session_id!==$session?->id)$this->invalid($line,'Target session does not match the selected class.');
                if(StudentSkippingGrade::where('reference_number',$data['approval_number'])->orWhere(fn($q)=>$q->where('enrollment_id',$e->id)->whereIn('status',['draft','pending','approved']))->exists())$this->invalid($line,'Approval number or source enrollment already has a skipping request. Existing history is never overwritten.');
                $snapshot=['historical'=>true,'historical_import'=>true,'imported_by'=>$user->id,'imported_at'=>now()->toIso8601String(),
                    'student_id'=>$e->student->student_id,'name_en'=>$e->student->full_name_en,'name_kh'=>$e->student->full_name_kh,
                    'date_of_birth'=>$e->student->date_of_birth?->format('Y-m-d'),'gender'=>$e->student->gender,
                    'campus_en'=>$e->campus->campus_name_en,'campus_kh'=>$e->campus->campus_name_kh,
                    'academic_year'=>$e->academicYear->academic_year,'target_academic_year'=>$year->academic_year,
                    'source_grade'=>$e->grade->grade_short_name?:$e->grade->grade,'source_class'=>$e->schoolClass->class_name,'source_session'=>$e->session?->session_short_name,
                    'target_grade'=>$grade->grade_short_name?:$grade->grade,'target_class'=>$classes->first()->class_name,'target_session'=>$session?->session_short_name];
                StudentSkippingGrade::create(['enrollment_id'=>$e->id,'student_id'=>$e->student_id,'campus_id'=>$e->campus_id,'academic_year_id'=>$e->academic_year_id,
                    'source_grade_id'=>$e->grade_id,'source_class_id'=>$e->class_id,'source_session_id'=>$e->session_id,
                    'target_academic_year_id'=>$year->id,'target_grade_id'=>$grade->id,'target_class_id'=>$classes->first()->id,'target_session_id'=>$session?->id,
                    'status'=>'approved','approval_flow_mode'=>'legacy','student_snapshot'=>$snapshot,'application_date'=>$data['application_date'],
                    'approval_date'=>$data['approval_date'],'reference_number'=>$data['approval_number'],'parent_name'=>$data['parent_name'],
                    'parent_phone'=>$data['parent_phone']?:null,'reason'=>$data['reason']?:null,'criteria'=>[],'committee_names'=>[],
                    'created_by'=>$user->id,'updated_by'=>$user->id,'approval_snapshot'=>['historical'=>true,'historical_import'=>true,'enrollment_unchanged'=>true,'imported_by'=>$user->id,'imported_at'=>now()->toIso8601String()]]);
            }
            return count($input);
        });
    }

    private function invalid(int $line,string $message): never
    {
        throw ValidationException::withMessages(['csv'=>"CSV row $line: $message"]);
    }
}
