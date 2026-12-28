<?php

use App\Services\IdriveStorageStaging;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Storage::fake('idrive_test');
    config(['filesystems.disks.idrive_test.key' => 'test-key',
        'filesystems.disks.idrive_test.secret' => 'test-secret']);
    $this->staging = new IdriveStorageStaging;
});

it('previews only selected files without contacting IDrive or changing originals', function () {
    Storage::disk('public')->put('selected/one.pdf', 'first');
    Storage::disk('public')->put('selected/nested/two.jpg', 'second');
    Storage::disk('public')->put('unselected/keep.pdf', 'untouched');
    $public = Storage::disk('public');
    Storage::shouldReceive('disk')->with('public')->andReturn($public);
    Storage::shouldReceive('disk')->with('idrive_test')->never();
    $plan = $this->staging->plan('public', ['selected', 'selected/one.pdf']);
    expect($plan['files'])->toHaveCount(2)
        ->and($plan['total_bytes'])->toBe(11)
        ->and($plan['files'][0]['path'])->toBe('selected/nested/two.jpg');
});

it('copies privately verifies bytes resumes and preserves changed versions and all originals', function () {
    $local = Storage::disk('local');
    $remote = Storage::disk('idrive_test');
    $local->put('documents/one.pdf', 'private-data');
    $local->put('documents/empty.pdf', '');
    $remote->put('unrelated-object', 'keep');
    $plan = $this->staging->plan('local', ['documents']);
    expect($this->staging->copy($plan))->toBe(['copied' => 2, 'already_verified' => 0, 'verified_bytes' => 12]);
    expect($this->staging->copy($plan)['already_verified'])->toBe(2);
    foreach ($plan['files'] as $file) {
        expect($remote->get($file['object_key']))->toBe($local->get($file['path']));
        if (DIRECTORY_SEPARATOR !== '\\') expect($remote->getVisibility($file['object_key']))->toBe('private');
    }
    $oldKey = $plan['files'][1]['object_key'];
    $local->put('documents/one.pdf', 'new-version');
    $updated = $this->staging->plan('local', ['documents/one.pdf']);
    $this->staging->copy($updated);
    expect($updated['files'][0]['object_key'])->not->toBe($oldKey)
        ->and($remote->get($oldKey))->toBe('private-data')
        ->and($remote->get('unrelated-object'))->toBe('keep')
        ->and($local->get('documents/one.pdf'))->toBe('new-version');
});

it('rejects traversal missing paths root selection and unsupported source disks', function () {
    foreach (['', '/', '.', '..', '../private', 'a/../b', 'a//b', 'C:/secret', 'a\\b', 'missing'] as $path) {
        expect(fn () => $this->staging->plan('public', [$path]))->toThrow(RuntimeException::class);
    }
    expect(fn () => $this->staging->plan('public', []))->toThrow(RuntimeException::class);
    expect(fn () => $this->staging->plan('idrive_test', ['documents']))->toThrow(RuntimeException::class);
});

it('stops before any remote writes if the batch exceeds the trial limit', function () {
    $path = Storage::disk('public')->path('oversized.bin');
    $handle = fopen($path, 'wb');
    ftruncate($handle, IdriveStorageStaging::MAX_BYTES + 1);
    fclose($handle);
    expect(fn () => $this->staging->plan('public', ['oversized.bin']))->toThrow(RuntimeException::class);
    Storage::disk('idrive_test')->assertDirectoryEmpty('/');
});

it('rejects excessive file counts and unreadable linked selections before staging', function () {
    for ($index = 0; $index <= IdriveStorageStaging::MAX_FILES; $index++) {
        Storage::disk('public')->put('many/'.$index.'.txt', '');
    }
    expect(fn () => $this->staging->plan('public', ['many']))->toThrow(RuntimeException::class, 'smaller batch');
    Storage::disk('idrive_test')->assertDirectoryEmpty('/');
});

it('rejects links including links within a selected folder', function () {
    $public = Storage::disk('public');
    $public->put('outside/keep.txt', 'keep');
    $public->makeDirectory('selected');
    $link = $public->path('selected/link.txt');
    if (!@symlink($public->path('outside/keep.txt'), $link)) {
        $this->markTestSkipped('This operating system account cannot create symlinks.');
    }
    try {
        expect(fn () => $this->staging->plan('public', ['selected']))->toThrow(RuntimeException::class, 'Linked');
        expect($public->get('outside/keep.txt'))->toBe('keep');
        Storage::disk('idrive_test')->assertDirectoryEmpty('/');
    } finally {
        unlink($link);
    }
});

it('detects changed sources and corrupted staged objects without overwriting either', function () {
    $local = Storage::disk('public');
    $local->put('one.pdf', 'original');
    $plan = $this->staging->plan('public', ['one.pdf']);
    $local->put('one.pdf', 'modified');
    expect(fn () => $this->staging->copy($plan))->toThrow(RuntimeException::class, 'changed after review');
    Storage::disk('idrive_test')->assertDirectoryEmpty('/');
    $local->put('one.pdf', 'original');
    Storage::disk('idrive_test')->put($plan['files'][0]['object_key'], 'corrupt');
    expect(fn () => $this->staging->copy($plan))->toThrow(RuntimeException::class, 'failed verification');
    expect(Storage::disk('idrive_test')->get($plan['files'][0]['object_key']))->toBe('corrupt')
        ->and($local->get('one.pdf'))->toBe('original');
});

it('writes private ACL options and does not expose provider errors through the command', function () {
    Storage::disk('public')->put('one.pdf', 'original');
    $public = Storage::disk('public');
    $remote = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $remote->shouldReceive('exists')->once()->andReturn(false);
    $remote->shouldReceive('writeStream')->once()->withArgs(fn ($key, $stream, $options) =>
        is_resource($stream) && $options['visibility'] === 'private')->andThrow(new RuntimeException('secret-signed-provider-url'));
    Storage::shouldReceive('disk')->with('idrive_test')->andReturn($remote);
    Storage::shouldReceive('disk')->with('public')->andReturn($public);
    $this->artisan('idrive:stage-storage', ['disk' => 'public', '--path' => ['one.pdf'], '--copy' => true])
        ->doesntExpectOutputToContain('secret-signed-provider-url')
        ->expectsOutputToContain('Staging stopped.')
        ->assertFailed();
});

it('emits a machine readable preview without configured credentials', function () {
    Storage::disk('public')->put('one.pdf', 'original');
    config(['filesystems.disks.idrive_test.key' => null]);
    $this->artisan('idrive:stage-storage', ['disk' => 'public', '--path' => ['one.pdf'], '--json' => true])
        ->expectsOutputToContain('"mode": "preview"')->assertSuccessful();
    $this->artisan('idrive:stage-storage', ['disk' => 'public', '--path' => ['one.pdf'], '--copy' => true])
        ->assertFailed();
});
