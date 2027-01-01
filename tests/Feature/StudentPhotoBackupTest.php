<?php

use App\Services\IdriveUploadSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Storage};

beforeEach(function(){
    Storage::fake('public');Storage::fake('local');Storage::fake('idrive_documents');
    config(['filesystems.disks.idrive_documents.key'=>'test','filesystems.disks.idrive_documents.secret'=>'test',
        'filesystems.disks.idrive_documents.region'=>'test','filesystems.disks.idrive_documents.bucket'=>'test','filesystems.disks.idrive_documents.endpoint'=>'https://example.test']);
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id');$t->string('photo_path')->nullable();});
    Schema::create('student_photo_cloud_copies',function(Blueprint $t){$t->id();$t->string('source_path');});
    DB::table('tb_student')->insert(['id'=>1,'student_id'=>'TEST-1','photo_path'=>'student_photos/current.webp']);
    DB::table('student_photo_cloud_copies')->insert(['source_path'=>'student_photos/current.webp']);
    Storage::disk('public')->put('student_photos/current.webp','current');
    Storage::disk('public')->put('student_photos/history.webp','historical');
    Storage::disk('public')->put('students/old.png','old');
    Storage::disk('public')->put('gep_student_photos/separate.webp','separate GEP');
    $this->directory=Storage::disk('local')->path('photo-backups');
    $command=new class($this->directory) extends \App\Console\Commands\ExportStudentPhotoBackup {
        public function __construct(private string $directory){parent::__construct();}
        public function backupDirectory():string{return $this->directory;}
    };
    app()->instance(\App\Console\Commands\ExportStudentPhotoBackup::class,$command);
});

it('previews and exports all physical WIS photos including history with verified recovery hashes',function(){
    $before=DB::table('tb_student')->get()->toJson();$mappings=DB::table('student_photo_cloud_copies')->get()->toJson();
    $this->artisan('student-photos:export-local-backup')->expectsOutputToContain('1 records; 3 physical photos;')->assertSuccessful();
    expect(is_dir($this->directory))->toBeFalse();
    $this->artisan('student-photos:export-local-backup --create')->expectsOutputToContain('Verified backup:')->assertSuccessful();
    $archives=glob($this->directory.'/*.zip');expect($archives)->toHaveCount(1);
    expect(basename($archives[0]))->toStartWith('student-photos-through-1-');
    $zip=new ZipArchive();expect($zip->open($archives[0]))->toBeTrue();
    $manifest=json_decode($zip->getFromName('manifest.json'),true);
    expect($manifest['type'])->toBe('student-photo-recovery')->and($manifest['files'])->toHaveCount(3)
        ->and($zip->getFromName('files/student_photos/current.webp'))->toBe('current')
        ->and($zip->getFromName('files/student_photos/history.webp'))->toBe('historical')
        ->and($zip->getFromName('files/students/old.png'))->toBe('old')
        ->and($zip->getFromName('files/gep_student_photos/separate.webp'))->toBeFalse();
    foreach($manifest['files'] as $row)expect(hash('sha256',$zip->getFromName($row['entry'])))->toBe($row['sha256']);
    $zip->close();
    expect(DB::table('tb_student')->get()->toJson())->toBe($before)->and(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($mappings)
        ->and(Storage::disk('public')->get('student_photos/history.webp'))->toBe('historical');
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
});

it('stops a photo backup when a current photo is missing or an unsupported folder entry exists',function(){
    Storage::disk('public')->delete('student_photos/current.webp');
    $this->artisan('student-photos:export-local-backup --create')->expectsOutputToContain('A current WIS photo is missing')->assertFailed();
    Storage::disk('public')->put('student_photos/current.webp','current');Storage::disk('public')->put('student_photos/notes.txt','notes');
    $this->artisan('student-photos:export-local-backup --create')->expectsOutputToContain('Unsafe or unsupported WIS photo path')->assertFailed();
    expect(glob($this->directory.'/*.zip'))->toBe([]);
});

it('does not finalize a photo backup if a historical photo changes during export',function(){
    $real=new IdriveUploadSync();$calls=0;$sync=Mockery::mock(IdriveUploadSync::class)->makePartial();
    $sync->shouldReceive('describe')->andReturnUsing(function($source)use($real,&$calls){
        if(++$calls===4)Storage::disk('public')->put('student_photos/history.webp','changed');
        return $real->describe($source);
    });
    app()->instance(IdriveUploadSync::class,$sync);
    $this->artisan('student-photos:export-local-backup --create')->expectsOutputToContain('Local bytes changed during backup')->assertFailed();
    expect(glob($this->directory.'/*.zip'))->toBe([])->and(glob($this->directory.'/*.partial'))->toHaveCount(1);
});

it('bounds current record metadata while including all physical WIS photos and rejects invalid cursors',function(){
    DB::table('tb_student')->insert(['id'=>2,'student_id'=>'TEST-2','photo_path'=>'student_photos/new.webp']);
    Storage::disk('public')->put('student_photos/new.webp','new');
    $this->artisan('student-photos:export-local-backup --through-id=1 --create')->assertSuccessful();
    $zip=new ZipArchive();$zip->open(glob($this->directory.'/*.zip')[0]);$manifest=json_decode($zip->getFromName('manifest.json'),true);
    expect($manifest['records'])->toHaveCount(1)->and($manifest['files'])->toHaveCount(4)
        ->and($zip->getFromName('files/student_photos/new.webp'))->toBe('new');$zip->close();
    $this->artisan('student-photos:export-local-backup --through-id=-1')->assertFailed();
});
