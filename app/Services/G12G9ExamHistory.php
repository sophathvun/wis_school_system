<?php

namespace App\Services;

use App\Models\{G9ExamCandidate,StudentG9ExamHistory};

class G12G9ExamHistory
{
    /** Exact student codes only; never infer identity from names or campus. */
    public function forEnrollments($enrollments): array
    {
        if($enrollments->isEmpty())return [];
        $candidates=G9ExamCandidate::with('academicYear')->whereIn('student_code',$enrollments->map(fn($e)=>trim((string)$e->student->student_id))->filter()->unique())->get()->groupBy('student_code');
        $manual=StudentG9ExamHistory::whereIn('student_id',$enrollments->pluck('student_id'))->get()->keyBy('student_id');
        $phnomPenh=$candidates->isEmpty()?null:\App\Models\Province::where('province_name_en','Phnom Penh')->orWhereIn('province_name_kh',['ភ្នំពេញ','រាជធានីភ្នំពេញ'])->orderBy('id')->first();
        $provinceIds=$manual->pluck('province_id')->filter()->unique();
        $provinces=$provinceIds->isEmpty()?collect():\App\Models\Province::whereIn('id',$provinceIds)->get()->keyBy('id');
        $result=[];
        foreach($enrollments as $enrollment){
            $year=(string)$enrollment->academicYear?->academic_year;
            $applicable=($candidates->get(trim((string)$enrollment->student->student_id))??collect())
                ->filter(fn($c)=>$c->academicYear&&strcmp($c->academicYear->academic_year,$year)<=0)
                ->sortByDesc(fn($c)=>$c->academicYear->academic_year.'|'.str_pad((string)$c->id,20,'0',STR_PAD_LEFT));
            $westernCandidate=$applicable->first();
            $passed=$applicable->first(fn($c)=>$this->outcome($c)==='passed');
            $candidate=$passed;
            $saved=$manual->get($enrollment->student_id);
            if ($saved?->source === 'other_school') $candidate = null;
            $version=$saved?->version??0;
            // Legacy manual details are usable when no Western record exists. A
            // non-passing Western record requires an explicit Other School override.
            if ($westernCandidate && $saved?->source !== 'other_school') $saved=null;
            $data=$candidate?->data??[];
            $provinceId=$candidate?$phnomPenh?->id:$saved?->province_id;
            $province=$candidate?$phnomPenh:$provinces->get($provinceId);
            $result[$enrollment->id]=[
                'automatic'=>(bool)$candidate,'version'=>$version,
                'has_western'=>(bool)$westernCandidate, 'western_passed'=>(bool)$passed,
                'western_outcome'=>$passed?'passed':($westernCandidate?$this->outcome($westernCandidate):null),
                'external_override'=>$saved?->source==='other_school', 'source'=>$candidate?'western':'other_school',
                'school_name'=>$saved?->school_name??'', 'change_reason'=>$saved?->change_reason??'',
                'exam_center'=>$candidate?($data['exam_center']??''):($saved?->exam_center??''),
                'province_id'=>$provinceId,
                'province_en'=>$province?->province_name_en??($candidate?'Phnom Penh':''),
                'province_kh'=>$candidate?'រាជធានីភ្នំពេញ':($province?->province_name_kh??''),
                'exam_date'=>$candidate?($data['exam_date']??''):($saved?->exam_date??''),
                'room_number'=>$candidate?($data['room_number']??''):($saved?->room_number??''),
                'seat_number'=>$candidate?($data['seat_number']??''):($saved?->seat_number??''),
            ];
        }
        return $result;
    }

    private function outcome(G9ExamCandidate $candidate): string
    {
        if ($candidate->attendance_status==='absent') return 'absent';
        $score=\App\Support\G9ScoreSummary::calculate($candidate->data??[]);
        return !$score['complete']?'pending':($score['total']<260?'failed':'passed');
    }
}
