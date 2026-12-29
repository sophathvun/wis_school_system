<?php

use App\Http\Controllers\StorageSyncController;
use App\Models\StudentDocument;
use App\Models\User;
use App\Services\StorageSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['cache.default' => 'array', 'backups.storage_sync_exclude' => [],
        'backups.idrive_student_documents_sync' => true,
        'filesystems.disks.idrive_documents.key' => 'test-key',
        'filesystems.disks.idrive_documents.secret' => 'test-secret']);
    Schema::create('tb_student_document', function (Blueprint $table) {
        $table->id(); $table->integer('student_id'); $table->string('storage_disk')->nullable();
        $table->string('file_path'); $table->string('file_sha256')->nullable();
        $table->integer('file_size')->nullable(); $table->timestamps(); $table->softDeletes();
    });
    Storage::fake('idrive_documents');
    $this->syncRoot = storage_path('framework/testing/cloud-sync-'.Str::uuid());
    File::ensureDirectoryExists($this->syncRoot.'/public');
    $this->sync = new class($this->syncRoot) extends StorageSyncService {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
    $this->cloudDocument = function (string $bytes = 'cloud document') {
        $path = 'student-documents/'.Str::uuid().'.pdf';
        Storage::disk('idrive_documents')->put($path, $bytes);
        return StudentDocument::create(['student_id' => 1, 'storage_disk' => 'idrive_documents',
            'file_path' => $path, 'file_sha256' => hash('sha256', $bytes), 'file_size' => strlen($bytes)]);
    };
    $this->request = function (array $data = []) {
        $user = Mockery::mock(User::class);
        $user->shouldReceive('isSuperAdmin')->andReturn(true);
        $user->shouldReceive('getAuthIdentifier')->andReturn(1);
        $request = Request::create('/sync', 'POST', $data);
        $request->setUserResolver(fn () => $user);
        return $request;
    };
});

afterEach(function () { File::deleteDirectory($this->syncRoot); });

it('combines local files with verified active cloud documents without listing unrelated objects', function () {
    file_put_contents($this->syncRoot.'/public/local.txt', 'local');
    $document = ($this->cloudDocument)();
    $deleted = ($this->cloudDocument)('deleted'); $deleted->delete();
    Storage::disk('idrive_documents')->put('wis-sis-connection-tests/keep.txt', 'keep');
    Storage::disk('idrive_documents')->put('wis-sis-staging/keep.txt', 'keep');
    $manifest = $this->sync->manifest();
    $path = 'idrive-documents/'.$document->file_path;
    expect($manifest['version'])->toBe(2)->and((array) $manifest['scopes'])->toHaveKey('idrive_student_documents')
        ->and($manifest['complete'])->toBeTrue()->and($manifest['files'])->toHaveCount(2)
        ->and($manifest['files'][$path]['sha256'])->toBe($document->file_sha256)
        ->and($this->sync->chunk($path, 0, $manifest['files'][$path]))->toBe('cloud document');
    expect(Storage::disk('idrive_documents')->get('wis-sis-staging/keep.txt'))->toBe('keep');
    $document->delete();
    expect($this->sync->manifest()['files'])->not->toHaveKey($path);
    Storage::disk('idrive_documents')->assertExists($document->file_path);
});

it('downloads bounded chunks from cloud and rejects changed objects and deleted records', function () {
    $bytes = str_repeat('a', StorageSyncService::CHUNK_BYTES).'last';
    $document = ($this->cloudDocument)($bytes);
    $path = 'idrive-documents/'.$document->file_path;
    $file = $this->sync->manifest()['files'][$path];
    expect($file['chunks'])->toHaveCount(2)->and($this->sync->chunk($path, 1, $file))->toBe('last');
    Storage::disk('idrive_documents')->put($document->file_path, str_repeat('a', StorageSyncService::CHUNK_BYTES).'evil');
    expect(fn () => $this->sync->chunk($path, 1, $file))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $document->delete();
    expect(fn () => $this->sync->chunk($path, 0, $file))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('stops incomplete cloud scans without using mirrors or exposing provider messages', function () {
    $document = ($this->cloudDocument)();
    Storage::disk('idrive_documents')->put($document->file_path, 'corrupt');
    expect(fn () => $this->sync->manifest())->toThrow(RuntimeException::class, 'verification');
    $controller = new StorageSyncController($this->sync);
    $response = $controller->manifest(($this->request)());
    expect($response->getStatusCode())->toBe(503)->and($response->getData(true))->not->toHaveKey('files');
    $remote = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $remote->shouldReceive('readStream')->andThrow(new RuntimeException('secret-signed-provider-url'));
    Storage::shouldReceive('disk')->with('idrive_documents')->andReturn($remote);
    $response = $controller->manifest(($this->request)());
    expect($response->getStatusCode())->toBe(503)->and($response->getContent())->not->toContain('secret-signed-provider-url');
});

it('rejects cached cloud sessions after changing buckets and returns sanitized chunk failures', function () {
    $document = ($this->cloudDocument)();
    $controller = new StorageSyncController($this->sync);
    $manifest = $controller->manifest(($this->request)())->getData(true);
    $request = ($this->request)(['token' => $manifest['token'], 'path' => 'idrive-documents/'.$document->file_path, 'index' => 0]);
    config(['filesystems.disks.idrive_documents.bucket' => 'changed-bucket']);
    expect(fn () => $controller->chunk($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    config(['filesystems.disks.idrive_documents.bucket' => 'wis-sis-storage-test']);
    $remote = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $remote->shouldReceive('readStream')->andThrow(new RuntimeException('secret-signed-provider-url'));
    Storage::shouldReceive('disk')->with('idrive_documents')->andReturn($remote);
    $response = $controller->chunk($request);
    expect($response->getStatusCode())->toBe(503)->and($response->getContent())->not->toContain('secret-signed-provider-url');
});

it('downloads cloud chunks through the production database cache with object deserialization disabled', function () {
    Schema::create('cache', function (Blueprint $table) {
        $table->string('key')->primary(); $table->mediumText('value'); $table->integer('expiration');
    });
    config(['cache.default' => 'database', 'cache.serializable_classes' => false]);
    \Illuminate\Support\Facades\Cache::purge('database');
    $document = ($this->cloudDocument)('verified cloud bytes');
    $controller = new StorageSyncController($this->sync);
    $manifest = $controller->manifest(($this->request)())->getData(true);
    $request = ($this->request)(['token' => $manifest['token'], 'path' => 'idrive-documents/'.$document->file_path, 'index' => 0]);
    expect($controller->chunk($request)->getContent())->toBe('verified cloud bytes');
    config(['filesystems.disks.idrive_documents.bucket' => 'different-bucket']);
    expect(fn () => $controller->chunk($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'configuration changed');
});

it('preserves the existing source identity and performs no cloud requests when disabled', function () {
    $source = $this->sync->source();
    config(['backups.idrive_student_documents_sync' => false]);
    Storage::shouldReceive('disk')->never();
    $manifest = $this->sync->manifest();
    expect($manifest['source'])->toBe($source)->and($manifest['version'])->toBe(1)
        ->and((array) $manifest['scopes'])->toBe([])->and($manifest['files'])->toBe([]);
});

it('fails rather than merging a physical server folder over the virtual cloud destination', function () {
    File::ensureDirectoryExists($this->syncRoot.'/IDRIVE-DOCUMENTS');
    file_put_contents($this->syncRoot.'/IDRIVE-DOCUMENTS/keep.txt', 'keep');
    expect(fn () => $this->sync->manifest())->toThrow(RuntimeException::class, 'conflicts');
    expect(file_get_contents($this->syncRoot.'/IDRIVE-DOCUMENTS/keep.txt'))->toBe('keep');
});

it('merges matching public folder copies and downloads their contents directly from cloud', function () {
    $document = ($this->cloudDocument)('shared bytes');
    $oldPath = $document->file_path;
    $document->file_path = 'public/'.$oldPath; $document->save();
    Storage::disk('idrive_documents')->put($document->file_path, 'shared bytes');
    File::ensureDirectoryExists(dirname($this->syncRoot.'/'.$document->file_path));
    file_put_contents($this->syncRoot.'/'.$document->file_path, 'shared bytes');
    $manifest = $this->sync->manifest();
    expect($manifest['files'])->toHaveCount(1)->and($manifest['files'][$document->file_path]['cloud_document_id'])->toBe($document->id)
        ->and($this->sync->chunk($document->file_path, 0, $manifest['files'][$document->file_path]))->toBe('shared bytes');
    file_put_contents($this->syncRoot.'/'.$document->file_path, 'different server content');
    expect(fn () => $this->sync->manifest())->toThrow(RuntimeException::class, 'differ');
});
