<?php

namespace App\Services;

use App\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StudentGradeRepetition
{
    public const TABLE='student_grade_repetition_reviews';

    public function installed(): bool { return Schema::hasTable(self::TABLE); }

    /** Latest earlier regular year, then latest placement within that year. */
    public function previousGradeSql(): string
    {
        return "(SELECT prior.grade_id FROM tb_student_enrollment prior
            JOIN tb_academic_year prior_year ON prior_year.id=prior.academic_year_id
            JOIN tb_academic_year current_year ON current_year.id=tb_student_enrollment.academic_year_id
            WHERE prior.student_id=tb_student_enrollment.student_id
            AND prior_year.academic_year<current_year.academic_year
            AND prior_year.deleted_at IS NULL AND current_year.deleted_at IS NULL
            AND COALESCE(prior_year.period_type,'regular')='regular'
            AND COALESCE(current_year.period_type,'regular')='regular'
            AND prior.enrollment_status IN ('active','completed','finished','graduated','withdrawn')
            ORDER BY prior_year.academic_year DESC, prior.id DESC LIMIT 1)";
    }

    public function reviewScopeSql(): string
    {
        return 'r.student_id=tb_student_enrollment.student_id AND r.academic_year_id=tb_student_enrollment.academic_year_id AND r.grade_id=tb_student_enrollment.grade_id';
    }

    public function statusSql(): string
    {
        $review=$this->installed()?"WHEN EXISTS(SELECT 1 FROM ".self::TABLE." r WHERE {$this->reviewScopeSql()} AND r.is_repeating=1) THEN 'confirmed'
            WHEN EXISTS(SELECT 1 FROM ".self::TABLE." r WHERE {$this->reviewScopeSql()} AND r.is_repeating=0) THEN 'not_repeating'":'';
        return "CASE $review WHEN {$this->previousGradeSql()}=tb_student_enrollment.grade_id THEN 'possible' ELSE 'none' END";
    }

    public function applyFilter($query,?string $status): void
    {
        if(in_array($status,['confirmed','possible','not_repeating','none'],true))$query->whereRaw('('.$this->statusSql().') = ?',[$status]);
    }

    public function annotate($query): void
    {
        $query->selectRaw('('.$this->statusSql().') as repetition_status');
        $query->selectRaw($this->previousGradeSql().' as repetition_previous_grade_id');
        if($this->installed()){
            foreach(['version','notes'] as $column)$query->selectRaw('(SELECT r.'.$column.' FROM '.self::TABLE.' r WHERE '.$this->reviewScopeSql().' LIMIT 1) as repetition_'.$column);
        }
    }

    public function review(StudentEnrollment $enrollment,array $data,int $userId): void
    {
        abort_unless($this->installed(),422,'Run the grade repetition database migration before recording a review.');
        abort_if($enrollment->academicYear?->isSummer(),422,'Repeat-grade reviews apply to regular academic years.');
        DB::transaction(function()use($enrollment,$data,$userId){
            // A student lock serializes reviews across transferred placements too.
            DB::table('tb_student')->where('id',$enrollment->student_id)->lockForUpdate()->first();
            $locked=StudentEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->only(['student_id','academic_year_id','grade_id','campus_id']) !== $enrollment->only(['student_id','academic_year_id','grade_id','campus_id']),409,'This enrollment changed. Refresh the student list and try again.');
            $scope=$locked->only(['student_id','academic_year_id','grade_id']);
            $old=DB::table(self::TABLE)->where($scope)->lockForUpdate()->first();
            abort_if((int)($old->version??0)!==(int)$data['version'],409,'This review changed. Refresh the student list and try again.');
            $next=[...$scope,'is_repeating'=>$data['decision']==='automatic'?null:$data['decision']==='confirmed','notes'=>$data['notes']??null,
                'reviewed_by'=>$userId,'version'=>($old->version??0)+1,'updated_at'=>now()];
            if($old)DB::table(self::TABLE)->where('id',$old->id)->update($next);
            else DB::table(self::TABLE)->insert([...$next,'created_at'=>now()]);
            DB::table('student_grade_repetition_events')->insert([
                ...$scope,'enrollment_id'=>$enrollment->id,'decision'=>$data['decision'],
                'before'=>$old?json_encode($old,JSON_THROW_ON_ERROR):null,
                'after'=>$next?json_encode($next,JSON_THROW_ON_ERROR):null,
                'changed_by'=>$userId,'created_at'=>now(),
            ]);
        });
    }
}
