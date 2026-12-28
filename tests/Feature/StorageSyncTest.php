<?php

use App\Http\Controllers\StorageSyncController;
use App\Models\User;
use App\Services\StorageSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    config(['cache.default' => 'array', 'backups.storage_sync_exclude' => ['tmp', '.gitignore'], 'backups.idrive_student_documents_sync' => false]);
    $this->syncRoot = storage_path('framework/testing/storage-sync-'.bin2hex(random_bytes(6)));
    File::ensureDirectoryExists($this->syncRoot.'/public');
    $this->syncService = new class($this->syncRoot) extends StorageSyncService {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
});

afterEach(function () { File::deleteDirectory($this->syncRoot); });

it('lists complete content with chunk hashes and omits excluded subtrees', function () {
    file_put_contents($this->syncRoot.'/public/photo.jpg', 'photo');
    file_put_contents($this->syncRoot.'/empty.txt', '');
    File::ensureDirectoryExists($this->syncRoot.'/tmp');
    file_put_contents($this->syncRoot.'/tmp/secret', 'excluded');
    $manifest = $this->syncService->manifest();
    expect($manifest['complete'])->toBeTrue()->and($manifest['files'])->toHaveCount(2)
        ->and($manifest['files']['public/photo.jpg'])->toBe(['size' => 5, 'chunks' => [hash('sha256', 'photo')]])
        ->and($manifest['files']['empty.txt']['chunks'])->toBe([])
        ->and($this->syncService->chunk('public/photo.jpg', 0, $manifest['files']['public/photo.jpg']))->toBe('photo');
    file_put_contents($this->syncRoot.'/public/photo.jpg', 'other');
    expect($this->syncService->manifest()['fingerprint'])->not->toBe($manifest['fingerprint']);
    expect(fn () => $this->syncService->chunk('public/photo.jpg', 0, $manifest['files']['public/photo.jpg']))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('streams bounded chunks and rejects traversal or windows-incompatible paths', function () {
    $bytes = str_repeat('a', StorageSyncService::CHUNK_BYTES).'last';
    file_put_contents($this->syncRoot.'/large.bin', $bytes);
    $file = $this->syncService->manifest()['files']['large.bin'];
    expect($file['chunks'])->toHaveCount(2)->and($this->syncService->chunk('large.bin', 1, $file))->toBe('last');
    foreach (['../secret', '/absolute', 'public/../../secret', 'public\\secret', 'CON.txt', 'trailing.'] as $path) {
        expect(fn () => $this->syncService->chunk($path, 0, $file))->toThrow(\RuntimeException::class);
    }
});

it('binds read-only sync sessions to an authorized user and snapshot', function () {
    file_put_contents($this->syncRoot.'/public/file.txt', 'test');
    $controller = new StorageSyncController($this->syncService);
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $user->shouldReceive('getAuthIdentifier')->andReturn(1);
    $request = Request::create('/sync', 'POST');
    $request->setUserResolver(fn () => $user);
    $response = $controller->manifest($request);
    $manifest = $response->getData(true);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $chunk = Request::create('/chunk', 'POST', ['token' => $manifest['token'], 'path' => 'public/file.txt', 'index' => 0]);
    $chunk->setUserResolver(fn () => $user);
    expect($controller->chunk($chunk)->getContent())->toBe('test');
    $other = Mockery::mock(User::class);
    $other->shouldReceive('isSuperAdmin')->andReturn(true);
    $other->shouldReceive('getAuthIdentifier')->andReturn(2);
    $chunk->setUserResolver(fn () => $other);
    expect(fn () => $controller->chunk($chunk))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $denied = Mockery::mock(User::class);
    $denied->shouldReceive('isSuperAdmin')->andReturn(false);
    $denied->shouldReceive('hasPermission')->andReturn(false);
    $request->setUserResolver(fn () => $denied);
    expect(fn () => $controller->manifest($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(file_get_contents($this->syncRoot.'/public/file.txt'))->toBe('test');
});

it('returns an empty complete listing as a JSON object so last-file deletions can sync', function () {
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $user->shouldReceive('getAuthIdentifier')->andReturn(1);
    $request = Request::create('/sync', 'POST');
    $request->setUserResolver(fn () => $user);
    $response = (new StorageSyncController($this->syncService))->manifest($request);
    expect($response->getContent())->toContain('"files":{}')->and($response->getData()->complete)->toBeTrue();
});
