<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\{StudentSupportAppointment,User};
use App\Services\StudentSupport;
use App\Support\{StudentSupportPermissions as Access,ProgramWorkspace};

class StudentSupportReminders extends Command
{
    protected $signature='student-support:reminders';
    protected $description='Prepare private in-app reminders for upcoming student support appointments';
    public function handle(): int
    {
        $count=0;
        StudentSupportAppointment::whereIn('status',StudentSupport::ACTIVE)->where('reminder_at','<=',now())->where('ends_at','>=',now())->whereNull('reminded_at')->chunkById(100,function($rows)use(&$count){
            foreach($rows as $row)DB::transaction(function()use($row,&$count){
                $a=StudentSupportAppointment::whereKey($row->id)->lockForUpdate()->first();if(!$a||$a->reminded_at||!in_array($a->status,StudentSupport::ACTIVE,true))return;
                foreach($a->staff_ids as $id){$user=User::find($id);if(!$user||!$user->status||!Access::allows($user,'appointments',(int)$a->campus_id)||!isset(ProgramWorkspace::available($user)[$a->program]))continue;
                    DB::table('student_support_reminders')->insertOrIgnore(['appointment_id'=>$a->id,'user_id'=>$id,'starts_at'=>$a->starts_at,'created_at'=>now(),'updated_at'=>now()]);$count++;
                }
                $a->update(['reminded_at'=>now()]);
            });
        });
        $this->info("Prepared {$count} private staff reminders.");return self::SUCCESS;
    }
}
