<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\GepDuplicateWithdrawalCleanup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class RemoveGepDuplicateWithdrawal extends Command
{
    protected $signature='gep:remove-duplicate-withdrawal {duplicate : Blank duplicate enrollment ID} {--keep= : Genuine dated withdrawal enrollment ID} {--student= : Expected student identifier} {--apply : Commit the reviewed cleanup} {--by= : Responsible staff login email}';
    protected $description='Preview or remove a blank duplicate withdrawal and retain its genuine dated enrollment';

    public function handle(): int
    {
        try {
            foreach ([$this->argument('duplicate'),$this->option('keep')] as $id) if (!preg_match('/^[1-9][0-9]*$/',(string)$id)) throw new \RuntimeException('Specify valid duplicate and --keep enrollment IDs.');
            if (blank($this->option('student'))) throw new \RuntimeException('Specify --student with the expected student identifier.');
            $apply=(bool)$this->option('apply');$actor=null;
            if ($apply) {
                if (blank($this->option('by'))) throw new \RuntimeException('Specify --by with the responsible staff login email.');
                $actor=User::where('email',$this->option('by'))->where('status',1)->sole();
            }
            $result=app(GepDuplicateWithdrawalCleanup::class)->run((int)$this->argument('duplicate'),(int)$this->option('keep'),(string)$this->option('student'),$apply,$actor);
            $this->table(['Student','Remove duplicate','Keep genuine','Campus','Year / Term','Withdrawn','Restore genuine'],[[$result['student'],$result['duplicate'],$result['keep'],$result['campus'],$result['term'],$result['withdrawn_on'],$result['restore']?'Yes':'No']]);
            $this->line('Withdrawal reason: '.$result['reason']);
            if (!$apply) $this->info('Preview only. No records changed.');
            else { $this->info('Duplicate removed from current enrollments. Genuine withdrawal retained. Student identity and withdrawal history preserved.');$this->line('Private recovery backup: '.Storage::disk('local')->path($result['backup'])); }
            return self::SUCCESS;
        } catch (\Throwable $error) { $this->error($error->getMessage());$this->warn('No database changes committed.');return self::FAILURE; }
    }
}
