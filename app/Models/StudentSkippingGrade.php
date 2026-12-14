<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentSkippingGrade extends Model
{
    use SoftDeletes;
    protected $table = 'tb_student_skipping_grade';
    protected $guarded = ['id'];
    protected $casts = [
        'student_snapshot'=>'array','criteria'=>'array','committee_names'=>'array','approval_snapshot'=>'array',
        'workflow_signer_snapshot'=>'array','supporting_documents'=>'array',
        'application_date'=>'date','approval_date'=>'date','received_date'=>'date','review_date'=>'date','effective_date'=>'date',
        'parent_signed_at'=>'datetime','submitted_at'=>'datetime','approved_at'=>'datetime','rejected_at'=>'datetime',
        'signed_request_archived_at'=>'datetime',
    ];
    public function student() { return $this->belongsTo(Student::class); }
    public function enrollment() { return $this->belongsTo(StudentEnrollment::class); }
    public function campus() { return $this->belongsTo(SchoolInfo::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function targetGrade() { return $this->belongsTo(Grade::class,'target_grade_id'); }
    public function targetAcademicYear() { return $this->belongsTo(AcademicYear::class,'target_academic_year_id'); }
    public function targetEnrollment() { return $this->belongsTo(StudentEnrollment::class,'target_enrollment_id'); }
    public function targetClass() { return $this->belongsTo(SchoolClass::class,'target_class_id'); }
    public function creator() { return $this->belongsTo(User::class,'created_by'); }
    public function submitter() { return $this->belongsTo(User::class,'submitted_by'); }
    public function approver() { return $this->belongsTo(User::class,'approved_by'); }
    public function approvalSteps() { return $this->hasMany(SkippingGradeApprovalStep::class, 'request_id')->orderBy('sequence'); }
    public function usesSequentialFlow(): bool { return $this->approval_flow_mode === 'sequential'; }
    public function isHistorical(): bool { return (bool)($this->student_snapshot['historical'] ?? false); }
    public function approvalDates(): array
    {
        return collect(['received_date','review_date','approval_date','effective_date'])
            ->mapWithKeys(fn($field)=>[$field=>$this->$field?->toDateString()])->all();
    }
}
