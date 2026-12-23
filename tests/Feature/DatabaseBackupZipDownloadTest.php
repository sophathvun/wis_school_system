<?php

use App\Http\Controllers\DatabaseBackupController;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

it('streams a compressed SQL backup and removes its temporary archive while preserving the source',function(){
    Storage::fake('local');
    $sql=str_repeat("INSERT INTO test VALUES (1, 'backup test');\n",1000);
    Storage::disk('local')->put('backups/test-backup.sql',$sql);
    $service=new class extends DatabaseBackupService {
        public ?string $archive=null;
        public function zip(string $source): string { return $this->archive=parent::zip($source); }
    };
    $user=Mockery::mock(User::class);$user->shouldReceive('isSuperAdmin')->andReturn(true);
    $request=Request::create('/settings/database-backups/test-backup.sql/download?format=zip');
    $request->setUserResolver(fn()=>$user);
    $response=(new DatabaseBackupController($service))->download($request,'test-backup.sql');
    expect($response->headers->get('Content-Type'))->toBe('application/zip')
        ->and($response->headers->get('Content-Disposition'))->toContain('test-backup.zip')
        ->and(is_file($service->archive))->toBeTrue();
    $archive=new ZipArchive;
    try{
        expect($archive->open($service->archive))->toBeTrue()->and($archive->numFiles)->toBe(1)
            ->and($archive->getNameIndex(0))->toBe('test-backup.sql')
            ->and($archive->getFromIndex(0))->toBe($sql)
            ->and(filesize($service->archive))->toBeLessThan(strlen($sql));
    }finally{$archive->close();}
    ob_start();
    try{($response->getCallback())();$bytes=ob_get_contents();}finally{ob_end_clean();}
    expect(substr($bytes,0,2))->toBe('PK')->and(is_file($service->archive))->toBeFalse()
        ->and(Storage::disk('local')->get('backups/test-backup.sql'))->toBe($sql);
});

it('keeps SQL downloads available and checks permissions before making an archive',function(){
    Storage::fake('local');Storage::disk('local')->put('backups/test.sql','SQL content');
    $user=Mockery::mock(User::class);$user->shouldReceive('isSuperAdmin')->andReturn(true);
    $request=Request::create('/download');$request->setUserResolver(fn()=>$user);
    $service=Mockery::mock(DatabaseBackupService::class)->makePartial();$service->shouldNotReceive('zip');
    $controller=new DatabaseBackupController($service);
    $sql=$controller->download($request,'test.sql');
    expect($sql->headers->get('Content-Type'))->toBe('application/sql');
    $denied=Mockery::mock(User::class);$denied->shouldReceive('isSuperAdmin')->andReturn(false);$denied->shouldReceive('hasPermission')->andReturn(false);
    $request->query->set('format','zip');$request->setUserResolver(fn()=>$denied);
    expect(fn()=>$controller->download($request,'test.sql'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $request->setUserResolver(fn()=>$user);
    expect(fn()=>$controller->download($request,'../test.sql'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn()=>$controller->download($request,'missing.sql'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
