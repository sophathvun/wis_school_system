<?php
namespace App\Models;

use Illuminate\Database\Eloquent\{Model, SoftDeletes};

class GepEnrollment extends Model
{
    use SoftDeletes;
    protected $table = 'tb_gep_enrollment';
    protected $fillable = ['gep_student_id','term_assignment_id','campus_id','level_id','class_type_id','class_id','group_id','student_type','enrollment_status','enrolled_on','notes','guardian_name','guardian_phone','created_by','updated_by','active_slot','withdrawn_on','withdrawal_reason','withdrawal_notes'];
    protected $casts = ['enrolled_on'=>'date:Y-m-d','withdrawn_on'=>'date:Y-m-d', 'parent_information'=>'array', 'payment_updated_at'=>'datetime'];
    protected static function booted(): void
    {
        static::creating(function(self $enrollment){\App\Services\GepIdCardQrCodes::ensure((int)$enrollment->gep_student_id);});
        static::creating(function(self $enrollment){if(!array_key_exists('payment_status',$enrollment->getAttributes()))$enrollment->payment_status='unpaid';});
        static::saving(function(self $enrollment){
            if(blank($enrollment->student_type)){
                $previous=self::where('gep_student_id',$enrollment->gep_student_id);
                if($enrollment->exists)$previous->where('id','!=',$enrollment->id);
                $enrollment->student_type=$previous->exists()?'old':'new';
            }
        });
    }
    /** Keep withdrawn attempts as history once a later same-term enrollment exists. */
    public function scopeWithoutSupersededWithdrawals($query,?string $asOf=null)
    {
        return $query->where(function($current)use($asOf){
            $current->where('tb_gep_enrollment.enrollment_status','!=','withdrawn')->orWhereNotExists(function($later)use($asOf){
                $later->selectRaw('1')->from('tb_gep_enrollment as later_enrollment')
                    ->whereColumn('later_enrollment.gep_student_id','tb_gep_enrollment.gep_student_id')
                    ->whereColumn('later_enrollment.term_assignment_id','tb_gep_enrollment.term_assignment_id')
                    ->whereNull('later_enrollment.deleted_at')
                    ->where(function($newer){
                        $newer->whereColumn('later_enrollment.enrolled_on','>','tb_gep_enrollment.enrolled_on')
                            ->orWhere(function($same){$same->whereColumn('later_enrollment.enrolled_on','tb_gep_enrollment.enrolled_on')->whereColumn('later_enrollment.id','>','tb_gep_enrollment.id');})
                            ->orWhere(function($undated){$undated->whereNull('tb_gep_enrollment.enrolled_on')->whereColumn('later_enrollment.id','>','tb_gep_enrollment.id');});
                    });
                if($asOf)$later->whereNotNull('later_enrollment.enrolled_on')->whereDate('later_enrollment.enrolled_on','<=',$asOf);
            });
        });
    }

    /** A reimport can replace an enrollment while its approved withdrawal survives in history. */
    public function scopeWithoutRecordedWithdrawalDuplicates($query)
    {
        return $query->whereNotExists(function ($recorded) {
            $recorded->selectRaw('1')->from('tb_gep_enrollment as withdrawal_original')
                ->join('tb_gep_enrollment_history as recorded_withdrawal', 'recorded_withdrawal.enrollment_id', '=', 'withdrawal_original.id')
                ->whereNotNull('withdrawal_original.deleted_at')
                ->where('withdrawal_original.enrollment_status', 'withdrawn')
                ->where('tb_gep_enrollment.enrollment_status', 'withdrawn')
                ->whereColumn('withdrawal_original.id', '!=', 'tb_gep_enrollment.id')
                ->where('recorded_withdrawal.action', 'withdrawn')
                ->where('recorded_withdrawal.after_values->enrollment_status', 'withdrawn')
                ->whereNotNull('recorded_withdrawal.after_values->withdrawn_on')
                ->where('recorded_withdrawal.after_values->withdrawn_on', '!=', '')
                ->whereNull('tb_gep_enrollment.withdrawn_on')
                ->whereRaw("TRIM(COALESCE(tb_gep_enrollment.withdrawal_reason, '')) = ''")
                ->whereRaw("TRIM(COALESCE(tb_gep_enrollment.withdrawal_notes, '')) = ''")
                ->whereColumn('withdrawal_original.enrolled_on', 'tb_gep_enrollment.enrolled_on');
            foreach (['gep_student_id', 'term_assignment_id', 'campus_id', 'level_id', 'class_id', 'class_type_id', 'group_id'] as $field) {
                // Null-safe placement equality, for optional class/type/group fields.
                foreach (['withdrawal_original.'.$field, 'recorded_withdrawal.after_values->'.$field] as $source) {
                    $recorded->where(fn ($same) => $same->whereColumn($source, 'tb_gep_enrollment.'.$field)
                        ->orWhere(fn ($nulls) => $nulls->whereNull($source)->whereNull('tb_gep_enrollment.'.$field)));
                }
            }
        });
    }

    public function gepStudent(){return $this->belongsTo(GepStudent::class);}
    public function termAssignment(){return $this->belongsTo(GepTermAssignment::class);}
    public function campus(){return $this->belongsTo(SchoolInfo::class);}
    public function level(){return $this->belongsTo(GepLevel::class);}
    public function classType(){return $this->belongsTo(GepClassType::class);}
    public function schoolClass(){return $this->belongsTo(GepClass::class,'class_id');}
    public function group(){return $this->belongsTo(GepGroup::class);}
}
