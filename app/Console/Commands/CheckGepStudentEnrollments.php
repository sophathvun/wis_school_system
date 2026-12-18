<?php
namespace App\Console\Commands;

use App\Models\GepEnrollment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckGepStudentEnrollments extends Command
{
    protected $signature='gep:check-student-enrollments {student : GEP Student ID}';
    protected $description='Read-only inspection of GEP term enrollments, payment status and re-entry links';
    public function handle(): int
    {
        $records=GepEnrollment::whereHas('gepStudent',fn($q)=>$q->where('student_identifier',$this->argument('student')))
            ->with(['termAssignment.academicYear','termAssignment.term','campus'])->orderBy('term_assignment_id')->orderBy('enrolled_on')->orderBy('id')->get();
        if($records->isEmpty()){$this->error('No enrollments found for this GEP Student ID.');return self::FAILURE;}
        $current=GepEnrollment::withoutSupersededWithdrawals()->whereIn('id',$records->pluck('id'))->pluck('id')->flip();
        $this->table(['Record','Year / Term','Campus','Status','Enrolled','Withdrawn','Payment','List role'],$records->map(fn($r)=>[
            $r->id,$r->termAssignment?->academicYear?->academic_year.' / '.$r->termAssignment?->term?->term_name,
            $r->campus?->campus_name_en,$r->enrollment_status,$r->enrolled_on?->toDateString(),$r->withdrawn_on?->toDateString(),$r->payment_status??'Not recorded',$current->has($r->id)?'Current':'Historical withdrawal',
        ])->all());
        foreach(DB::table('tb_gep_enrollment_history')->whereIn('enrollment_id',$records->pluck('id'))->where('action','reentered')->get() as $event){
            $after=json_decode($event->after_values,true)??[];
            $this->line('Re-entry link: '.($after['source_enrollment_id']??'unknown').' -> '.$event->enrollment_id);
        }
        $withdrawals=DB::table('tb_gep_enrollment_history')->whereIn('enrollment_id',$records->pluck('id'))->where('action','withdrawn')->orderBy('enrollment_id')->orderBy('id')->get();
        if($withdrawals->isNotEmpty()){
            $this->line('Withdrawal history (separate from the enrollment records above):');
            $this->table(['History ID','Enrollment ID','Term assignment ID','Campus ID','Withdrawn','Requested by','Reason'],$withdrawals->map(function($event){
                $after=json_decode($event->after_values,true)??[];
                return [$event->id,$event->enrollment_id,$after['term_assignment_id']??'', $after['campus_id']??'',
                    $after['withdrawn_on']??'', $after['requested_by']??'', $after['withdrawal_reason']??''];
            })->all());
        }
        $this->info('Read only. No enrollments, payments or history were changed.');return self::SUCCESS;
    }
}
