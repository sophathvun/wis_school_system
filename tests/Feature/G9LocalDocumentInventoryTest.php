<?php

use App\Services\IdriveUploadSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};

beforeEach(function(){
    Storage::fake('local');Storage::fake('public');Storage::fake('idrive_documents');
    config(['filesystems.disks.idrive_documents.key'=>'test','filesystems.disks.idrive_documents.secret'=>'test',
        'filesystems.disks.idrive_documents.region'=>'test','filesystems.disks.idrive_documents.bucket'=>'test','filesystems.disks.idrive_documents.endpoint'=>'https://example.test']);
    Schema::create('tb_g9_exam_certificate_file',function(Blueprint $t){
        $t->id();$t->string('path');$t->string('thumbnail_path')->nullable();$t->string('kind')->default('provisional');$t->timestamps();
    });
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
