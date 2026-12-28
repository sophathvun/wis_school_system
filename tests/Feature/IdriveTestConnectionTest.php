<?php

use App\Http\Controllers\IdriveTestController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['cache.default' => 'array', 'filesystems.disks.idrive_test.key' => 'test-key', 'filesystems.disks.idrive_test.secret' => 'test-secret']);
    Storage::fake('idrive_test');
    $this->idriveController = new IdriveTestController;
    $this->idriveUser = Mockery::mock(User::class);
    $this->idriveUser->shouldReceive('isSuperAdmin')->andReturn(true);
    $this->idriveUser->shouldReceive('getAuthIdentifier')->andReturn(12);
    $this->idriveRequest = function (array $input = [], array $files = []) {
        $request = Request::create('/test', 'POST', $input, [], $files);
        $request->setUserResolver(fn () => $this->idriveUser);
        return $request;
    };
});

it('writes verifies and removes only a private probe object', function () {
    Storage::disk('idrive_test')->put('existing-school-document.pdf', 'keep');
    $result = $this->idriveController->probe(($this->idriveRequest)());
    expect($result->getStatusCode())->toBe(200)->and($result->getData(true)['elapsed_ms'])->toBeGreaterThanOrEqual(0)
        ->and(Storage::disk('idrive_test')->allFiles())->toBe(['existing-school-document.pdf']);
});

it('uploads verifies views downloads and removes a private sample without touching existing files', function () {
    $request = ($this->idriveRequest)([], ['file' => UploadedFile::fake()->image('sample.png', 20, 20)]);
    $result = $this->idriveController->upload($request);
    expect($result->getStatusCode())->toBe(200);
    $files = $this->idriveController->index(($this->idriveRequest)())->getData()['files'];
    expect($files)->toHaveCount(1);
    $file = array_values($files)[0];
    expect($file['key'])->toStartWith('wis-sis-connection-tests/12/');
    // Windows' local fake cannot represent S3 ACLs; validate the write options separately.
    if (DIRECTORY_SEPARATOR !== '\\') expect(Storage::disk('idrive_test')->getVisibility($file['key']))->toBe('private');
    $view = $this->idriveController->download(($this->idriveRequest)(), $file['id']);
    expect($view->headers->get('Content-Type'))->toBe('image/png')
        ->and($view->headers->get('Content-Disposition'))->toContain('inline')
        ->and($view->headers->get('Cache-Control'))->toContain('no-store')
        ->and($view->getContent())->toBe(Storage::disk('idrive_test')->get($file['key']));
    $download = $this->idriveController->download(($this->idriveRequest)(['download' => 1]), $file['id']);
    expect($download->headers->get('Content-Disposition'))->toContain('attachment');
    $this->idriveController->delete(($this->idriveRequest)(), $file['id']);
    expect(Storage::disk('idrive_test')->allFiles())->toBe([]);
});

it('denies unprivileged users and isolates test files by administrator', function () {
    $this->idriveController->upload(($this->idriveRequest)([], ['file' => UploadedFile::fake()->image('sample.png')]));
    $file = array_values($this->idriveController->index(($this->idriveRequest)())->getData()['files'])[0];
    $other = Mockery::mock(User::class);
    $other->shouldReceive('isSuperAdmin')->andReturn(true);
    $other->shouldReceive('getAuthIdentifier')->andReturn(99);
    $request = ($this->idriveRequest)();
    $request->setUserResolver(fn () => $other);
    expect(fn () => $this->idriveController->download($request, $file['id']))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $this->idriveController->delete($request, $file['id']))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $denied = Mockery::mock(User::class);
    $denied->shouldReceive('isSuperAdmin')->andReturn(false);
    $denied->shouldReceive('hasPermission')->andReturn(false);
    $request->setUserResolver(fn () => $denied);
    expect(fn () => $this->idriveController->probe($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(Storage::disk('idrive_test')->exists($file['key']))->toBeTrue();
});

it('refuses missing credentials invalid file types and oversized test files', function () {
    config(['filesystems.disks.idrive_test.secret' => '']);
    expect(fn () => $this->idriveController->probe(($this->idriveRequest)()))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    config(['filesystems.disks.idrive_test.secret' => 'test-secret']);
    foreach ([UploadedFile::fake()->create('bad.html', 1, 'text/html'), UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')] as $file) {
        expect(fn () => $this->idriveController->upload(($this->idriveRequest)([], ['file' => $file])))->toThrow(\Illuminate\Validation\ValidationException::class);
    }
    expect(Storage::disk('idrive_test')->allFiles())->toBe([]);
});

it('does not expose access keys or raw provider errors in failed responses', function () {
    $disk = Mockery::mock();
    $disk->shouldReceive('put')->withArgs(function ($key, $bytes, $options) {
        expect($options['visibility'])->toBe('private');
        return true;
    })->andThrow(new RuntimeException('test-secret provider signed URL'));
    $disk->shouldReceive('delete')->andReturn(true);
    Storage::shouldReceive('disk')->with('idrive_test')->andReturn($disk);
    $result = $this->idriveController->probe(($this->idriveRequest)());
    expect($result->getStatusCode())->toBe(502)->and($result->getContent())->not->toContain('test-secret', 'signed URL');
});
