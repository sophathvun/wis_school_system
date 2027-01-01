<?php

use App\Services\StudentDocumentReferenceAudit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Storage};

it('reports current photo metadata and embedded historical references without changing files or rows', function () {
    Storage::fake('public');Storage::fake('idrive_documents');
    Storage::disk('public')->put('student_photos/current.webp','keep current');
    Storage::disk('public')->put('student_photos/history.webp','keep history');
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('photo_path');});
    Schema::create('student_photo_cloud_copies',function(Blueprint $t){$t->id();$t->string('source_path');$t->string('object_key');});
    Schema::create('test_photo_history',function(Blueprint $t){$t->id();$t->text('snapshot');});
    DB::table('tb_student')->insert(['photo_path'=>'student_photos/current.webp']);
    DB::table('student_photo_cloud_copies')->insert(['source_path'=>'student_photos/current.webp','object_key'=>'public/student_photos/current.webp']);
    DB::table('test_photo_history')->insert(['snapshot'=>json_encode(['photo'=>'student_photos/history.webp','private_note'=>'PRIVATE-CONTENT'])]);
    $before=DB::table('test_photo_history')->get()->toJson();
    $this->artisan('student-photos:audit-references')
        ->expectsTable(['Table','Column','Matching rows in this segment','Review'],[
            ['student_photo_cloud_copies','source_path',1,'current photo/cloud metadata; not a deletion approval'],
            ['student_photo_cloud_copies','object_key',1,'current photo/cloud metadata; not a deletion approval'],
            ['tb_student','photo_path',1,'current photo/cloud metadata; not a deletion approval'],
            ['test_photo_history','snapshot',1,'possible dependency; review its reader and retain photos'],
        ])->expectsOutputToContain('possible dependency groups: 1.')
        ->doesntExpectOutputToContain('PRIVATE-CONTENT')->expectsOutputToContain('Reached the end')->assertSuccessful();
    expect(DB::table('test_photo_history')->get()->toJson())->toBe($before)
        ->and(Storage::disk('public')->get('student_photos/current.webp'))->toBe('keep current')
        ->and(Storage::disk('public')->get('student_photos/history.webp'))->toBe('keep history');
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
});

it('prints a precise continuation cursor for an incomplete student photo reference segment', function () {
    $audit=Mockery::mock(StudentDocumentReferenceAudit::class);
    $audit->shouldReceive('search')->once()->with(['student_photos'],Mockery::type('callable'),30,null,0)->andReturn([
        'matches'=>[],'columns_scanned'=>2,'complete'=>false,'stopped_table'=>'tb_history','resume_cursor'=>200,'resumed'=>false,
    ]);
    app()->instance(StudentDocumentReferenceAudit::class,$audit);
    $this->artisan('student-photos:audit-references')->expectsOutputToContain('Reference scan INCOMPLETE:')
        ->expectsOutputToContain('--reference-table=tb_history --reference-cursor=200')->assertSuccessful();
});

it('validates student photo reference cursors and handles read failures without approving deletion', function () {
    $this->artisan('student-photos:audit-references --reference-cursor=10')->assertFailed();
    $this->artisan('student-photos:audit-references --reference-table=../outside')->assertFailed();
    $audit=Mockery::mock(StudentDocumentReferenceAudit::class);
    $audit->shouldReceive('search')->once()->andThrow(new RuntimeException('PRIVATE-ERROR'));
    app()->instance(StudentDocumentReferenceAudit::class,$audit);
    $this->artisan('student-photos:audit-references --reference-table=tb_history --reference-cursor=200')
        ->expectsOutputToContain('Reference scan incomplete.')->doesntExpectOutputToContain('PRIVATE-ERROR')->assertFailed();
});

it('reconciles raw and model counts and distinguishes separate GEP folders from shared WIS paths',function(){
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('photo_path')->nullable();});
    Schema::create('tb_gep_student',function(Blueprint $t){$t->id();$t->string('photo_path')->nullable();});
    DB::table('tb_student')->insert([['photo_path'=>'student_photos/one.webp'],['photo_path'=>'students/two.png'],['photo_path'=>null]]);
    DB::table('tb_gep_student')->insert([['photo_path'=>'gep_student_photos/separate.webp'],['photo_path'=>'student_photos/shared.webp'],['photo_path'=>'legacy/path.jpg']]);
    $this->artisan('student-photos:audit-references --summary')->expectsTable(['Measure','Count'],[
        ['WIS model records with a photo path',2],['WIS raw records with a photo path',2],['WIS distinct photo paths',2],
        ['WIS exact student_photos/ or students/ paths',2],['WIS exact gep_student_photos/ paths',0],['WIS other path formats',0],
        ['WIS broad substring matches (includes GEP folder)',1],
        ['GEP raw records with a photo path',3],['GEP distinct photo paths',3],['GEP exact student_photos/ or students/ paths',1],
        ['GEP exact gep_student_photos/ paths',1],['GEP other path formats',1],['GEP broad substring matches (includes GEP folder)',2],
    ])->expectsOutputToContain('No deletion approved.')->assertSuccessful();
    $this->artisan('student-photos:audit-references --summary --reference-table=tb_student')->assertFailed();
});

it('reviews exact WIS history paths nested JSON separate GEP paths and missing mappings without revealing values',function(){
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('photo_path')->nullable();});
    Schema::create('student_photo_cloud_copies',function(Blueprint $t){$t->id();$t->string('source_path');$t->string('source_path_hash');$t->string('object_key');$t->string('sha256');$t->integer('size');});
    Schema::create('student_photo_rows',function(Blueprint $t){$t->id();$t->string('before_path')->nullable();$t->string('after_path')->nullable();});
    Schema::create('student_support_cases',function(Blueprint $t){$t->id();$t->string('student_photo')->nullable();});
    Schema::create('tb_gep_enrollment_history',function(Blueprint $t){$t->id();$t->text('before_values')->nullable();$t->text('after_values')->nullable();});
    $path='student_photos/PRIVATE-CURRENT.webp';$old='student_photos/PRIVATE-HISTORY.webp';
    DB::table('tb_student')->insert(['photo_path'=>$path]);
    DB::table('student_photo_cloud_copies')->insert(['source_path'=>$path,'source_path_hash'=>hash('sha256',$path),'object_key'=>'public/'.$path,'sha256'=>str_repeat('a',64),'size'=>10]);
    DB::table('student_photo_rows')->insert(['before_path'=>$old,'after_path'=>$path]);
    DB::table('student_support_cases')->insert(['student_photo'=>$old]);
    DB::table('tb_gep_enrollment_history')->insert(['before_values'=>json_encode(['profile'=>['photo_path'=>'gep_student_photos/PRIVATE-GEP.webp']]),
        'after_values'=>json_encode(['profile'=>['photo_path'=>$path],'notes'=>'PRIVATE-NOTE'])]);
    $before=DB::table('tb_gep_enrollment_history')->get()->toJson();
    $this->artisan('student-photos:audit-references --history')->expectsTable(
        ['Table','Column','Photo rows','WIS paths','Current WIS','Historical WIS','Without mapping','GEP paths','Unresolved'],[
            ['student_photo_rows','before_path',1,1,0,1,1,0,0],['student_photo_rows','after_path',1,1,1,0,0,0,0],
            ['student_support_cases','student_photo',1,1,0,1,1,0,0],['tb_gep_enrollment_history','before_values',1,0,0,0,0,1,0],
            ['tb_gep_enrollment_history','after_values',1,1,1,0,0,0,0],
        ])->expectsTable(['Distinct WIS paths across reviewed history fields','Count'],[
            ['All referenced WIS paths',2],['Also current WIS paths',1],['Outside current WIS paths',1],
            ['Without valid mapping metadata',1],['Unresolved values needing review',0],
        ])->doesntExpectOutputToContain('PRIVATE-NOTE')->doesntExpectOutputToContain('PRIVATE-CURRENT')->assertSuccessful();
    expect(DB::table('tb_gep_enrollment_history')->get()->toJson())->toBe($before);
    $this->artisan('student-photos:audit-references --history --summary')->assertFailed();
});

it('handles more than one mapping batch and blocks unresolved historical photo formats',function(){
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('photo_path')->nullable();});
    Schema::create('student_photo_cloud_copies',function(Blueprint $t){$t->id();$t->string('source_path');$t->string('source_path_hash');$t->string('object_key');$t->string('sha256');$t->integer('size');});
    Schema::create('student_support_cases',function(Blueprint $t){$t->id();$t->string('student_photo')->nullable();});
    $mappings=[];for($i=1;$i<=501;$i++){
        $path='student_photos/'.$i.'.webp';$mappings[]=['source_path'=>$path,'source_path_hash'=>hash('sha256',$path),'object_key'=>'public/'.$path,'sha256'=>str_repeat('b',64),'size'=>1];
    }
    DB::table('student_photo_cloud_copies')->insert($mappings);
    DB::table('student_support_cases')->insert(['student_photo'=>'https://example.test/storage/student_photos/501.webp']);
    $this->artisan('student-photos:audit-references --history')->expectsOutputToContain('Unresolved values needing review')->assertFailed();
});
