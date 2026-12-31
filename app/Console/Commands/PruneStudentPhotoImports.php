<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Storage};

class PruneStudentPhotoImports extends Command
{
    protected $signature = 'student-photos:prune-imports {--preview : Read-only review of expired temporary source files and recoverable bytes}';
    protected $description = 'Remove expired private bulk photo upload sources; retain import history and saved student photos.';

    public function handle(): int
    {
        if ($this->option('preview')) return $this->preview();
        $count=0;
        DB::table('student_photo_batches')->where('expires_at','<',now())->orderBy('id')->chunkById(100,function ($batches) use (&$count) {
            foreach ($batches as $batch) DB::transaction(function () use ($batch,&$count) {
                DB::table('student_photo_batches')->where('id',$batch->id)->lockForUpdate()->first();
                foreach (DB::table('student_photo_rows')->where('batch_id',$batch->id)->whereNotNull('source_path')->get() as $row) {
                    if (!str_starts_with($row->source_path,'student-photo-imports/'.$batch->id.'/')) continue;
                    if (Storage::disk('local')->delete($row->source_path)) {
                        DB::table('student_photo_rows')->where('id',$row->id)->update(['source_path'=>null]); $count++;
                    }
                }
            });
        });
        $this->info('Removed '.$count.' expired preview files. Saved student photos and history were preserved.');
        return self::SUCCESS;
    }

    private function preview(): int
    {
        $this->line('READ-ONLY: expired private import previews only. No removals, database changes or IDrive requests.');
        try {
            $root=realpath(Storage::disk('local')->path(''));
            $public=realpath(Storage::disk('public')->path(''));
            if(!$root || !$public || $root===$public)throw new \RuntimeException;
            $files=[];$missing=0;$blocked=0;$rows=0;$batches=0;$bytes=0;
            DB::table('student_photo_batches')->where('expires_at','<',now())->orderBy('id')->chunkById(100,function($expired)use($root,&$files,&$missing,&$blocked,&$rows,&$batches,&$bytes){
                foreach($expired as $batch){
                    $batches++;
                    foreach(DB::table('student_photo_rows')->where('batch_id',$batch->id)->whereNotNull('source_path')->get(['source_path']) as $row){
                        $rows++;$path=$row->source_path;
                        if(isset($files[$path]))continue;
                        $files[$path]=true;
                        try{
                            if(!str_starts_with($path,'student-photo-imports/'.$batch->id.'/') || preg_match('/[\\\\:\x00-\x1f\x7f]/',$path))throw new \RuntimeException;
                            $absolute=$root;
                            foreach(explode('/',$path) as $part){
                                if(in_array($part,['','.','..'],true))throw new \RuntimeException;
                                $absolute.=DIRECTORY_SEPARATOR.$part;
                                if(is_link($absolute))throw new \RuntimeException;
                            }
                            if(!file_exists($absolute)){$missing++;continue;}
                            if(!is_file($absolute)||!is_readable($absolute))throw new \RuntimeException;
                            $size=filesize($absolute);if($size===false)throw new \RuntimeException;
                            $bytes+=$size;
                        }catch(\Throwable){$blocked++;}
                    }
                }
            });
            $this->table(['Review','Count'],[
                ['Expired batches',$batches],['Rows retaining temporary source paths',$rows],
                ['Distinct source paths',count($files)],['Existing candidate files',count($files)-$missing-$blocked],
                ['Already missing files',$missing],['Paths needing review',$blocked],
                ['Candidate bytes',$bytes],['Candidate MiB',number_format($bytes/1048576,2)],
            ]);
            $this->line('Active previews, saved public student photos, retained historical photos and IDrive objects are outside this review. Untracked files in the import folder are not included.');
            $this->line('Preview only. Send this summary for review before running cleanup without --preview.');
            return $blocked?self::FAILURE:self::SUCCESS;
        }catch(\Throwable){
            $this->error('Preview incomplete. Check import tables and local/public storage roots. No files changed.');return self::FAILURE;
        }
    }
}
