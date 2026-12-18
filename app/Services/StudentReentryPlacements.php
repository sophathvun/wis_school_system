<?php

namespace App\Services;

use Illuminate\Support\Facades\Schema;

class StudentReentryPlacements
{
    /** Retain source rows for audit, but count the return placement once in that year. */
    public function excludeSuperseded($query, string $alias, ?string $cutoff=null, string $idColumn='id')
    {
        if(!Schema::hasColumn('tb_student_enrollment_history','source_enrollment_id'))return $query;
        return $query->whereNotExists(function($return)use($alias,$cutoff,$idColumn){
            $return->selectRaw('1')->from('tb_student_enrollment_history as reentry_placement')
                ->join('tb_student_enrollment as returned_placement','returned_placement.id','=','reentry_placement.enrollment_id')
                ->where('reentry_placement.action_type','re_entry')
                ->whereColumn('reentry_placement.source_enrollment_id',$alias.'.'.$idColumn)
                ->whereColumn('returned_placement.student_id',$alias.'.student_id')
                ->whereColumn('returned_placement.academic_year_id',$alias.'.academic_year_id')
                ->whereColumn('returned_placement.id','!=',$alias.'.'.$idColumn)
                ->whereNotIn('returned_placement.enrollment_status',['cancelled','promotion_cancelled'])
                ->when($cutoff,fn($q)=>$q->whereDate('reentry_placement.effective_on','<=',$cutoff));
        });
    }
}
