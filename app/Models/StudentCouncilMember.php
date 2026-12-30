<?php
namespace App\Models;

use Illuminate\Database\Eloquent\{Model,SoftDeletes};

class StudentCouncilMember extends Model
{
    use SoftDeletes;
    protected $fillable=['enrollment_id','leadership_position','service_from','service_to','status','created_by','version'];
    protected $casts=['service_from'=>'date','service_to'=>'date','version'=>'integer'];
    public function enrollment(){return $this->belongsTo(StudentEnrollment::class);}
    public function certificate(){return $this->hasOne(StudentCouncilCertificate::class,'member_id');}
    public function scopeLeadershipOrder($query)
    {
        $position=StudentCouncilPosition::select('sort_order')->whereColumn('name_en','student_council_members.leadership_position')->orderBy('id')->limit(1);
        $enrollment=\Illuminate\Support\Facades\DB::table('tb_student_enrollment as council_enrollment')->whereColumn('council_enrollment.id','student_council_members.enrollment_id');
        $campus=(clone $enrollment)->leftJoin('tb_school_info as council_campus','council_campus.id','=','council_enrollment.campus_id')->selectRaw('LOWER(council_campus.campus_name_en)')->limit(1);
        // Casting the normalized grade gives 1, 2, ... 10, 11, 12 instead of text order.
        $grade=(clone $enrollment)->leftJoin('tb_grade as council_grade','council_grade.id','=','council_enrollment.grade_id')->selectRaw("CAST(REPLACE(REPLACE(UPPER(COALESCE(NULLIF(council_grade.grade_short_name,''),council_grade.grade,'')),'GRADE',''),'G','') AS UNSIGNED)")->limit(1);
        $class=(clone $enrollment)->leftJoin('tb_class as council_class','council_class.id','=','council_enrollment.class_id')->selectRaw('LOWER(council_class.class_name)')->limit(1);
        return $query->orderByRaw('COALESCE(('.$position->toSql().'),2147483647) ASC',$position->getBindings())
            ->orderBy($campus)->orderBy($grade)->orderBy($class)->orderBy('student_council_members.id');
    }
    public function getRepresentedCampusAttribute(): ?string
    {
        if(strtolower(preg_replace('/\s+/',' ',trim($this->leadership_position)))!=='campus representative')return null;
        return $this->enrollment?->campus?->campus_name_en;
    }
    public function getRepresentedCampusKhAttribute(): ?string
    {
        if(!$this->represented_campus)return null;
        return $this->enrollment?->campus?->campus_name_kh?:$this->represented_campus;
    }
    public function getMonitoredClassAttribute(): ?string
    {
        if(strtolower(preg_replace('/\s+/',' ',trim($this->leadership_position)))!=='class monitor')return null;
        $enrollment=$this->enrollment;if(!$enrollment)return null;
        $grade=trim(preg_replace('/^(?:Grade\s*|G(?=\d))/i','',$enrollment->grade?->grade_short_name?:$enrollment->grade?->grade??''));
        $class=trim($enrollment->schoolClass?->class_name??'');$gradeClass=preg_match('/^\d/',$class)?$class:$grade.$class;
        return implode(' - ',array_filter([$enrollment->campus?->campus_name_en,$gradeClass,$enrollment->session?->session_short_name?:$enrollment->schoolGroup?->group_name]))?:null;
    }
}
