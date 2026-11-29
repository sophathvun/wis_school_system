<?php

namespace App\Support;

use App\Models\GepEnrollment;

class GepIdCardLayout
{
    public static function tokens(): array
    {
        return array_replace(StudentIdCardLayout::tokens(),['grade'=>'Level','class'=>'Level / Class'])
            + ['term'=>'Term','group'=>'Group','class_type'=>'Class Type','program'=>'Program'];
    }

    public static function defaults(): array
    {
        $text=fn($label,$value,$x,$y,$width,$height,$size=8)=>StudentIdCardLayout::textField($label,$value,$x,$y,$width,$height,$size);
        return ['fields'=>[
            'logo'=>['label'=>'School Logo','type'=>'logo','x'=>6,'y'=>3,'width'=>42,'height'=>12,'visible'=>true],
            'program'=>array_replace($text('Program','GENERAL ENGLISH PROGRAM',3,16,48,3,5.5),['bold'=>true,'color'=>'#4169cf']),
            'photo'=>['label'=>'Student Photo','type'=>'photo','x'=>17,'y'=>21,'width'=>20,'height'=>22,'visible'=>true],
            'khmer_name'=>array_replace($text('Khmer Name','{{student_name_kh}}',3,45,48,5,8),['font'=>'battambang','bold'=>true]),
            'english_name'=>array_replace($text('English Name','{{student_name_en}}',3,51,48,4,8),['bold'=>true]),
            'student_id'=>array_replace($text('Student ID','{{student_id}}',3,56,48,4,8),['bold'=>true,'color'=>'#4169cf']),
            'placement'=>$text('Placement','{{campus}} / {{class}} / {{group}}',3,61,48,4,6),
            'term'=>$text('Year / Term','{{academic_year}} / {{term}}',3,66,48,3,6),
            'qr'=>['label'=>'QR Code','type'=>'qr','x'=>19,'y'=>71,'width'=>16,'height'=>16,'visible'=>true],
            'scan'=>$text('QR Caption','SCAN TO VERIFY',3,88,48,2,4),
        ]];
    }

    public static function rules(): array
    {
        $rules=StudentIdCardLayout::rules();
        $rules['fields.*.text']=['required_if:fields.*.type,text','nullable','string','max:1000',function($attribute,$value,$fail){
            preg_match_all('/\{\{([^{}]+)\}\}/',$value??'',$matches);
            foreach($matches[1] as $token)if(!array_key_exists($token,self::tokens()))$fail('Unknown GEP card value: '.$token);
        }];
        return $rules;
    }

    public static function values(?GepEnrollment $row): array
    {
        $student=$row?->gepStudent;$profile=$student?->profile??[];
        return ['student_name'=>filled($profile['full_name_kh']??null)?$profile['full_name_kh']:($profile['full_name_en']??'STUDENT NAME'),
            'student_name_en'=>$profile['full_name_en']??'STUDENT NAME','student_name_kh'=>$profile['full_name_kh']??'',
            'student_id'=>$student?->student_identifier??'STUDENT ID','phone'=>PhoneNumber::formatCambodian($profile['home_phone']??''),
            'grade'=>$row?->level?->level_name??'Level','class'=>$row?($row->level->level_name.' / '.$row->schoolClass->class_name):'Level / Class',
            'campus'=>$row?->campus?->campus_name_en??'','academic_year'=>$row?->termAssignment?->academicYear?->academic_year??'',
            'term'=>$row?->termAssignment?->term?->term_name??'','group'=>$row?->group?->session_name??'',
            'class_type'=>$row?->classType?->type_name??'','program'=>'GEP','date_of_birth'=>$profile['date_of_birth']??'','gender'=>$profile['gender']??''];
    }
}
