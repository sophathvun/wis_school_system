<?php

use App\Services\StorageCleanupService;
use App\Http\Controllers\StorageCleanupController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->cleanupRoot = storage_path('framework/testing/storage-cleanup-'.bin2hex(random_bytes(6)));
    File::ensureDirectoryExists($this->cleanupRoot);
    $this->cleanup = new class($this->cleanupRoot) extends StorageCleanupService {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
    $this->putCleanupFile = function (string $path, string $bytes = 'old file', int $age = 72): void {
        File::ensureDirectoryExists(dirname($this->cleanupRoot.'/'.$path));
        file_put_contents($this->cleanupRoot.'/'.$path, $bytes);
        touch($this->cleanupRoot.'/'.$path, time() - $age * 3600);
    };
});

afterEach(function () { File::deleteDirectory($this->cleanupRoot); });

it('reviews only known old files while protecting uploads recent files and the newest three backups', function () {
    foreach (['public/student_photos/photo.jpg', 'public/testing/photo.jpg', 'private/wmi/document.pdf', 'private/unknown-testing/file.txt'] as $path) ($this->putCleanupFile)($path);
    ($this->putCleanupFile)('private/wmi-seat-check/old.png');
    ($this->putCleanupFile)('private/wmi-seat-check/recent.png', 'recent', 1);
    ($this->putCleanupFile)('private/backup-downloads/old-download');
    for ($i = 0; $i < 5; $i++) ($this->putCleanupFile)('private/backups/backup-'.$i.'.zip', 'backup', 72 + $i);
    ($this->putCleanupFile)('private/backups/failed.sql.partial', 'partial', 80);
    $review = $this->cleanup->review();
    $files = collect($review['groups'])->flatMap(fn ($group) => array_keys($group['files']))->all();
    expect($files)->toHaveCount(5)->toContain('private/wmi-seat-check/old.png', 'private/backups/backup-4.zip', 'private/backups/failed.sql.partial');
    expect($this->cleanup->summary($review))->toHaveCount(3);
    // Review is read-only.
    expect(is_file($this->cleanupRoot.'/private/wmi-seat-check/old.png'))->toBeTrue();
    $result = $this->cleanup->clean($review, array_keys($review['groups']));
    expect($result['deleted'])->toBe(5)->and($result['failed'])->toBe(0);
    foreach (['public/student_photos/photo.jpg', 'public/testing/photo.jpg', 'private/wmi/document.pdf', 'private/unknown-testing/file.txt', 'private/wmi-seat-check/recent.png', 'private/backups/backup-0.zip', 'private/backups/backup-1.zip', 'private/backups/backup-2.zip'] as $path) expect(is_file($this->cleanupRoot.'/'.$path))->toBeTrue();
    expect(is_dir($this->cleanupRoot.'/private/wmi-seat-check'))->toBeTrue();
});

it('cleans only selected groups and skips changed or newly created files', function () {
    ($this->putCleanupFile)('private/wmi-seat-check/changed.txt');
    ($this->putCleanupFile)('private/wmi-seat-check/old.txt');
    ($this->putCleanupFile)('private/backup-downloads/unselected.txt');
    $review = $this->cleanup->review();
    file_put_contents($this->cleanupRoot.'/private/wmi-seat-check/changed.txt', 'updated since review');
    ($this->putCleanupFile)('private/wmi-seat-check/not-reviewed.txt');
    $result = $this->cleanup->clean($review, ['private/wmi-seat-check']);
    expect($result['deleted'])->toBe(1)->and($result['skipped'])->toBe(1)
        ->and(is_file($this->cleanupRoot.'/private/wmi-seat-check/changed.txt'))->toBeTrue()
        ->and(is_file($this->cleanupRoot.'/private/wmi-seat-check/not-reviewed.txt'))->toBeTrue()
        ->and(is_file($this->cleanupRoot.'/private/backup-downloads/unselected.txt'))->toBeTrue();
});

it('rechecks backup retention and refuses expired or out of scope requests', function () {
    for ($i = 0; $i < 4; $i++) ($this->putCleanupFile)('private/backups/backup-'.$i.'.sql', 'backup', 72 + $i);
    ($this->putCleanupFile)('public/student_photos/photo.jpg');
    $review = $this->cleanup->review();
    unlink($this->cleanupRoot.'/private/backups/backup-0.sql');
    $result = $this->cleanup->clean($review, ['private/backups']);
    expect($result['deleted'])->toBe(0)->and($result['skipped'])->toBe(1)
        ->and(is_file($this->cleanupRoot.'/private/backups/backup-3.sql'))->toBeTrue();
    expect(fn () => $this->cleanup->clean($review, ['public/student_photos']))->toThrow(RuntimeException::class);
    $review['created_at'] = time() - 901;
    expect(fn () => $this->cleanup->clean($review, ['private/backups']))->toThrow(RuntimeException::class, 'expired');
});

it('requires administrator authorization and a single use review belonging to the same user', function () {
    ($this->putCleanupFile)('private/wmi-seat-check/old.txt');
    $controller = new StorageCleanupController($this->cleanup);
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $user->shouldReceive('getAuthIdentifier')->andReturn(100);
    $reviewRequest = Request::create('/review', 'POST');
    $reviewRequest->setUserResolver(fn () => $user);
    $token = $controller->review($reviewRequest)->getData(true)['token'];
    $request = Request::create('/clean', 'POST', ['token' => $token, 'groups' => ['private/wmi-seat-check'], 'confirmed' => true]);
    $other = Mockery::mock(User::class);
    $other->shouldReceive('isSuperAdmin')->andReturn(true);
    $other->shouldReceive('getAuthIdentifier')->andReturn(101);
    $request->setUserResolver(fn () => $other);
    expect(fn () => $controller->clean($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(is_file($this->cleanupRoot.'/private/wmi-seat-check/old.txt'))->toBeTrue();
    $request->setUserResolver(fn () => $user);
    expect($controller->clean($request)->getData(true)['deleted'])->toBe(1);
    expect(fn () => $controller->clean($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $denied = Mockery::mock(User::class);
    $denied->shouldReceive('isSuperAdmin')->andReturn(false);
    $denied->shouldReceive('hasPermission')->andReturn(false);
    $reviewRequest->setUserResolver(fn () => $denied);
    expect(fn () => $controller->review($reviewRequest))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
