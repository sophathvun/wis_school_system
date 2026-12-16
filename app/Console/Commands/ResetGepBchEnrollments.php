<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ResetGepBchEnrollments as Reset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ResetGepBchEnrollments extends Command
{
    protected $signature='gep:reset-bch-enrollments {--apply : Archive BCH enrollments across all terms for reimport} {--by= : Responsible staff login email} {--expect-count= : Enrollment count shown in the reviewed preview} {--clear-paid-attendance : Include paid enrollments and remove their linked attendance after backup}';
    protected $description='Preview or archive only BCH GEP enrollments; preserve student identities, history and other campuses';

    public function handle(): int
    {
        try{
            $apply=(bool)$this->option('apply');$actor=null;$expected=null;
            if($apply){
                if(blank($this->option('by')))throw new \RuntimeException('Specify --by with the responsible staff login email. Nothing changed.');
                $users=User::where('email',$this->option('by'))->get();
                if($users->count()!==1)throw new \RuntimeException('Responsible staff login was not found uniquely. Nothing changed.');
                if(!preg_match('/^\d+$/',(string)$this->option('expect-count')))throw new \RuntimeException('Specify --expect-count from the reviewed preview. Nothing changed.');
                $actor=$users->first()->id;$expected=(int)$this->option('expect-count');
            }
            $clearPaidAttendance=(bool)$this->option('clear-paid-attendance');
            $result=app(Reset::class)->run($apply,$actor,$expected,$clearPaidAttendance);
            $this->line('Current database: '.$result['database']);
            $this->line('Campus: BCH — all terms. Enrollments: '.$result['count']);
            $this->table(['Term assignment','Academic year','Term','Enrollments'],array_map(fn($term)=>array_values($term),$result['terms']));
            $this->table(['Payment status','Enrollments'],collect($result['payments'])->map(fn($count,$status)=>[$status,$count])->values()->all());
            $this->table(['Related table','Column','Rows'],array_map(fn($link)=>array_values($link),$result['links']));
            foreach($result['blockers'] as $blocker)$this->warn('BLOCKER: '.$blocker);
            if($clearPaidAttendance)$this->warn('Reset includes paid enrollments. Linked attendance will be backed up and removed; payment status will not carry over to the new import.');
            if(!$apply)$this->info('Preview only. No data changed. Student identities and history will be preserved.');
            elseif(!$result['count'])$this->info('No BCH enrollments remain to archive. No data changed.');
            else{$this->info('BCH enrollments archived. You can now import the corrected BCH enrollments.');$this->line('Private recovery backup: '.Storage::disk('local')->path($result['backup']));}
            return self::SUCCESS;
        }catch(\Throwable $error){$this->error($error->getMessage());$this->warn('Database changes were not committed.');return self::FAILURE;}
    }
}
