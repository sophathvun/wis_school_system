<?php

use App\Services\IdriveUploadSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};

beforeEach(function(){
    Storage::fake('local');Storage::fake('public');Storage::fake('idrive_documents');
    config(['filesystems.disks.idrive_documents.key'=>'test','filesystems.disks.idrive_documents.secret'=>'test',
        'filesystems.disks.idrive_documents.region'=>'test','filesystems.disks.idrive_documents.bucket'=>'test','filesystems.disks.idrive_documents.endpoint'=>'https://example.test']);
    Schema::create('tb_g9_exam_certificate_file',function(Blueprint $t){
        $t->id();$t->string('path');$t->string('thumbnail_path')->nullable();$t->string('kind')->default('provisional');$t->unsignedInteger('size')->nullable();$t->string('sha256')->nullable();$t->timestamps();
    });
    Schema::create('tb_g9_exam_candidate',function(Blueprint $t){$t->id();$t->string('photo_path')->nullable();});
    (require database_path('migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
});

it('inventories G9 missing shared and untracked files and reports receipts without reading cloud contents',function(){
    $path='g9_national_exam_documents/example/master.webp';$thumb='g9_national_exam_documents/example/thumb.webp';
    Storage::disk('local')->put($path,'master');
    Storage::disk('local')->put('g9_national_exam_documents/untracked.pdf','other');
    DB::table('tb_g9_exam_certificate_file')->insert([
        ['path'=>$path,'thumbnail_path'=>$thumb],['path'=>$path,'thumbnail_path'=>null],
    ]);
    $key='private/'.$path;
    DB::table('idrive_upload_receipts')->insert(['scope'=>app(IdriveUploadSync::class)->scope(),
        'path_hash'=>hash('sha256',$key),'object_key'=>$key,'size'=>6,'sha256'=>hash('sha256','master'),'verified_at'=>now()]);
    $before=DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g9-exams:inventory-local-documents')->expectsTable(['Measure','Count'],[
        ['Document records',2],['Distinct tracked paths',2],['Existing tracked local files',1],['Already absent tracked paths',1],
        ['Shared tracked references',1],['Unsafe/unreadable entries',0],['Existing tracked bytes',6],['Existing tracked MiB','0.00'],
        ['Receipt and same size (existing tracked files)',1],['Missing receipt or size differs',0],['Untracked physical files',1],['Untracked MiB','0.00'],
    ])->expectsOutputToContain('G9 document viewing and JPG downloads still require local files.')->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before)
        ->and(Storage::disk('local')->get($path))->toBe('master');
    Storage::disk('local')->assertMissing($thumb);
    Storage::disk('local')->assertExists('g9_national_exam_documents/untracked.pdf');
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
});

it('flags unsafe G9 paths and prevents an inventory from being reported as complete',function(){
    DB::table('tb_g9_exam_certificate_file')->insert(['path'=>'g9_national_exam_documents/../outside']);
    $this->artisan('g9-exams:inventory-local-documents')->assertFailed();
});

function g9AuditFixture(int $id, string $bytes = 'optimized'): string
{
    $path='g9_national_exam_documents/example/'.$id.'.webp';
    Storage::disk('local')->put($path,$bytes);
    Storage::disk('idrive_documents')->put('private/'.$path,$bytes);
    DB::table('tb_g9_exam_certificate_file')->insert(['id'=>$id,'path'=>$path,'size'=>strlen($bytes),'sha256'=>hash('sha256','original upload'),'created_at'=>now(),'updated_at'=>now()]);
    $key='private/'.$path;
    DB::table('idrive_upload_receipts')->insert(['scope'=>app(IdriveUploadSync::class)->scope(),
        'path_hash'=>hash('sha256',$key),'object_key'=>$key,'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'verified_at'=>now()]);
    return $path;
}

it('audits optimized G9 bytes across automatic bounded batches without changing files or receipts',function(){
    $one=g9AuditFixture(1);g9AuditFixture(2);g9AuditFixture(3);
    $before=DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g9-exams:audit-idrive-files --limit=1 --through-id=2 --remaining --pause=0')
        ->expectsOutputToContain('This run: 2 records; 2 copies; 0 failures.')
        ->expectsOutputToContain('Reached the end of this bounded ID range.')->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before)
        ->and(Storage::disk('local')->get($one))->toBe('optimized')
        ->and(Storage::disk('idrive_documents')->get('private/'.$one))->toBe('optimized');
});

it('stops automatic G9 auditing at the failed batch and prints the retry cursor',function(){
    g9AuditFixture(1);$two=g9AuditFixture(2);g9AuditFixture(3);
    Storage::disk('idrive_documents')->put('private/'.$two,'corrupted');
    $this->artisan('g9-exams:audit-idrive-files --limit=1 --remaining --pause=0')
        ->expectsOutputToContain('Cloud bytes differ; retain')
        ->expectsOutputToContain('--after-id=1 --through-id=3 --remaining --pause=0')
        ->doesntExpectOutputToContain('Checking file 3 master...')->assertFailed();
    expect(Storage::disk('local')->get($two))->toBe('optimized');
});

it('rejects missing receipts and unsafe paths in a G9 fresh audit',function(){
    g9AuditFixture(1);
    DB::table('idrive_upload_receipts')->delete();
    $this->artisan('g9-exams:audit-idrive-files')->expectsOutputToContain('Cloud matches local; receipt missing or stale; retain')->assertFailed();
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['path'=>'g9_national_exam_documents/../outside']);
    $this->artisan('g9-exams:audit-idrive-files')->expectsOutputToContain('Unsafe document path; retain')->assertFailed();
});

it('distinguishes absent and mismatched cloud bytes when G9 receipts are missing',function(){
    $path=g9AuditFixture(1);DB::table('idrive_upload_receipts')->delete();
    Storage::disk('idrive_documents')->put('private/'.$path,'different');
    $this->artisan('g9-exams:audit-idrive-files')->expectsOutputToContain('Cloud bytes differ; retain')->assertFailed();
    Storage::disk('idrive_documents')->delete('private/'.$path);
    $this->artisan('g9-exams:audit-idrive-files')->expectsOutputToContain('Cloud copy unreadable; retain')->assertFailed();
    expect(DB::table('idrive_upload_receipts')->count())->toBe(0)
        ->and(Storage::disk('local')->get($path))->toBe('optimized');
});

it('rejects invalid G9 audit cursors and batch limits',function(){
    $this->artisan('g9-exams:audit-idrive-files --limit=101')->assertFailed();
    $this->artisan('g9-exams:audit-idrive-files --after-id=3 --through-id=2')->assertFailed();
});

it('still rejects actual record edits during a G9 audit',function(){
    g9AuditFixture(1);
    $real=new IdriveUploadSync();$calls=0;
    $sync=Mockery::mock(IdriveUploadSync::class)->makePartial();
    $sync->shouldReceive('describe')->twice()->andReturnUsing(function($source)use($real,&$calls){
        if (++$calls===2) DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['updated_at'=>'2040-01-01 00:00:00']);
        return $real->describe($source);
    });
    app()->instance(IdriveUploadSync::class,$sync);
    $this->artisan('g9-exams:audit-idrive-files')
        ->expectsOutputToContain('Source, record or receipt changed during audit; retry')->assertFailed();
});

it('verifies G9 thumbnails without a thumbnail size column and detects changed master sizes',function(){
    g9AuditFixture(1);
    $thumb='g9_national_exam_documents/example/thumb.webp';$key='private/'.$thumb;
    Storage::disk('local')->put($thumb,'thumb');Storage::disk('idrive_documents')->put($key,'thumb');
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['thumbnail_path'=>$thumb]);
    DB::table('idrive_upload_receipts')->insert(['scope'=>app(IdriveUploadSync::class)->scope(),
        'path_hash'=>hash('sha256',$key),'object_key'=>$key,'size'=>5,'sha256'=>hash('sha256','thumb'),'verified_at'=>now()]);
    $this->artisan('g9-exams:audit-idrive-files')->expectsOutputToContain('This run: 1 records; 2 copies; 0 failures.')->assertSuccessful();
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['size'=>100]);
    $this->artisan('g9-exams:audit-idrive-files')->expectsOutputToContain('Local size differs from record; retain')->assertFailed();
});

it('previews and then uploads only the selected G9 record copies with verified receipts',function(){
    $one=g9AuditFixture(1);$two=g9AuditFixture(2);
    $thumb='g9_national_exam_documents/example/thumb.webp';
    Storage::disk('local')->put($thumb,'thumb');
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['thumbnail_path'=>$thumb]);
    Storage::disk('idrive_documents')->delete('private/'.$one);
    Storage::disk('idrive_documents')->delete('private/'.$two);
    DB::table('idrive_upload_receipts')->delete();
    $this->artisan('g9-exams:sync-idrive-files --id=1')->expectsOutputToContain('PREVIEW ONLY.')->assertSuccessful();
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    expect(DB::table('idrive_upload_receipts')->count())->toBe(0);
    $this->artisan('g9-exams:sync-idrive-files --id=1 --copy')
        ->expectsOutputToContain('Selected records: 1; copies: 2; failures: 0.')->assertSuccessful();
    expect(Storage::disk('idrive_documents')->get('private/'.$one))->toBe('optimized')
        ->and(Storage::disk('idrive_documents')->get('private/'.$thumb))->toBe('thumb')
        ->and(DB::table('idrive_upload_receipts')->count())->toBe(2)
        ->and(Storage::disk('local')->get($one))->toBe('optimized');
    Storage::disk('idrive_documents')->assertMissing('private/'.$two);
    $this->artisan('g9-exams:audit-idrive-files --through-id=1')->assertSuccessful();
});

it('preserves conflicting unowned G9 cloud bytes and stops before the next selected record',function(){
    $one=g9AuditFixture(1);$two=g9AuditFixture(2);
    DB::table('idrive_upload_receipts')->delete();
    Storage::disk('idrive_documents')->put('private/'.$one,'older unowned');
    Storage::disk('idrive_documents')->delete('private/'.$two);
    $this->artisan('g9-exams:sync-idrive-files --id=1 --id=2 --copy')
        ->expectsOutputToContain('Unowned or modified cloud destination conflicts with upload.')->assertFailed();
    expect(Storage::disk('idrive_documents')->get('private/'.$one))->toBe('older unowned')
        ->and(Storage::disk('local')->get($one))->toBe('optimized')
        ->and(DB::table('idrive_upload_receipts')->count())->toBe(0);
    Storage::disk('idrive_documents')->assertMissing('private/'.$two);
});

it('preflights all selected G9 sources and rejects unsafe paths before uploading',function(){
    $one=g9AuditFixture(1);g9AuditFixture(2);
    DB::table('tb_g9_exam_certificate_file')->where('id',2)->update(['path'=>'g9_national_exam_documents/../outside']);
    Storage::disk('idrive_documents')->delete('private/'.$one);
    $this->artisan('g9-exams:sync-idrive-files --id=1 --id=2 --copy')->assertFailed();
    Storage::disk('idrive_documents')->assertMissing('private/'.$one);
    $this->artisan('g9-exams:sync-idrive-files --copy')->assertFailed();
    $this->artisan('g9-exams:sync-idrive-files --id=999 --copy')->assertFailed();
});

it('serves verified G9 cloud bytes with and without a local copy and falls back on corruption',function(){
    config(['g9_exam_storage.cloud_serve'=>true]);$path=g9AuditFixture(1);
    $reader=app(\App\Services\G9ExamDocumentReader::class);$file=\App\Models\G9ExamCertificateFile::find(1);
    expect($reader->read($file))->toBe(['bytes'=>'optimized','source'=>'idrive']);
    Storage::disk('local')->delete($path);
    expect($reader->read($file))->toBe(['bytes'=>'optimized','source'=>'idrive']);
    Storage::disk('idrive_documents')->put('private/'.$path,'corrupted');
    expect(fn()=>$reader->read($file))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    Storage::disk('local')->put($path,'optimized');
    expect($reader->read($file))->toBe(['bytes'=>'optimized','source'=>'local']);
});

it('rejects unreceipted and stale G9 cloud copies and respects the disabled flag',function(){
    config(['g9_exam_storage.cloud_serve'=>true]);$path=g9AuditFixture(1);
    $reader=app(\App\Services\G9ExamDocumentReader::class);$file=\App\Models\G9ExamCertificateFile::find(1);
    Storage::disk('local')->put($path,'different');
    expect($reader->read($file)['source'])->toBe('local');
    Storage::disk('local')->put($path,'optimized');
    config(['g9_exam_storage.cloud_serve'=>false]);
    expect($reader->read($file)['source'])->toBe('local');
    config(['g9_exam_storage.cloud_serve'=>true]);DB::table('idrive_upload_receipts')->delete();
    expect($reader->verifiedCloudBytes($file))->toBeNull();
    $file->path='g9_national_exam_documents/../outside';
    expect(fn()=>$reader->read($file))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('fails the G9 deployment check for local fallback or disabled cloud serving',function(){
    config(['g9_exam_storage.cloud_serve'=>true]);$path=g9AuditFixture(1);
    Storage::disk('idrive_documents')->delete('private/'.$path);
    $this->artisan('g9-exams:check-cloud-readers --limit=1')->expectsOutputToContain('Records sampled: 1; passed: 0; failures: 1.')->assertFailed();
    config(['g9_exam_storage.cloud_serve'=>false]);
    $this->artisan('g9-exams:check-cloud-readers')->expectsOutputToContain('Cloud serving is disabled.')->assertFailed();
    $this->artisan('g9-exams:check-cloud-readers --limit=6')->assertFailed();
});

it('previews a verified G9 pilot without changing local cloud or database contents',function(){
    config(['g9_exam_storage.cloud_serve'=>true]);$path=g9AuditFixture(1);
    $before=DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g9-exams:preview-local-cleanup --id=1')
        ->expectsOutputToContain('Pilot review passed: 1 records; 1 copies; 9 bytes (0.00 MiB).')->assertSuccessful();
    expect(Storage::disk('local')->get($path))->toBe('optimized')
        ->and(Storage::disk('idrive_documents')->get('private/'.$path))->toBe('optimized')
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before);
});

it('blocks a G9 cleanup preview for cloud corruption missing local files and disabled serving',function(){
    config(['g9_exam_storage.cloud_serve'=>true]);$path=g9AuditFixture(1);
    Storage::disk('idrive_documents')->put('private/'.$path,'corrupted');
    $this->artisan('g9-exams:preview-local-cleanup --id=1')->expectsOutputToContain('Fresh local/receipt/cloud verification failed')->assertFailed();
    Storage::disk('local')->delete($path);
    $this->artisan('g9-exams:preview-local-cleanup --id=1')->expectsOutputToContain('Local copy missing or oversized')->assertFailed();
    config(['g9_exam_storage.cloud_serve'=>false]);
    $this->artisan('g9-exams:preview-local-cleanup --id=1')->expectsOutputToContain('Cloud serving must be enabled')->assertFailed();
});

it('blocks shared G9 document paths and candidate portraits from a cleanup preview',function(){
    config(['g9_exam_storage.cloud_serve'=>true]);$path=g9AuditFixture(1);
    DB::table('tb_g9_exam_certificate_file')->insert(['path'=>'g9_national_exam_documents/other.webp','thumbnail_path'=>$path]);
    $this->artisan('g9-exams:preview-local-cleanup --id=1')->expectsOutputToContain('Path is shared')->assertFailed();
    DB::table('tb_g9_exam_certificate_file')->where('id',2)->delete();
    DB::table('tb_g9_exam_candidate')->insert(['photo_path'=>$path]);
    $this->artisan('g9-exams:preview-local-cleanup --id=1')->expectsOutputToContain('Path is shared')->assertFailed();
    expect(Storage::disk('local')->get($path))->toBe('optimized');
});

it('requires explicit bounded G9 cleanup preview IDs and rejects unsafe paths',function(){
    config(['g9_exam_storage.cloud_serve'=>true]);g9AuditFixture(1);
    $this->artisan('g9-exams:preview-local-cleanup')->assertFailed();
    $this->artisan('g9-exams:preview-local-cleanup --id=999')->assertFailed();
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['path'=>'g9_national_exam_documents/../outside']);
    $this->artisan('g9-exams:preview-local-cleanup --id=1')->expectsOutputToContain('Unsafe document path')->assertFailed();
});

function g9QuarantineFixture(): array
{
    config(['g9_exam_storage.cloud_serve'=>true]);$path=g9AuditFixture(1);
    $thumb='g9_national_exam_documents/example/thumb.webp';$key='private/'.$thumb;
    Storage::disk('local')->put($thumb,'thumb');Storage::disk('idrive_documents')->put($key,'thumb');
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['thumbnail_path'=>$thumb]);
    DB::table('idrive_upload_receipts')->insert(['scope'=>app(IdriveUploadSync::class)->scope(),'path_hash'=>hash('sha256',$key),
        'object_key'=>$key,'size'=>5,'sha256'=>hash('sha256','thumb'),'verified_at'=>now()]);
    $service=Mockery::mock(\App\Services\G9ExamDocumentQuarantine::class)->makePartial();
    $service->shouldReceive('root')->andReturn(Storage::disk('local')->path('test-quarantine'));
    app()->instance(\App\Services\G9ExamDocumentQuarantine::class,$service);
    return [$service,$path,$thumb];
}

it('quarantines both G9 copies and restores exact bytes without cloud access or mapping changes',function(){
    [$service,$path,$thumb]=g9QuarantineFixture();
    $before=DB::table('tb_g9_exam_certificate_file')->get()->toJson();
    $receipts=DB::table('idrive_upload_receipts')->get()->toJson();
    $run=$service->stage(1);
    Storage::disk('local')->assertMissing($path);Storage::disk('local')->assertMissing($thumb);
    expect(file_get_contents($service->root().'/'.$run.'/master.bin'))->toBe('optimized')
        ->and(file_get_contents($service->root().'/'.$run.'/thumbnail.bin'))->toBe('thumb');
    expect(app(\App\Services\G9ExamDocumentReader::class)->read(\App\Models\G9ExamCertificateFile::find(1))['source'])->toBe('idrive');
    Storage::disk('idrive_documents')->deleteDirectory('/');config(['g9_exam_storage.cloud_serve'=>false]);
    $service->restore($run);$service->restore($run);
    expect(Storage::disk('local')->get($path))->toBe('optimized')->and(Storage::disk('local')->get($thumb))->toBe('thumb')
        ->and(DB::table('tb_g9_exam_certificate_file')->get()->toJson())->toBe($before)
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($receipts);
});

it('refuses to overwrite a conflicting G9 restore destination',function(){
    [$service,$path,$thumb]=g9QuarantineFixture();$run=$service->stage(1);
    Storage::disk('local')->put($path,'newer local document');
    expect(fn()=>$service->restore($run))->toThrow(RuntimeException::class,'Destination differs');
    Storage::disk('local')->assertMissing($thumb);
    expect(Storage::disk('local')->get($path))->toBe('newer local document')
        ->and(file_get_contents($service->root().'/'.$run.'/master.bin'))->toBe('optimized');
});

it('preflights all G9 recovery bytes before restoring either file',function(){
    [$service,$path,$thumb]=g9QuarantineFixture();$run=$service->stage(1);
    file_put_contents($service->root().'/'.$run.'/thumbnail.bin','damaged');
    expect(fn()=>$service->restore($run))->toThrow(RuntimeException::class,'Recovery bytes differ');
    Storage::disk('local')->assertMissing($path);Storage::disk('local')->assertMissing($thumb);
    expect(fn()=>$service->restore('../outside'))->toThrow(RuntimeException::class);
});

it('keeps G9 recovery bytes and reports the run if cloud-only delivery fails after staging',function(){
    [$service,$path,$thumb]=g9QuarantineFixture();
    $reader=Mockery::mock(\App\Services\G9ExamDocumentReader::class)->makePartial();
    $reader->shouldReceive('read')->andThrow(new RuntimeException('cloud unavailable'));
    app()->instance(\App\Services\G9ExamDocumentReader::class,$reader);
    expect(fn()=>$service->stage(1))->toThrow(RuntimeException::class,'Staging interrupted. Recovery run:');
    $manifests=glob($service->root().'/*/manifest.json');expect($manifests)->toHaveCount(1);
    $run=basename(dirname($manifests[0]));$service->restore($run);
    expect(Storage::disk('local')->get($path))->toBe('optimized')->and(Storage::disk('local')->get($thumb))->toBe('thumb');
});

it('supports the G9 staging command preview stage and printed recovery command',function(){
    [$service,$path,$thumb]=g9QuarantineFixture();
    $this->artisan('g9-exams:stage-local-document --id=1')->expectsOutputToContain('Preview only.')->assertSuccessful();
    Storage::disk('local')->assertExists($path);
    $this->artisan('g9-exams:stage-local-document --id=1 --stage')->expectsOutputToContain('cloud-only reader passed')->assertSuccessful();
    $run=basename(dirname(glob($service->root().'/*/manifest.json')[0]));
    $this->artisan('g9-exams:stage-local-document --restore='.$run)->expectsOutputToContain('Local document copies restored.')->assertSuccessful();
    Storage::disk('local')->assertExists($path);Storage::disk('local')->assertExists($thumb);
    $this->artisan('g9-exams:stage-local-document --id=1 --restore='.$run)->assertFailed();
});

function g9BackupDirectory(): string
{
    $directory=Storage::disk('local')->path('test-backups');
    $command=new class($directory) extends \App\Console\Commands\ExportG9DocumentBackup {
        public function __construct(private string $directory){parent::__construct();}
        public function backupDirectory(): string{return $this->directory;}
    };
    app()->instance(\App\Console\Commands\ExportG9DocumentBackup::class,$command);
    return $directory;
}

it('exports a bounded private G9 backup with verified recovery hashes and unchanged source files',function(){
    [$service,$path,$thumb]=g9QuarantineFixture();g9AuditFixture(2);$directory=g9BackupDirectory();
    $records=DB::table('tb_g9_exam_certificate_file')->get()->toJson();$receipts=DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g9-exams:export-local-backup --through-id=1')->expectsOutputToContain('Preview only:')->assertSuccessful();
    expect(is_dir($directory))->toBeFalse();
    $this->artisan('g9-exams:export-local-backup --through-id=1 --create')->expectsOutputToContain('Verified backup:')->assertSuccessful();
    $backups=glob($directory.'/*.zip');expect($backups)->toHaveCount(1);
    $zip=new ZipArchive();expect($zip->open($backups[0]))->toBeTrue();
    $manifest=json_decode($zip->getFromName('manifest.json'),true);
    expect($manifest['through_id'])->toBe(1)->and($manifest['files'])->toHaveCount(2)
        ->and($zip->getFromName('files/1/master.bin'))->toBe('optimized')->and($zip->getFromName('files/1/thumbnail.bin'))->toBe('thumb')
        ->and($zip->getFromName('files/2/master.bin'))->toBeFalse()
        ->and($manifest['files'][0]['sha256'])->toBe(hash('sha256','optimized'));
    $zip->close();
    expect(Storage::disk('local')->get($path))->toBe('optimized')->and(Storage::disk('local')->get($thumb))->toBe('thumb')
        ->and(DB::table('tb_g9_exam_certificate_file')->get()->toJson())->toBe($records)
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($receipts);
});

it('blocks G9 backup exports with quarantined missing or unsafe sources',function(){
    [$service,$path,$thumb]=g9QuarantineFixture();$directory=g9BackupDirectory();$run=$service->stage(1);
    $this->artisan('g9-exams:export-local-backup --create')->expectsOutputToContain('Restore any quarantined pilot')->assertFailed();
    expect(glob($directory.'/*.zip'))->toBe([]);
    $service->restore($run);
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['path'=>'g9_national_exam_documents/../outside']);
    $this->artisan('g9-exams:export-local-backup --create')->expectsOutputToContain('Unsafe source path.')->assertFailed();
    $this->artisan('g9-exams:export-local-backup --through-id=-1')->assertFailed();
});

it('does not finalize a G9 backup if local bytes change during export',function(){
    $path=g9AuditFixture(1);$directory=g9BackupDirectory();$calls=0;$real=new IdriveUploadSync();
    $sync=Mockery::mock(IdriveUploadSync::class)->makePartial();
    $sync->shouldReceive('describe')->twice()->andReturnUsing(function($source)use(&$calls,$real,$path){
        if(++$calls===2)Storage::disk('local')->put($path,'different');
        return $real->describe($source);
    });
    app()->instance(IdriveUploadSync::class,$sync);
    $this->artisan('g9-exams:export-local-backup --create')->expectsOutputToContain('Local bytes changed during backup')->assertFailed();
    expect(glob($directory.'/*.zip'))->toBe([])->and(glob($directory.'/*.partial'))->toHaveCount(1)
        ->and(Storage::disk('local')->get($path))->toBe('different');
});

function g9BackedPlanFixture(): array
{
    [$quarantine,$path,$thumb]=g9QuarantineFixture();g9AuditFixture(2);
    $directory=g9BackupDirectory();
    test()->artisan('g9-exams:export-local-backup --create')->assertSuccessful();
    $archive=glob($directory.'/*.zip')[0];
    $review=Mockery::mock(\App\Services\G9BackedCleanupPlan::class)->makePartial();
    $review->shouldReceive('backupDirectory')->andReturn($directory);
    app()->instance(\App\Services\G9BackedCleanupPlan::class,$review);
    return [$review,$archive,$path,$thumb];
}

it('creates a stable bounded G9 plan tied to the exact verified archive without modifying files',function(){
    [$review,$archive,$path,$thumb]=g9BackedPlanFixture();$hash=hash_file('sha256',$archive);
    $before=DB::table('idrive_upload_receipts')->get()->toJson();
    $plan=$review->plan(basename($archive),$hash,0,2,1);
    expect($plan['record_count'])->toBe(1)->and($plan['file_count'])->toBe(2)->and($plan['bytes'])->toBe(14)
        ->and($plan['last_id'])->toBe(1)->and($plan['backup_sha256'])->toBe($hash)
        ->and($review->plan(basename($archive),$hash,0,2,1)['fingerprint'])->toBe($plan['fingerprint']);
    $this->artisan('g9-exams:review-backed-local-cleanup --backup='.basename($archive).' --backup-sha256='.strtoupper($hash).' --through-id=2 --limit=1')
        ->expectsOutputToContain('Backed cleanup preview: 1 records; 2 local files; 14 bytes')->assertSuccessful();
    expect(Storage::disk('local')->get($path))->toBe('optimized')->and(Storage::disk('local')->get($thumb))->toBe('thumb')
        ->and(hash_file('sha256',$archive))->toBe($hash)->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before);
});

it('blocks a G9 backed plan with wrong checksum path escape or insufficient backup ID coverage',function(){
    [$review,$archive]=g9BackedPlanFixture();$hash=hash_file('sha256',$archive);
    expect(fn()=>$review->plan(basename($archive),str_repeat('0',64),0,2,1))->toThrow(RuntimeException::class,'Backup SHA-256 differs')
        ->and(fn()=>$review->plan('../'.basename($archive),$hash,0,2,1))->toThrow(RuntimeException::class,'Invalid backup')
        ->and(fn()=>$review->plan(basename($archive),$hash,0,3,1))->toThrow(RuntimeException::class,'ID coverage differs');
    $this->artisan('g9-exams:review-backed-local-cleanup --through-id=2 --limit=101')->assertFailed();
});

it('blocks a G9 backed plan when current metadata or cloud bytes no longer match',function(){
    [$review,$archive,$path]=g9BackedPlanFixture();$hash=hash_file('sha256',$archive);
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['kind'=>'receipt']);
    expect(fn()=>$review->plan(basename($archive),$hash,0,2,1))->toThrow(RuntimeException::class,'metadata differs from backup');
    DB::table('tb_g9_exam_certificate_file')->where('id',1)->update(['kind'=>'provisional']);
    Storage::disk('idrive_documents')->put('private/'.$path,'corrupted');
    expect(fn()=>$review->plan(basename($archive),$hash,0,2,1))->toThrow(RuntimeException::class,'Fresh local/receipt/cloud verification failed');
    expect(Storage::disk('local')->get($path))->toBe('optimized');
});

it('checks archived recovery bytes as well as manifest digests in a G9 backed plan',function(){
    [$review,$archive,$path]=g9BackedPlanFixture();
    $zip=new ZipArchive();$zip->open($archive);$zip->addFromString('files/1/master.bin','wrongdata');$zip->close();
    $hash=hash_file('sha256',$archive);
    expect(fn()=>$review->plan(basename($archive),$hash,0,2,1))->toThrow(RuntimeException::class,'Archived recovery bytes differ')
        ->and(Storage::disk('local')->get($path))->toBe('optimized');
});

function g9BackedCleanupFixture(): array
{
    [$review,$archive,$path,$thumb]=g9BackedPlanFixture();
    $cleanup=Mockery::mock(\App\Services\G9BackedLocalCleanup::class)->makePartial();
    $cleanup->shouldReceive('root')->andReturn(Storage::disk('local')->path('test-cleanup-journals'));
    app()->instance(\App\Services\G9BackedLocalCleanup::class,$cleanup);
    return [$cleanup,$review,$archive,$path,$thumb];
}

it('removes exactly the reviewed backed G9 pilot and restores it from the retained ZIP',function(){
    [$cleanup,$review,$archive,$path,$thumb]=g9BackedCleanupFixture();$hash=hash_file('sha256',$archive);
    Storage::disk('local')->put('g9_national_exam_documents/untracked.webp','keep');
    Storage::disk('public')->put('portrait.webp','portrait');
    $before=DB::table('tb_g9_exam_certificate_file')->get()->toJson();$receipts=DB::table('idrive_upload_receipts')->get()->toJson();
    $plan=$review->plan(basename($archive),$hash,0,2,1);
    $result=$cleanup->deleteReviewed(basename($archive),$hash,0,2,1,$plan['fingerprint'],2,14,true);
    expect($result['files'])->toBe(2)->and($result['bytes'])->toBe(14);
    Storage::disk('local')->assertMissing($path);Storage::disk('local')->assertMissing($thumb);
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/2.webp');
    Storage::disk('local')->assertExists('g9_national_exam_documents/untracked.webp');
    Storage::disk('public')->assertExists('portrait.webp');
    expect(file_get_contents($result['journal'].'/events.jsonl'))->toContain('cloud_reader_passed','complete')
        ->and(hash_file('sha256',$archive))->toBe($hash)
        ->and(DB::table('tb_g9_exam_certificate_file')->get()->toJson())->toBe($before)
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($receipts)
        ->and(Storage::disk('idrive_documents')->get('private/'.$path))->toBe('optimized');
    config(['g9_exam_storage.cloud_serve'=>false]);
    expect($cleanup->restore(basename($result['journal'])))->toBe(2)->and($cleanup->restore(basename($result['journal'])))->toBe(0)
        ->and(Storage::disk('local')->get($path))->toBe('optimized')->and(Storage::disk('local')->get($thumb))->toBe('thumb');
});

it('refuses G9 cleanup with a wrong fingerprint totals or changed cloud copies',function(){
    [$cleanup,$review,$archive,$path,$thumb]=g9BackedCleanupFixture();$hash=hash_file('sha256',$archive);
    $plan=$review->plan(basename($archive),$hash,0,2,1);
    expect(fn()=>$cleanup->deleteReviewed(basename($archive),$hash,0,2,1,str_repeat('0',64),2,14,true))->toThrow(RuntimeException::class,'before deletion')
        ->and(fn()=>$cleanup->deleteReviewed(basename($archive),$hash,0,2,1,$plan['fingerprint'],3,14,true))->toThrow(RuntimeException::class,'before deletion');
    Storage::disk('idrive_documents')->put('private/'.$path,'damaged');
    expect(fn()=>$cleanup->deleteReviewed(basename($archive),$hash,0,2,1,$plan['fingerprint'],2,14,true))->toThrow(RuntimeException::class,'before deletion');
    expect(Storage::disk('local')->get($path))->toBe('optimized')->and(Storage::disk('local')->get($thumb))->toBe('thumb')
        ->and(glob($cleanup->root().'/*/plan.json'))->toBe([]);
});

it('stops after a failed post-removal G9 reader check and can restore the interrupted journal',function(){
    [$cleanup,$review,$archive,$path,$thumb]=g9BackedCleanupFixture();$hash=hash_file('sha256',$archive);
    $plan=$review->plan(basename($archive),$hash,0,2,2);
    $reader=Mockery::mock(\App\Services\G9ExamDocumentReader::class)->makePartial();
    $reader->shouldReceive('read')->andThrow(new RuntimeException('cloud unavailable'));
    app()->instance(\App\Services\G9ExamDocumentReader::class,$reader);
    expect(fn()=>$cleanup->deleteReviewed(basename($archive),$hash,0,2,2,$plan['fingerprint'],3,23,true))->toThrow(RuntimeException::class,'some local files may already be removed');
    Storage::disk('local')->assertMissing($path);Storage::disk('local')->assertMissing($thumb);
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/2.webp');
    $journal=dirname(glob($cleanup->root().'/*/plan.json')[0]);
    expect(file_get_contents($journal.'/events.jsonl'))->toContain('stopped')
        ->and($cleanup->restore(basename($journal)))->toBe(2)
        ->and(Storage::disk('local')->get($path))->toBe('optimized');
});

it('prevents G9 cleanup recovery from overwriting conflicts or using a damaged backup',function(){
    [$cleanup,$review,$archive,$path,$thumb]=g9BackedCleanupFixture();$hash=hash_file('sha256',$archive);
    $plan=$review->plan(basename($archive),$hash,0,2,1);
    $result=$cleanup->deleteReviewed(basename($archive),$hash,0,2,1,$plan['fingerprint'],2,14,true);
    Storage::disk('local')->put($path,'newer');
    expect(fn()=>$cleanup->restore(basename($result['journal'])))->toThrow(RuntimeException::class,'Restore destination differs');
    Storage::disk('local')->assertMissing($thumb);
    expect(Storage::disk('local')->get($path))->toBe('newer');
    file_put_contents($archive,'corrupt');
    expect(fn()=>$cleanup->restore(basename($result['journal'])))->toThrow(RuntimeException::class,'Recovery ZIP missing or checksum differs');
});

it('requires explicit exact G9 cleanup confirmations and supports journal recovery through the command',function(){
    [$cleanup,$review,$archive,$path]=g9BackedCleanupFixture();$hash=hash_file('sha256',$archive);
    $this->artisan('g9-exams:cleanup-backed-local-documents')->expectsOutputToContain('Nothing changed.')->assertSuccessful();
    $this->artisan('g9-exams:cleanup-backed-local-documents --delete')->assertFailed();
    Storage::disk('local')->assertExists($path);
    $plan=$review->plan(basename($archive),$hash,0,2,1);
    $args=' --backup='.basename($archive).' --backup-sha256='.$hash.' --through-id=2 --limit=1 --confirm='.$plan['fingerprint'].' --expect-files=2 --expect-bytes=14 --backup-confirmed --delete';
    $this->artisan('g9-exams:cleanup-backed-local-documents'.$args)->expectsOutputToContain('Removed 2 reviewed local files; 14 bytes.')->assertSuccessful();
    $journal=dirname(glob($cleanup->root().'/*/plan.json')[0]);
    $this->artisan('g9-exams:cleanup-backed-local-documents --restore='.basename($journal))->expectsOutputToContain('Restored 2 missing local copies')->assertSuccessful();
    $this->artisan('g9-exams:cleanup-backed-local-documents --restore='.basename($journal).' --delete')->assertFailed();
});

function g9RemainingFixture(int $count=3): array
{
    [$quarantine,$path,$thumb]=g9QuarantineFixture();
    for($id=2;$id<=$count;$id++)g9AuditFixture($id);
    $directory=g9BackupDirectory();test()->artisan('g9-exams:export-local-backup --create')->assertSuccessful();
    $archive=glob($directory.'/*.zip')[0];
    $review=Mockery::mock(\App\Services\G9BackedCleanupPlan::class)->makePartial();
    $review->shouldReceive('backupDirectory')->andReturn($directory);
    app()->instance(\App\Services\G9BackedCleanupPlan::class,$review);
    $cleanup=Mockery::mock(\App\Services\G9BackedLocalCleanup::class)->makePartial();
    $cleanup->shouldReceive('root')->andReturn(Storage::disk('local')->path('test-remaining-journals'));
    app()->instance(\App\Services\G9BackedLocalCleanup::class,$cleanup);
    return [$cleanup,$review,$archive,$path,$thumb];
}

it('reviews the full bounded G9 remainder without including earlier or newer records',function(){
    [$cleanup,$review,$archive,$path]=g9RemainingFixture(4);$hash=hash_file('sha256',$archive);
    $plan=$review->fullPlan(basename($archive),$hash,1,3);
    expect($plan['record_count'])->toBe(2)->and($plan['file_count'])->toBe(2)->and($plan['last_id'])->toBe(3)
        ->and(array_column(array_column($plan['entries'],'mapping'),'id'))->toBe([2,3]);
    $this->artisan('g9-exams:review-backed-local-cleanup --all --backup='.basename($archive).' --backup-sha256='.$hash.' --after-id=1 --through-id=3')
        ->expectsOutputToContain('Complete remaining-range review passed.')->assertSuccessful();
    Storage::disk('local')->assertExists($path);
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/4.webp');
});

it('automatically cleans a complete reviewed G9 remainder in 100 record batches and restores each journal',function(){
    [$cleanup,$review,$archive,$path,$thumb]=g9RemainingFixture(103);$hash=hash_file('sha256',$archive);
    $plan=$review->fullPlan(basename($archive),$hash,1,102);
    $result=$cleanup->deleteRemainingReviewed(basename($archive),$hash,1,102,100,$plan['fingerprint'],101,909,true,0);
    expect($result['files'])->toBe(101)->and($result['bytes'])->toBe(909)->and($result['batches'])->toHaveCount(2)
        ->and(file_get_contents($result['journal'].'/events.jsonl'))->toContain('complete');
    Storage::disk('local')->assertExists($path);Storage::disk('local')->assertExists($thumb);
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/103.webp');
    Storage::disk('local')->assertMissing('g9_national_exam_documents/example/102.webp');
    $restored=0;foreach($result['batches'] as $journal)$restored+=$cleanup->restore(basename($journal));
    expect($restored)->toBe(101)->and(hash_file('sha256',$archive))->toBe($hash);
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/102.webp');
});

it('rejects partial review tokens and incorrect totals before removing a G9 remainder',function(){
    [$cleanup,$review,$archive,$path]=g9RemainingFixture();$hash=hash_file('sha256',$archive);
    $full=$review->fullPlan(basename($archive),$hash,0,3);$partial=$review->plan(basename($archive),$hash,0,3,1);
    expect(fn()=>$cleanup->deleteRemainingReviewed(basename($archive),$hash,0,3,1,$partial['fingerprint'],$full['file_count'],$full['bytes'],true,0))->toThrow(RuntimeException::class,'before deletion')
        ->and(fn()=>$cleanup->deleteRemainingReviewed(basename($archive),$hash,0,3,1,$full['fingerprint'],999,$full['bytes'],true,0))->toThrow(RuntimeException::class,'before deletion');
    Storage::disk('local')->assertExists($path);
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/3.webp');
});

it('stops automatic G9 cleanup on a changed later batch and retains all subsequent copies',function(){
    [$cleanup,$review,$archive,$path]=g9RemainingFixture();$hash=hash_file('sha256',$archive);
    $full=$review->fullPlan(basename($archive),$hash,0,3);
    $progress=function($message){
        if(str_starts_with($message,'Batch complete through ID 1;'))Storage::disk('idrive_documents')->put('private/g9_national_exam_documents/example/2.webp','corrupted');
    };
    expect(fn()=>$cleanup->deleteRemainingReviewed(basename($archive),$hash,0,3,1,$full['fingerprint'],$full['file_count'],$full['bytes'],true,0,$progress))
        ->toThrow(RuntimeException::class,'Last completed ID: 1.');
    Storage::disk('local')->assertMissing($path);
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/2.webp');
    Storage::disk('local')->assertExists('g9_national_exam_documents/example/3.webp');
    $bulk=glob($cleanup->root().'/bulk-*/events.jsonl');expect($bulk)->toHaveCount(1)
        ->and(file_get_contents($bulk[0]))->toContain('stopped','last_completed_id');
});

it('supports one confirmed automatic G9 cleanup command and rejects invalid pacing',function(){
    [$cleanup,$review,$archive]=g9RemainingFixture();$hash=hash_file('sha256',$archive);
    $full=$review->fullPlan(basename($archive),$hash,0,3);
    $args=' --backup='.basename($archive).' --backup-sha256='.$hash.' --after-id=0 --through-id=3 --limit=1 --remaining --pause=0 --confirm='.$full['fingerprint'].' --expect-files='.$full['file_count'].' --expect-bytes='.$full['bytes'].' --backup-confirmed --delete';
    $this->artisan('g9-exams:cleanup-backed-local-documents --remaining --delete --pause=31')->assertFailed();
    $this->artisan('g9-exams:cleanup-backed-local-documents'.$args)->expectsOutputToContain('Removed 4 reviewed local files; 32 bytes.')->assertSuccessful();
    Storage::disk('local')->assertMissing('g9_national_exam_documents/example/3.webp');
});
