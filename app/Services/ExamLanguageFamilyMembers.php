<?php
namespace App\Services;

use App\Models\{Family,Student};
use Illuminate\Database\Eloquent\Collection;

/** Read the same family records used by Student Enrollment, without changing links. */
class ExamLanguageFamilyMembers
{
    public static function load($enrollments): void
    {
        self::loadStudents(new Collection($enrollments->pluck('student')->filter()->unique('id')->values()->all()));
    }

    private static function loadStudents(Collection $students): void
    {
        $students=$students->filter(fn($student)=>!$student->relationLoaded('examLanguageFamilyMembers'))->values();
        if($students->isEmpty())return;
        $students->loadMissing(['families.members.occupationRecord','familyMembers.occupationRecord']);
        $numbers=$students->filter(fn($student)=>$student->families->flatMap->members->isEmpty())->pluck('family_number')->filter()->unique();
        $families=$numbers->isEmpty()?collect():Family::with('members.occupationRecord')->whereIn('family_number',$numbers)->get()->keyBy('family_number');
        foreach($students as $student){
            $members=$student->families->flatMap->members;
            if($members->isEmpty())$members=$families->get($student->family_number)?->members??collect();
            // Retain direct links for older students who have no family record.
            $student->setRelation('examLanguageFamilyMembers',$members->isNotEmpty()?$members->unique('id')->values():$student->familyMembers);
        }
    }

    public static function parent(Student $student,string $relationship)
    {
        self::loadStudents(new Collection([$student]));
        return $student->getRelation('examLanguageFamilyMembers')->first(fn($member)=>strtolower(trim((string)($member->pivot?->relationship_type?:$member->relationship_type)))===$relationship);
    }
}
