<?php

namespace App\Console\Commands;

use App\Models\G12ExamFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class InventoryG12LocalDocuments extends Command
{
    protected $signature = 'g12-exams:inventory-local-documents';
    protected $description = 'Read-only inventory of remaining G12 local document copies, including missing and untracked files';

    public function handle(): int
    {
        $this->line('READ-ONLY local inventory. No cloud requests, moves, deletions or database changes.');
        try {
            $root=rtrim(Storage::disk('local')->path(''),'/\\');
            if(!is_dir($root)||is_link($root))throw new \RuntimeException;
            $resolve=static function(string $path)use($root): string {
                if(!str_starts_with($path,'g12_national_exam_documents/')||preg_match('/[\\\\:\x00-\x1f\x7f]/',$path))throw new \RuntimeException;
                $absolute=$root;
                foreach(explode('/',$path) as $part){
                    if(in_array($part,['','.','..'],true))throw new \RuntimeException;
                    $absolute.=DIRECTORY_SEPARATOR.$part;
                    if(is_link($absolute))throw new \RuntimeException;
                }
                return $absolute;
            };
            $paths=[];$records=0;$missing=0;$unsafe=0;$existing=0;$bytes=0;$rows=[];$shared=0;
            foreach(G12ExamFile::where('kind','!=','portrait')->orderBy('id')->lazyById(100) as $file){
                $records++;
                foreach(['master'=>$file->path,'thumbnail'=>$file->thumbnail_path] as $role=>$path){
                    if($role==='thumbnail'&&!$path)continue;
                    if(isset($paths[$path])){$shared++;continue;}
                    $paths[$path]=true;
                    try{
                        $absolute=$resolve((string)$path);
                        if(!file_exists($absolute)){$missing++;continue;}
                        if(!is_file($absolute)||!is_readable($absolute))throw new \RuntimeException;
                        $size=filesize($absolute);if($size===false)throw new \RuntimeException;
                        $existing++;$bytes+=$size;
                        if(count($rows)<25)$rows[]=[$file->id,$role,'private/'.$path,$size];
                    }catch(\Throwable){$unsafe++;}
                }
            }
            $untracked=0;$untrackedBytes=0;$directory=$root.DIRECTORY_SEPARATOR.'g12_national_exam_documents';
            if(is_link($directory))throw new \RuntimeException;
            if(file_exists($directory)&&!is_dir($directory))throw new \RuntimeException;
            if(is_dir($directory)){
                $walk=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory,\FilesystemIterator::SKIP_DOTS));
                foreach($walk as $entry){
                    if($entry->isLink()){$unsafe++;continue;}
                    if(!$entry->isFile()){$unsafe++;continue;}
                    $relative=str_replace('\\','/',substr($entry->getPathname(),strlen($root)+1));
                    $resolve($relative);
                    if(!isset($paths[$relative])){$untracked++;$untrackedBytes+=$entry->getSize();}
                }
            }
            $this->table(['Measure','Count'],[
                ['Document records',$records],['Distinct tracked paths',count($paths)],['Existing tracked local files',$existing],
                ['Already absent tracked paths',$missing],['Shared tracked references',$shared],['Unsafe/unreadable entries',$unsafe],
                ['Existing tracked bytes',$bytes],['Existing tracked MiB',number_format($bytes/1048576,2)],
                ['Untracked physical files (may include portraits)',$untracked],['Untracked MiB',number_format($untrackedBytes/1048576,2)],
            ]);
            if($rows)$this->table(['File ID','Copy','First 25 existing tracked paths','Bytes'],$rows);
            $this->line('Inventory is not a deletion plan. No cloud contents or external references were verified. Keep existing tracked, shared, untracked and portrait files.');
            return $unsafe?self::FAILURE:self::SUCCESS;
        }catch(\Throwable){
            $this->error('Inventory incomplete. Check local paths, links, permissions and document tables. No files changed.');
            return self::FAILURE;
        }
    }
}
