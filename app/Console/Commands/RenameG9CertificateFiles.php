<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RenameG9CertificateFiles as Renamer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache,Storage};

class RenameG9CertificateFiles extends Command
{
    protected $signature='g9:rename-certificate-files {--apply : Rename the reviewed files and update database paths} {--by= : Responsible staff login email} {--expect-count= : Document count from preview} {--academic-year= : Optional academic year database ID}';
    protected $description='Preview or safely rename G9 certificate masters and thumbnails to student filenames';

    public function handle(): int
    {
        $lock=Cache::store('file')->lock('g9-certificate-file-renames',3600);
        if(!$lock->get()){$this->error('Another certificate rename is running.');return self::FAILURE;}
        try{
            $apply=(bool)$this->option('apply');$actor=null;$expected=null;$year=null;
            if($this->option('academic-year')!==null){
                if(!ctype_digit((string)$this->option('academic-year'))||(int)$this->option('academic-year')<1)throw new \RuntimeException('Use a valid --academic-year database ID.');
                $year=(int)$this->option('academic-year');
            }
            if($apply){
                if(blank($this->option('by')))throw new \RuntimeException('Specify --by with the responsible staff login email.');
                $user=User::where('email',$this->option('by'))->sole();
                if(!$user->status)throw new \RuntimeException('The responsible user must be active.');
                if(!ctype_digit((string)$this->option('expect-count')))throw new \RuntimeException('Specify --expect-count from the preview.');
                $actor=$user->id;$expected=(int)$this->option('expect-count');
            }
            $result=app(Renamer::class)->run($apply,$actor,$expected,$year);
            $this->line('Documents to rename: '.count($result['changes']).'. Already named: '.$result['unchanged']);
            $rows=[];foreach(array_slice($result['changes'],0,50) as $change)foreach($change['files'] as $file)$rows[]=[$change['id'],$file['old'],$file['new']];
            $this->table(['Document','Old path','New path (same folder)'],$rows);
            foreach($result['blockers'] as $blocker)$this->warn('BLOCKER: '.$blocker);
            if(!$apply)$this->info('Preview only. Showing up to 50 documents. No certificate or database paths changed.');
            else{
                $this->info('Rename committed. Certificate contents, document history and permissions are preserved.');
                if($result['backup'])$this->line('Private recovery mapping: '.Storage::disk('local')->path($result['backup']));
                foreach($result['retained_sources'] as $path)$this->warn('Old filename retained for review: '.$path);
            }
            return $result['blockers']?self::FAILURE:self::SUCCESS;
        }catch(\Throwable $error){$this->error($error->getMessage());$this->warn('Rename did not commit. Original files and database paths were preserved.');return self::FAILURE;}
        finally{$lock->release();}
    }
}
