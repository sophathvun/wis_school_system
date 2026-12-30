<?php

use App\Http\Controllers\DatabaseBackupController;
use App\Models\User;
use App\Services\{DatabaseBackupService, IdriveStorageUsage};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    config(['cache.default' => 'array', 'backups.idrive_storage_limit_bytes' => null,
        'filesystems.disks.idrive_documents' => ['key' => 'key', 'secret' => 'secret', 'bucket' => 'test-bucket',
            'region' => 'test-region', 'endpoint' => 'https://storage.example.test']]);
    $this->usage = new class extends IdriveStorageUsage {
        public array $results = [];
        public array $cursors = [];
        protected function listPage(?string $continuation): array {
            $this->cursors[] = $continuation;
            $result = array_shift($this->results);
            if ($result instanceof Throwable) throw $result;
            return $result;
        }
    };
});

it('opens without cloud requests and leaves capacity unknown unless explicitly configured', function () {
    $overview = $this->usage->overview();
    expect($overview['configured'])->toBeTrue()->and($overview['bytes'])->toBeNull()
        ->and($overview['limit'])->toBeNull()->and($overview['available'])->toBeNull()->and($this->usage->cursors)->toBe([]);
    config(['filesystems.disks.idrive_documents.secret' => '']);
    expect($this->usage->overview()['configured'])->toBeFalse();
});

it('counts current objects over multiple pages without publishing partial totals and handles repeated completion', function () {
    $this->usage->results = [
        ['Contents' => [['Size' => 10], ['Size' => 0]], 'IsTruncated' => true, 'NextContinuationToken' => 'private-provider-cursor'],
        ['Contents' => [['Size' => 15]], 'IsTruncated' => false],
    ];
    $first = $this->usage->page(42);
    expect($first['complete'])->toBeFalse()->and($first['bytes'])->toBe(10)
        ->and($this->usage->overview()['bytes'])->toBeNull()->and(json_encode($first))->not->toContain('private-provider-cursor', 'test-bucket', 'secret');
    $last = $this->usage->page(42, $first['scan']);
    expect($last['complete'])->toBeTrue()->and($last['bytes'])->toBe(25)->and($last['objects'])->toBe(3)
        ->and($this->usage->overview()['bytes'])->toBe(25)->and($last['measured_at'])->not->toBeNull();
    expect($this->usage->page(42, $first['scan'])['bytes'])->toBe(25)
        ->and($this->usage->cursors)->toBe([null, 'private-provider-cursor']);
});

it('binds continuation to the user destination and expiry', function () {
    $this->usage->results = [['IsTruncated' => true, 'NextContinuationToken' => 'next']];
    $first = $this->usage->page(42);
    expect(fn () => $this->usage->page(43, $first['scan']))->toThrow(InvalidArgumentException::class);
    config(['filesystems.disks.idrive_documents.bucket' => 'changed']);
    expect(fn () => $this->usage->page(42, $first['scan']))->toThrow(InvalidArgumentException::class);
    config(['filesystems.disks.idrive_documents.bucket' => 'test-bucket']);
    $this->travel(16)->minutes();
    expect(fn () => $this->usage->page(42, $first['scan']))->toThrow(InvalidArgumentException::class);
    $this->travelBack();
    expect($this->usage->cursors)->toHaveCount(1);
});

it('counts decimal string sizes returned by S3 alongside integer sizes', function () {
    $this->usage->results = [
        ['Contents' => [['Size' => '224518'], ['Size' => '0000']], 'IsTruncated' => true, 'NextContinuationToken' => 'next'],
        ['Contents' => [['Size' => '880450'], ['Size' => 12]], 'IsTruncated' => false],
    ];
    $first = $this->usage->page(42);
    $last = $this->usage->page(42, $first['scan']);
    expect($last['complete'])->toBeTrue()->and($last['bytes'])->toBe(1104980)
        ->and($last['objects'])->toBe(4)->and($this->usage->overview()['bytes'])->toBe(1104980);
});

it('rejects malformed or overflowing sizes without replacing completed totals', function ($size) {
    $this->usage->results = [
        ['Contents' => [['Size' => 12]], 'IsTruncated' => false],
        ['Contents' => [['Size' => $size]], 'IsTruncated' => false],
    ];
    $this->usage->page(42);
    expect(fn () => $this->usage->page(42))->toThrow(RuntimeException::class, 'Invalid cloud object size.');
    expect($this->usage->overview()['bytes'])->toBe(12);
})->with(['negative' => '-1', 'fraction' => '1.5', 'exponent' => '1e3', 'space' => ' 12',
    'empty' => '', 'overflow' => (string) PHP_INT_MAX.'0', 'float' => 12.0, 'boolean' => true, 'missing' => null]);

it('accepts the largest integer string but rejects overflow while adding objects', function () {
    $this->usage->results = [
        ['Contents' => [['Size' => (string) PHP_INT_MAX]], 'IsTruncated' => false],
        ['Contents' => [['Size' => (string) PHP_INT_MAX], ['Size' => '1']], 'IsTruncated' => false],
    ];
    expect($this->usage->page(42)['bytes'])->toBe(PHP_INT_MAX);
    expect(fn () => $this->usage->page(42))->toThrow(RuntimeException::class, 'Invalid cloud object size.');
    expect($this->usage->overview()['bytes'])->toBe(PHP_INT_MAX);
});

it('retains the last completed result on listing failures and calculates optional budget estimates', function () {
    config(['backups.idrive_storage_limit_bytes' => '100']);
    $this->usage->results = [['Contents' => [['Size' => 125]], 'IsTruncated' => false], new RuntimeException('private provider details')];
    $last = $this->usage->page(42);
    expect($last['available'])->toBe(0)->and($last['used_percent'])->toBe(125.0);
    expect(fn () => $this->usage->page(42))->toThrow(RuntimeException::class);
    expect($this->usage->overview()['bytes'])->toBe(125);
    config(['filesystems.disks.idrive_documents.key' => 'new-account-key']);
    expect($this->usage->overview()['bytes'])->toBeNull();
});

it('reports an empty bucket as zero and rejects invalid listing sizes and cursors', function () {
    $this->usage->results = [['IsTruncated' => false], ['Contents' => [['Size' => -1]]], ['IsTruncated' => true]];
    expect($this->usage->page(42)['objects'])->toBe(0)->and($this->usage->overview()['bytes'])->toBe(0);
    expect(fn () => $this->usage->page(42))->toThrow(RuntimeException::class);
    expect(fn () => $this->usage->page(42))->toThrow(RuntimeException::class);
    expect($this->usage->overview()['bytes'])->toBe(0);
});

it('prevents concurrent steps on the same token', function () {
    $this->usage->results = [['IsTruncated' => true, 'NextContinuationToken' => 'next']];
    $first = $this->usage->page(42);
    $lock = Cache::lock('idrive-usage:scan:'.$first['scan'].':lock', 45); $lock->get();
    try { expect(fn () => $this->usage->page(42, $first['scan']))->toThrow(InvalidArgumentException::class); }
    finally { $lock->release(); }
    expect($this->usage->cursors)->toHaveCount(1);
});

it('checks permission before cloud calculation and sanitizes provider errors', function () {
    $service = Mockery::mock(IdriveStorageUsage::class);
    app()->instance(IdriveStorageUsage::class, $service);
    $controller = new DatabaseBackupController(Mockery::mock(DatabaseBackupService::class));
    $denied = Mockery::mock(User::class); $denied->shouldReceive('isSuperAdmin')->andReturn(false);
    $denied->shouldReceive('hasPermission')->andReturn(false);
    $request = Request::create('/settings/database-backups/idrive-storage-usage', 'POST');
    $request->setUserResolver(fn () => $denied);
    expect(fn () => $controller->idriveStorageUsage($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $allowed = Mockery::mock(User::class); $allowed->shouldReceive('isSuperAdmin')->andReturn(true);
    $allowed->shouldReceive('getAuthIdentifier')->andReturn(42);
    $request->setUserResolver(fn () => $allowed);
    $service->shouldReceive('page')->once()->with(42, null)->andThrow(new RuntimeException('secret endpoint credential'));
    $response = $controller->idriveStorageUsage($request);
    expect($response->getStatusCode())->toBe(503)->and($response->getContent())->not->toContain('secret', 'credential')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('uses a metadata-only S3 listing request with bounded network timeouts', function () {
    $handler = new \Aws\MockHandler();
    $handler->append(new \Aws\Result(['Contents' => [['Key' => 'private/file.pdf', 'Size' => 12]], 'IsTruncated' => false]));
    $client = new \Aws\S3\S3Client(['version' => 'latest', 'region' => 'us-east-1',
        'credentials' => ['key' => 'test', 'secret' => 'test'], 'handler' => $handler]);
    $disk = new class($client) {
        public function __construct(private $client) {}
        public function getClient() { return $this->client; }
    };
    \Illuminate\Support\Facades\Storage::shouldReceive('disk')->once()->with('idrive_documents')->andReturn($disk);
    $result = (new IdriveStorageUsage())->page(42);
    $command = $handler->getLastCommand();
    expect($result['bytes'])->toBe(12)->and($command->getName())->toBe('ListObjectsV2')
        ->and($command['Bucket'])->toBe('test-bucket')->and($command['MaxKeys'])->toBe(1000)
        ->and($command['@http']['timeout'])->toBe(20);
});
