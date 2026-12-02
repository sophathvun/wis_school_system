<?php

namespace App\Services;

use App\Models\StudentEnrollment;

class G12ExamSurveyForms
{
    public const TYPES=[
        'pt_science'=>'Grade 12 Part-Time · Science-English',
        'ft_science'=>'Grade 12 Full-Day · Science-Khmer',
        'ft_social_science'=>'Grade 12 Full-Day · Social Science-Khmer',
    ];

    public function blank(string $type): array
    {
        return ['type'=>$type,'type_label'=>self::TYPES[$type],'g9'=>['exam_date'=>'','exam_center'=>'','room_number'=>'','seat_number'=>'']];
    }

    public function type(StudentEnrollment $enrollment): ?string
    {
        $group=strtoupper(str_replace('Ⅲ','III',G12ExamLanguageChoices::groupLabel($enrollment)));
        $track=$enrollment->academicTrack;
        if(!$track)return null;
        if(in_array($group,['A','M'],true)&&$track->stream_type==='science'&&$track->language==='english')return 'pt_science';
        if($group==='III'&&$track->language==='khmer')return match($track->stream_type){'science'=>'ft_science','social_science'=>'ft_social_science',default=>null};
        return null;
    }

    public function pages($enrollments): array
    {
        $enrollments->loadMissing(['academicTrack','student.nationalityCountry','student.familyMembers.occupationRecord','student.addressVillage','student.addressCommune','student.addressDistrict','student.addressProvince','student.birthVillage','student.birthCommune','student.birthDistrict','student.birthProvince']);
        ExamLanguageFamilyMembers::load($enrollments);
        $histories=app(G12G9ExamHistory::class)->forEnrollments($enrollments);
        $pages=[];$unsupported=[];$forms=app(G9ExamLanguageForms::class);
        foreach($enrollments as $enrollment){
            $type=$this->type($enrollment);
            if(!$type){$unsupported[]=['student_code'=>$enrollment->student->student_id,'name'=>$enrollment->student->full_name_en,'group'=>G12ExamLanguageChoices::groupLabel($enrollment),'track'=>$enrollment->academicTrack?->name_en??''];continue;}
            $form=$forms->form($enrollment);
            $form['grade']=G12ExamLanguageChoices::classLabel($enrollment->schoolClass?->class_name);
            $form['type']=$type;$form['type_label']=self::TYPES[$type];$form['g9']=$histories[$enrollment->id];
            $pages[]=$form;
        }
        return compact('pages','unsupported');
    }
}
