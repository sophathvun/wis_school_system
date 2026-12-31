<?php
namespace App\Support;

class StudentCouncilMemberReport
{
    public const TITLE_KH='បញ្ជីឈ្មោះសមាជិកក្រុមព្រឹក្សាសិស្ស';
    public const TITLE_EN='Student Leadership Members';

    public function rows($members,$positions)
    {
        $positions=$positions->keyBy('name_en');
        return $members->map(function($member)use($positions){
            $enrollment=$member->enrollment;$student=$enrollment?->student;
            $grade=trim(preg_replace('/^(?:Grade\s*|G(?=\d))/i','',$enrollment?->grade?->grade_short_name?:$enrollment?->grade?->grade??''));
            $class=trim($enrollment?->schoolClass?->class_name??'');$gradeClass=preg_match('/^\d/',$class)?$class:$grade.$class;
            $group=$enrollment?->session?->session_short_name?:$enrollment?->schoolGroup?->group_name;
            $positionKh=$positions->get($member->leadership_position)?->name_kh;$positionEn=$member->leadership_position;
            if($member->represented_campus){$positionKh='ដំណាងសាខា ('.$member->represented_campus_kh.')';$positionEn='Campus Representative ['.$member->represented_campus.']';}
            elseif($member->monitored_class){$positionKh=($positionKh?:'ប្រធានថ្នាក់').' ['.$member->monitored_class.']';$positionEn='Class Monitor ['.$member->monitored_class.']';}
            return ['student_id'=>$student?->student_id,'name_kh'=>$student?->full_name_kh,'name_en'=>$student?->full_name_en,'photo_path'=>$student?->photo_path,'photo_url'=>$student?->photo_url,'photo_student'=>$student,
                'academic_year'=>$enrollment?->academicYear?->academic_year,'campus'=>$enrollment?->campus?->campus_name_en,'grade_group'=>implode('-',array_filter([$gradeClass,$group])),
                'position_kh'=>$positionKh,'position_en'=>$positionEn,'from'=>$member->service_from->format('d-M-Y'),'to'=>$member->service_to->format('d-M-Y')];
        })->values();
    }
}
