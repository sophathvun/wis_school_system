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
            $candidate=($candidates->get(trim((string)$enrollment->student->student_id))??collect())
                ->filter(fn($c)=>$c->academicYear&&strcmp($c->academicYear->academic_year,$year)<=0)
                ->sortByDesc(fn($c)=>$c->academicYear->academic_year.'|'.str_pad((string)$c->id,20,'0',STR_PAD_LEFT))->first();
            $saved=$manual->get($enrollment->student_id);
            $data=$candidate?->data??[];
            $provinceId=$candidate?$phnomPenh?->id:$saved?->province_id;
            $province=$candidate?$phnomPenh:$provinces->get($provinceId);
            $result[$enrollment->id]=[
                'automatic'=>(bool)$candidate,'version'=>$saved?->version??0,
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
}
