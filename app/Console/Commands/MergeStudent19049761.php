<?php
namespace App\Console\Commands;

use App\Models\User;
use App\Services\MergeStudent19049761 as Merge;
use Illuminate\Console\Command;

class MergeStudent19049761 extends Command
{
    protected $signature='students:merge-19049761-into-2423321 {--apply : Apply the reviewed merge} {--by= : Responsible staff login email}';
    protected $description='Preview or merge the reviewed duplicate 19049761 into 2423321, keeping DOB 05-Feb-2015';
    public function handle(): int
    {
        try{
            $actor=null;
            if($this->option('apply')){
                if(blank($this->option('by')))throw new \RuntimeException('Specify --by with the responsible staff login email. Nothing changed.');
                $users=User::where('email',$this->option('by'))->get();
                if($users->count()!==1)throw new \RuntimeException('Responsible staff login was not found uniquely. Nothing changed.');
                $actor=$users->first()->id;
            }
            $result=app(Merge::class)->run((bool)$this->option('apply'),$actor);
            if($result['already_done']){$this->info('Duplicate profile is absent; no merge was performed. Run students:check-merge to verify the current records.');return self::SUCCESS;}
            $this->line('Current database: '.$result['schema']);
            $this->table(['Table','Column','From','To','Rows'],array_map(fn($p)=>[$p['table'],$p['column'],$p['from'],$p['to'],$p['count']],$result['rows']));
            $this->line('Keep Student ID 2423321 and date of birth 05-Feb-2015. Preserve all distinct family links, exam dates of birth, certificates, exam history and uploaded files.');
            $this->line('Relink grade-skipping requests and their live student identity; retain original approval snapshots and decisions.');
            if(!$this->option('apply'))$this->info('Preview only. No data changed. Apply with --apply --by="your-staff-login-email".');
            else{$this->info('Merge committed. Duplicate profile archived and removed.');$this->line('Private recovery backup: '.\Illuminate\Support\Facades\Storage::disk('local')->path($result['backup']));}
            return self::SUCCESS;
        }catch(\Throwable $e){$this->error($e->getMessage());$this->warn('Database changes were not committed.');return self::FAILURE;}
    }
}
