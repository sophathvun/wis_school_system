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

it('downloads stored ZIP backups directly and streams SQL without another server copy', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $disk->makeDirectory('backups');
    $sql = str_repeat('INSERT INTO example VALUES (1);'.PHP_EOL, 100);
    $archive = new ZipArchive;
    $archive->open($disk->path('backups/stored.zip'), ZipArchive::CREATE);
    $archive->addFromString('stored.sql', $sql);
    $archive->close();
    $original = $disk->get('backups/stored.zip');
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $service = Mockery::mock(DatabaseBackupService::class)->makePartial();
    $service->shouldNotReceive('zip');
    $controller = new DatabaseBackupController($service);
    $request = Request::create('/download?format=zip');
    $request->setUserResolver(fn () => $user);
    $response = $controller->download($request, 'stored.zip');
    expect($response->headers->get('Content-Type'))->toBe('application/zip');
    ob_start();
    try {($response->getCallback())(); $bytes = ob_get_contents();} finally {ob_end_clean();}
    expect($bytes)->toBe($original);
    $request->query->set('format', 'sql');
    $response = $controller->download($request, 'stored.zip');
    expect($response->headers->get('Content-Type'))->toBe('application/sql')
        ->and($response->headers->get('Content-Disposition'))->toContain('stored.sql');
    ob_start();
    try {($response->getCallback())(); $bytes = ob_get_contents();} finally {ob_end_clean();}
    expect($bytes)->toBe($sql)->and($disk->get('backups/stored.zip'))->toBe($original)
        ->and($disk->files('backups'))->toBe(['backups/stored.zip']);
});

it('lists and deletes both SQL and ZIP backups while excluding unfinished files', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');
    foreach (['old.sql', 'new.zip', 'unfinished.zip.partial', 'unfinished.sql.partial', 'other.txt'] as $name) $disk->put('backups/'.$name, 'test');
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $request = Request::create('/settings/database-backups');
    $request->setUserResolver(fn () => $user);
    $service = Mockery::mock(DatabaseBackupService::class)->makePartial();
    $service->shouldReceive('normalizeMisplacedBackups')->once();
    $service->shouldReceive('storageOverview')->once()->andReturn([]);
    $service->shouldNotReceive('storageUsage');
    $controller = new DatabaseBackupController($service);
    $data = $controller->index($request)->getData();
    expect($data['backups']->pluck('filename')->sort()->values()->all())->toBe(['new.zip', 'old.sql'])
        ->and($data['storageUsage']['backup_files'])->toBe(2);
    $controller->delete($request, 'new.zip');
    expect($disk->exists('backups/new.zip'))->toBeFalse()->and($disk->exists('backups/old.sql'))->toBeTrue();
    expect(fn () => $controller->delete($request, 'unfinished.zip.partial'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('rejects archives without the expected SQL entry instead of extracting arbitrary files', function () {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $disk->makeDirectory('backups');
    $zip = new ZipArchive;
    $zip->open($disk->path('backups/wrong.zip'), ZipArchive::CREATE);
    $zip->addFromString('../outside.sql', 'SQL');
    $zip->close();
    $request = Request::create('/download?format=sql');
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $request->setUserResolver(fn () => $user);
    expect(fn () => (new DatabaseBackupController(new DatabaseBackupService))->download($request, 'wrong.zip'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect($disk->exists('backups/wrong.zip'))->toBeTrue()->and($disk->exists('outside.sql'))->toBeFalse();
});
