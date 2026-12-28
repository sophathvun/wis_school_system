<?php

use App\Services\DatabaseBackupService;
use App\Http\Controllers\DatabaseBackupController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->usageDirectory = storage_path('framework/testing/backup-usage-'.bin2hex(random_bytes(6)));
    File::ensureDirectoryExists($this->usageDirectory.'/public');
    file_put_contents($this->usageDirectory.'/public/photo.jpg', 'photo');
    file_put_contents($this->usageDirectory.'/document.pdf', 'document');
    $this->usageService = new class($this->usageDirectory) extends DatabaseBackupService {
        public function __construct(private string $path) {}
        protected function applicationStoragePath(): string { return $this->path; }
    };
});

afterEach(function () { File::deleteDirectory($this->usageDirectory); });

it('reports server capacity and application file usage for the backup page', function () {
    $usage = $this->usageService->storageUsage();

    expect($usage)
        ->toHaveKeys(['total', 'used', 'available', 'used_percent', 'application_bytes', 'application_files'])
        ->and($usage['total'])->toBeGreaterThan(0)
        ->and($usage['available'])->toBeGreaterThanOrEqual(0)
        ->and($usage['used'])->toBe($usage['total'] - $usage['available'])
        ->and($usage['used_percent'])->toBeGreaterThanOrEqual(0)
        ->and($usage['used_percent'])->toBeLessThanOrEqual(100)
        ->and($usage['application_bytes'])->toBe(13)
        ->and($usage['application_files'])->toBe(2);
});

it('opens with cheap capacity data and retains calculated usage beyond the old five minute expiry', function () {
    $cold = $this->usageService->storageOverview();
    expect($cold['application_bytes'])->toBeNull()->and($cold['total'])->toBeGreaterThan(0);
    $this->usageService->storageUsage();
    file_put_contents($this->usageDirectory.'/new.txt', 'new');
    $this->travel(10)->minutes();
    $cached = $this->usageService->storageOverview();
    expect($cached['application_bytes'])->toBe(13)->and($cached['application_files'])->toBe(2)
        ->and($cached['measured_at'])->not->toBeNull();
    $this->usageService->clearStorageUsageCache();
    $fresh = $this->usageService->storageUsage();
    expect($fresh['application_bytes'])->toBe(16)->and($fresh['application_files'])->toBe(3);
    $this->travelBack();
});

it('never calls the recursive usage scan when opening the backup page', function () {
    Storage::fake('local');
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $request = Request::create('/settings/database-backups');
    $request->setUserResolver(fn () => $user);
    $service = Mockery::mock(DatabaseBackupService::class);
    $service->shouldReceive('normalizeMisplacedBackups')->once();
    $service->shouldReceive('storageOverview')->once()->andReturn($this->usageService->storageOverview());
    $service->shouldNotReceive('storageUsage');
    $response = (new DatabaseBackupController($service))->index($request);
    expect($response->getData()['storageUsage']['application_bytes'])->toBeNull();
});

it('checks view permissions before running an explicit file usage scan', function () {
    $user = Mockery::mock(User::class);
    $user->shouldReceive('isSuperAdmin')->andReturn(false);
    $user->shouldReceive('hasPermission')->andReturn(false);
    $request = Request::create('/settings/database-backups/storage-usage', 'POST');
    $request->setUserResolver(fn () => $user);
    $service = Mockery::mock(DatabaseBackupService::class);
    $service->shouldNotReceive('clearStorageUsageCache');
    $service->shouldNotReceive('storageUsage');
    expect(fn () => (new DatabaseBackupController($service))->storageUsage($request))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
