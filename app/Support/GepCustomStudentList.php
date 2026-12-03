<?php
namespace App\Support;

class GepCustomStudentList
{
    private array $occupations=[];
    private array $nationalities=[];
    public const DEFAULTS=['student_id','full_name_en','full_name_kh','gender','term','campus','level_class','group'];
    public function columns(): array
    {
        $columns=[];
        $add=function($key,$label,$group)use(&$columns){$columns[$key]=compact('key','label','group');};
        $add('student_id','Student ID','Student Information');
        foreach(GepStudentProfile::FIELDS as $key)if(!str_ends_with($key,'_id'))$add($key,match($key){'full_name_en'=>'Student Name English','full_name_kh'=>'Student Name Khmer','home_phone'=>'Home Phone',default=>ucwords(str_replace('_',' ',$key))},'Student Information');
        foreach(GepTransferNames::fields() as $key)$add($key,ucwords(str_replace('_',' ',$key)),'Student Information');
        foreach(['term'=>'Academic Year / Term','campus'=>'Campus','level'=>'Level','class'=>'Class','level_class'=>'Level / Class','class_type'=>'Class Type','group'=>'Group','student_type'=>'Student Type','enrollment_status'=>'Enrollment Status','enrolled_on'=>'Enrolled On','withdrawn_on'=>'Withdrawn On','withdrawal_reason'=>'Withdrawal Reason','notes'=>'Enrollment Notes'] as $key=>$label)$add($key,$label,'Enrollment');
        foreach(['mother','father','guardian'] as $parent)foreach(['name_en'=>'Name English','name_kh'=>'Name Khmer','phone'=>'Phone','occupation'=>'Occupation','nationality'=>'Nationality','workplace'=>'Workplace'] as $field=>$label)$add($parent.'_'.$field,ucfirst($parent).' '.$label,'Family');
        return $columns;
    }
    public function values($enrollment,array $keys,array $parents): array
    {
        $profile=$enrollment->gepStudent->profile??[];$names=[];
        if(array_intersect($keys,GepTransferNames::fields()))$names=GepTransferNames::export($profile);
        $values=[];
        foreach($keys as $key){
            if(preg_match('/^(mother|father|guardian)_(name_en|name_kh|phone|occupation|nationality|workplace)$/',$key,$match)){
                $parent=$parents[$match[1]]??[];$field=$match[2];
                $value=$parent[$field]??'';
                if($field==='occupation'&&!empty($parent['occupation_id'])){
                    $id=$parent['occupation_id'];
                    if(!array_key_exists($id,$this->occupations))$this->occupations[$id]=\App\Models\Occupation::find($id)?->occupation_name_en;
                    $value=$this->occupations[$id]??$value;
                }
                if($field==='nationality'&&!empty($parent['nationality_country_id'])){
                    $id=$parent['nationality_country_id'];
                    if(!array_key_exists($id,$this->nationalities))$this->nationalities[$id]=\App\Models\Country::find($id)?->nationality_name_en;
                    $value=$this->nationalities[$id]??$value;
                }
            }else $value=match($key){
                'student_id'=>$enrollment->gepStudent->student_identifier,
                'term'=>$enrollment->termAssignment->academicYear->academic_year.' / '.$enrollment->termAssignment->term->term_name,
                'campus'=>$enrollment->campus?->campus_name_en,'level'=>$enrollment->level?->level_name,'class'=>$enrollment->schoolClass?->class_name,
                'level_class'=>$enrollment->level?->level_name.' - '.$enrollment->schoolClass?->class_name,
                'class_type'=>$enrollment->classType?->type_name,'group'=>$enrollment->group?->group_code?:$enrollment->group?->session_name,
                'student_type'=>ucfirst($enrollment->student_type??''),'enrollment_status'=>ucfirst($enrollment->enrollment_status??''),
                'enrolled_on'=>$enrollment->enrolled_on?->format('d/m/Y'),'withdrawn_on'=>$enrollment->withdrawn_on?->format('d/m/Y'),
                'withdrawal_reason'=>$enrollment->withdrawal_reason,'notes'=>$enrollment->notes,
                'date_of_birth'=>!empty($profile[$key])?\Carbon\Carbon::parse($profile[$key])->format('d/m/Y'):'',
                default=>$names[$key]??$profile[$key]??'',
            };
            $values[$key]=is_scalar($value)?(string)$value:'';
        }
        return $values;
    }
}
