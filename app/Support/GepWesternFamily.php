<?php
namespace App\Support;

use App\Models\Student;
use App\Services\ExamLanguageFamilyMembers;

class GepWesternFamily
{
    public static function parents(Student $student): array
    {
        $parents=[];
        foreach(['mother','father','guardian'] as $relationship){
            $member=ExamLanguageFamilyMembers::parent($student,$relationship);if(!$member)continue;
            $parents[$relationship]=[
                'name_en'=>$member->full_name_en,'name_kh'=>$member->full_name_kh,'phone'=>$member->phone,'workplace'=>$member->workplace,
                'occupation_id'=>$member->occupation_id,'occupation'=>$member->occupationRecord?->occupation_name_en?:($member->occupation_en?:($member->occupation_kh?:$member->occupation)),
                'nationality_country_id'=>$member->nationality_country_id,'nationality'=>$member->nationality_en?:$member->nationality_kh,
            ];
        }
        return $parents;
    }
}
