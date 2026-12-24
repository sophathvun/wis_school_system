<?php

namespace App\Services;

use App\Models\WmiYear;
use Illuminate\Validation\ValidationException;

class WmiContestEligibility
{
    public static function grade(?string $value): ?int
    {
        $value=trim((string)$value);
        // Match compact enrollment classes (K3B) as well as separated ones (K3-B).
        if(preg_match('/^(?:K(?:G|indergarten)?(?:\s*\d)?|N(?:ursery)?)(?:\b|[-\s]|[A-Z](?=$|[-\s]))/i',$value))return 0;
        if(preg_match('/^(?:Grade\s*)?(0|[1-9]|1[0-2])(?=$|[A-Z\s-])/i',$value,$match))return (int)$match[1];
        return null;
    }

    public static function code(int $grade): string { return $grade===0?'K':(string)$grade; }

    public function range(string $birthDate,string $currentGrade,string $gradeZeroFrom): array
    {
        $birth=\Carbon\CarbonImmutable::createFromFormat('!Y-m-d',$birthDate);
        $zero=\Carbon\CarbonImmutable::createFromFormat('!Y-m-d',$gradeZeroFrom);
        $recommended=null;
        for($grade=0;$grade<=12;$grade++)if($birth->greaterThanOrEqualTo($zero->subYears($grade))){$recommended=$grade;break;}
        $current=self::grade($currentGrade);
        $allowed=$recommended!==null&&$current!==null?array_map(self::code(...),range($recommended,max($recommended,$current))):[];
        return ['recommended'=>$recommended===null?null:self::code($recommended),'current'=>$current===null?null:self::code($current),'allowed'=>$allowed];
    }

    public function validate(WmiYear $year,array $data): void
    {
        // Existing years remain unchanged until the committee saves their DOB table.
        if(!$year->grade_zero_birth_from)return;
        if(empty($data['date_of_birth']))throw ValidationException::withMessages(['date_of_birth'=>'A date of birth is required to recommend the WMI contest grade.']);
        validator($data,['date_of_birth'=>['date_format:Y-m-d','before_or_equal:today']])->validate();
        $range=$this->range($data['date_of_birth'],$data['current_grade']??'',$year->grade_zero_birth_from->format('Y-m-d'));
        if($range['current']===null)throw ValidationException::withMessages(['current_grade'=>'Enter a current school grade from K (Grade 0) to Grade 12, for example 3A or Grade 3.']);
        if($range['recommended']===null)throw ValidationException::withMessages(['date_of_birth'=>'This date of birth falls outside the configured WMI Grade 0–12 table. Please contact the WMI team.']);
        if(!in_array((string)($data['grade_contest']??''),$range['allowed'],true))throw ValidationException::withMessages(['grade_contest'=>'Choose a contest grade between '.self::label($range['allowed'][0]).' and '.self::label(end($range['allowed'])).'. The date-of-birth recommendation is '.self::label($range['recommended']).'.']);
    }

    public static function label(string $grade): string { return $grade==='K'?'K (Grade 0)':'Grade '.$grade; }
}
