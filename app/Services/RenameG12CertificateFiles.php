<?php

namespace App\Services;

use App\Models\G12ExamFile;
use App\Support\G12CertificateFilename;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Support\Str;
use RuntimeException;

class RenameG12CertificateFiles
{
    private function plan($records): array
    {
        $disk=Storage::disk('local');$changes=[];$blockers=[];$unchanged=0;$targets=[];$sources=[];
        $root=realpath($disk->path('g12_national_exam_documents'));
        foreach($records as $file){
            $candidate=$file->record;
            if(!$candidate||!in_array($file->kind,array_keys(G12CertificateFilename::SUFFIXES),true)){$blockers[]='Document '.$file->id.': missing candidate or unsupported kind.';continue;}
            $filename=G12CertificateFilename::make($candidate,$file->kind,$file->mime==='application/pdf'?'pdf':'webp');
            $mapping=[];
            foreach(['path','thumbnail_path'] as $column){
                $old=$file->$column;if(!$old)continue;
                $resolved=realpath($disk->path($old));
                $parent=realpath(dirname($disk->path($old)));
                if(!$root||!$parent||is_link($disk->path($old))
                    ||!str_starts_with($old,'g12_national_exam_documents/')||str_contains($old,'..')||str_contains($old,'\\')
                    ||!str_starts_with($parent,$root.DIRECTORY_SEPARATOR)){
                    $blockers[]='Document '.$file->id.': missing or unsafe '.$column.'.';continue;
                }
                $source='local';
                if($resolved&&is_file($resolved)&&str_starts_with($resolved,$root.DIRECTORY_SEPARATOR)){
                    $digest=app(IdriveUploadSync::class)->describe(['key'=>'private/'.$old,'absolute'=>$resolved]);
                }elseif(!file_exists($disk->path($old))){
                    $bytes=app(G12ExamDocumentReader::class)->verifiedCloudBytes($file,$column==='thumbnail_path');
                    if($bytes===null){$blockers[]='Document '.$file->id.': local '.$column.' absent and cloud copy not verified.';continue;}
                    $digest=['size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];$source='idrive';unset($bytes);
                }else{$blockers[]='Document '.$file->id.': unsupported '.$column.'.';continue;}
                if($digest['size']!==($column==='path'?$file->size:$file->thumbnail_size)
                    ||($column==='path'&&$digest['sha256']!==$file->sha256)){
                    $blockers[]='Document '.$file->id.': bytes differ from '.$column.' metadata.';continue;
                }
                $new=dirname($old).'/'.($column==='path'?$filename:pathinfo($filename,PATHINFO_FILENAME).'_thumbnail.webp');
                if(mb_strlen($new)>255){$blockers[]='Document '.$file->id.': target path exceeds database limit.';continue;}
                if($new===$old)continue;
                if($disk->exists($new)||isset($targets[$new])||isset($sources[$old])){
                    $blockers[]='Document '.$file->id.': filename conflict or shared source: '.$new;continue;
                }
                $targets[$new]=true;$sources[$old]=true;
                if(G12ExamFile::where('id','!=',$file->id)->where(fn($q)=>$q->where('path',$old)->orWhere('thumbnail_path',$old))->exists()){
                    $blockers[]='Document '.$file->id.': source is shared by another document.';continue;
                }
                $mapping[$column]=['old'=>$old,'new'=>$new,'sha256'=>$digest['sha256'],'bytes'=>$digest['size'],'source'=>$source];
            }
            if(!$mapping){$unchanged++;continue;}
            $changes[]=['id'=>$file->id,'student'=>$candidate->name_en,'student_id'=>$candidate->student_code,
                'kind'=>$file->kind,'files'=>$mapping,'before'=>$file->getRawOriginal()];
        }
        return compact('changes','blockers','unchanged');
    }

    public function run(bool $apply=false,?int $actor=null,?int $expected=null,?string $year=null): array
    {
        $query=fn()=>G12ExamFile::with('record')->whereIn('kind',array_keys(G12CertificateFilename::SUFFIXES))->when($year,fn($q)=>$q->whereHas('record',fn($c)=>$c->where('academic_year',$year)))->orderBy('id');
        if(!$apply)return $this->plan($query()->get());
        $disk=Storage::disk('local');$copied=[];$backup=null;
        try{
            $result=DB::transaction(function()use($query,$disk,$actor,$expected,&$copied,&$backup){
                $records=$query()->lockForUpdate()->get();$plan=$this->plan($records);
                if($plan['blockers'])throw new RuntimeException('Rename blocked: '.implode('; ',$plan['blockers']));
                if(!$actor)throw new RuntimeException('Specify the responsible staff login email with --by.');
                if($expected!==count($plan['changes']))throw new RuntimeException('Document count differs from --expect-count. Run the preview again.');
                if(!$plan['changes'])return $plan+['backup'=>null,'retained_sources'=>[]];
                if(DB::getDriverName()==='mysql')foreach(Schema::getTables() as $table){
                    if($table['name']==='tb_g12_exam_file'&&strtolower($table['engine']??'')!=='innodb')throw new RuntimeException('Certificate file table must use InnoDB.');
                }
                $bytes=collect($plan['changes'])->sum(fn($change)=>array_sum(array_column($change['files'],'bytes')));
                $free=disk_free_space($disk->path(''));
                if($free!==false&&$free<$bytes+20*1024*1024)throw new RuntimeException('Not enough free disk space to prepare verified copies safely.');
                $backup='g12-certificate-renames/'.now()->format('Ymd-His').'-'.Str::uuid().'.json';
                $snapshot=['operation'=>'rename_g12_certificate_files','state'=>'prepared','database'=>DB::connection()->getDatabaseName(),
                    'actor_id'=>$actor,'prepared_at'=>now()->toIso8601String(),'changes'=>$plan['changes'],
                    'recovery'=>'Each old/new path refers to identical bytes verified by SHA-256. Restore before.path and before.thumbnail_path only after restoring their corresponding files. Original upload metadata is preserved.'];
                if(!$disk->put($backup,json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),'private'))throw new RuntimeException('Cannot write private recovery mapping. Nothing renamed.');
                foreach($plan['changes'] as $change){
                    $updates=[];
                    $record=$records->firstWhere('id',$change['id']);
                    foreach($change['files'] as $column=>$file){
                        if($disk->exists($file['new']))throw new RuntimeException('A target appeared after preview. Nothing committed.');
                        // Keep the old file until every new copy and database reference commits.
                        $copied[]=$file;
                        if($file['source']==='idrive'){
                            $bytes=app(G12ExamDocumentReader::class)->verifiedCloudBytes($record,$column==='thumbnail_path');
                            if($bytes===null||strlen($bytes)!==$file['bytes']||hash('sha256',$bytes)!==$file['sha256'])throw new RuntimeException('Cloud source changed or unavailable. Nothing committed.');
                            if(!$disk->put($file['new'],$bytes,'private'))throw new RuntimeException('Cannot prepare cloud certificate copy.');
                            unset($bytes);
                        }else{
                            if(hash_file('sha256',$disk->path($file['old']))!==$file['sha256']||!$disk->copy($file['old'],$file['new']))throw new RuntimeException('Local source changed or unavailable. Nothing committed.');
                        }
                        if(hash_file('sha256',$disk->path($file['new']))!==$file['sha256'])throw new RuntimeException('Could not prepare a verified certificate copy. Nothing committed.');
                        if(config('g12_exam_storage.cloud_serve')){
                            // Verify the new object BEFORE changing its database mapping. Old cloud objects are retained.
                            try{
                                $sync=app(IdriveUploadSync::class);$source=['key'=>'private/'.$file['new'],'absolute'=>$disk->path($file['new'])];
                                $sync->copy($sync->scope(),$source,['size'=>$file['bytes'],'sha256'=>$file['sha256']]);
                            }catch(\Throwable){throw new RuntimeException('Renamed cloud copy could not be verified. Database paths unchanged; retry after checking IDrive.');}
                        }
                        $updates[$column]=$file['new'];
                    }
                    $record->forceFill($updates)->save();
                    foreach($updates as $column=>$path)if($record->fresh()->$column!==$path)throw new RuntimeException('Database path verification failed. Nothing committed.');
                }
                return $plan+['backup'=>$backup];
            });
        }catch(\Throwable $error){
            // The database transaction rolled back; all original files still exist.
            foreach($copied as $file)if($disk->exists($file['new']))$disk->delete($file['new']);
            throw $error;
        }
        // Only remove the obsolete names after the database transaction commits.
        $retained=[];
        foreach($copied as $file){
            try{
                if(!$disk->exists($file['old']))continue; // Cloud-only source; nothing local to remove.
                if(G12ExamFile::where('path',$file['old'])->orWhere('thumbnail_path',$file['old'])->exists()){$retained[]=$file['old'];continue;}
                if(!$disk->exists($file['new'])||hash_file('sha256',$disk->path($file['new']))!==$file['sha256']
                    ||hash_file('sha256',$disk->path($file['old']))!==$file['sha256']||!$disk->delete($file['old']))$retained[]=$file['old'];
            }catch(\Throwable){$retained[]=$file['old'];}
        }
        if($backup){
            // A prepared mapping remains usable even if recording completion fails.
            try{$snapshot=json_decode($disk->get($backup),true,512,JSON_THROW_ON_ERROR);$snapshot['state']='committed';$snapshot['completed_at']=now()->toIso8601String();$snapshot['retained_sources']=$retained;
                $disk->put($backup,json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),'private');
            }catch(\Throwable){}
        }
        return $result+['retained_sources'=>$retained];
    }
}
