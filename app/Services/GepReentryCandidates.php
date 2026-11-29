<?php

namespace App\Services;

use App\Models\{GepEnrollment,GepTermAssignment};
use Illuminate\Database\Eloquent\Builder;

class GepReentryCandidates
{
    public function terms()
    {
        return GepTermAssignment::with(['academicYear','term'])->get()
            ->sortBy(fn($term)=>[$term->academicYear->academic_year,(int)$term->sort_order,(int)$term->id])->values();
    }

    public function query(?GepTermAssignment $target): Builder
    {
        $query=GepEnrollment::query();
        if(!$target || !in_array($target->lifecycle_status,['started','pending'],true)
            || !$target->academicYear->status || !$target->term->status)return $query->whereRaw('1=0');
        $terms=$this->terms();
        $earlier=$terms->filter(fn($term)=>[$term->academicYear->academic_year,(int)$term->sort_order]<[$target->academicYear->academic_year,(int)$target->sort_order])->values();
        $gapTerms=$earlier->slice(0,max(0,$earlier->count()-1))->pluck('id');
        $eligibleTerms=[...$earlier->pluck('id')->all(),$target->id];
        return $query->whereIn('term_assignment_id',$eligibleTerms)
            ->where(fn($q)=>$q->where('enrollment_status','withdrawn')->orWhere(fn($q)=>$q->where('enrollment_status','completed')->whereIn('term_assignment_id',$gapTerms)))
            // Check the latest enrollment across every campus before applying the user's campus scope.
            ->whereNotExists(function($q){
                $q->selectRaw('1')->from('tb_gep_enrollment as later')
                    ->join('tb_gep_term_assignment as lt','lt.id','=','later.term_assignment_id')
                    ->join('tb_gep_academic_year as ly','ly.id','=','lt.academic_year_id')
                    ->join('tb_gep_term_assignment as st','st.id','=','tb_gep_enrollment.term_assignment_id')
                    ->join('tb_gep_academic_year as sy','sy.id','=','st.academic_year_id')
                    ->whereNull('later.deleted_at')->whereColumn('later.gep_student_id','tb_gep_enrollment.gep_student_id')
                    ->where(fn($q)=>$q->whereColumn('ly.academic_year','>','sy.academic_year')
                        ->orWhere(fn($q)=>$q->whereColumn('ly.academic_year','sy.academic_year')->whereColumn('lt.sort_order','>','st.sort_order'))
                        ->orWhere(fn($q)=>$q->whereColumn('later.term_assignment_id','tb_gep_enrollment.term_assignment_id')->whereColumn('later.id','>','tb_gep_enrollment.id')));
            })
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('tb_gep_enrollment as current')
                ->whereNull('current.deleted_at')->whereColumn('current.gep_student_id','tb_gep_enrollment.gep_student_id')->whereIn('current.enrollment_status',['active','pending']))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('tb_gep_enrollment_history as used')->where('used.action','reentered')
                ->whereColumn('used.after_values->source_enrollment_id','tb_gep_enrollment.id'));
    }
}
