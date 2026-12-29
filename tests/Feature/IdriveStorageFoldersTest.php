<?php

use App\Services\IdriveStorageStaging;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_test');
    config(['filesystems.disks.idrive_test.key' => 'test-key', 'filesystems.disks.idrive_test.secret' => 'test-secret']);
    $this->storage = app(IdriveStorageStaging::class);
});

it('preserves public folder names and filenames and keeps all objects private', function () {
    Storage::disk('public')->put('student_photos/Student Name.webp', 'portrait');
    Storage::disk('public')->put('student-documents/original.pdf', 'document');
    $plan = $this->storage->folderPlan('public', ['student_photos', 'student-documents']);
    expect(array_column($plan['files'], 'object_key'))->toBe([
        'public/student-documents/original.pdf', 'public/student_photos/Student Name.webp',
    ]);
    expect($this->storage->copy($plan)['copied'])->toBe(2);
    foreach ($plan['files'] as $file) {
        expect(Storage::disk('idrive_test')->get($file['object_key']))->toBe(Storage::disk('public')->get($file['path']));
        if (DIRECTORY_SEPARATOR !== '\\') expect(Storage::disk('idrive_test')->getVisibility($file['object_key']))->toBe('private');
    }
});

it('maps the private root correctly without dropping a real nested private folder', function () {
    Storage::disk('local')->put('private/student-support/one.pdf', 'private document');
    $plan = $this->storage->folderPlan('private', ['private/student-support']);
    expect($plan['disk'])->toBe('local')->and($plan['files'][0]['object_key'])->toBe('private/private/student-support/one.pdf');
    $this->storage->copy($plan);
    expect(Storage::disk('idrive_test')->get('private/private/student-support/one.pdf'))->toBe('private document');
    Storage::disk('local')->assertExists('private/student-support/one.pdf');
});

it('previews through the command without cloud access and verifies repeated copies', function () {
    Storage::disk('public')->put('images/logo.png', 'logo');
    $this->artisan('idrive:copy-folders', ['folder' => 'public', '--path' => ['images/logo.png']])->assertSuccessful();
    Storage::disk('idrive_test')->assertDirectoryEmpty('/');
    $this->artisan('idrive:copy-folders', ['folder' => 'public', '--path' => ['images/logo.png'], '--copy' => true])->assertSuccessful();
    $this->artisan('idrive:copy-folders', ['folder' => 'public', '--path' => ['images/logo.png'], '--copy' => true])
        ->expectsOutputToContain('0 copied, 1 already present')->assertSuccessful();
});

it('preserves differing cloud objects active legacy paths and unrelated data', function () {
    Storage::disk('public')->put('images/logo.png', 'new');
    Storage::disk('idrive_test')->put('public/images/logo.png', 'existing');
    Storage::disk('idrive_test')->put('student-documents/active.pdf', 'active record');
    Storage::disk('idrive_test')->put('student-photos/active.webp', 'active photo');
    $this->artisan('idrive:copy-folders', ['folder' => 'public', '--path' => ['images/logo.png'], '--copy' => true])->assertFailed();
    expect(Storage::disk('idrive_test')->get('public/images/logo.png'))->toBe('existing')
        ->and(Storage::disk('idrive_test')->get('student-documents/active.pdf'))->toBe('active record')
        ->and(Storage::disk('idrive_test')->get('student-photos/active.webp'))->toBe('active photo')
        ->and(Storage::disk('public')->get('images/logo.png'))->toBe('new');
});

it('rejects invalid source folders traversal empty root selections and missing files', function () {
    foreach ([['local', ['documents']], ['private', []], ['public', ['../private']], ['public', ['.']], ['public', ['missing']]] as [$folder, $paths]) {
        expect(fn () => $this->storage->folderPlan($folder, $paths))->toThrow(RuntimeException::class);
    }
    Storage::disk('idrive_test')->assertDirectoryEmpty('/');
});

it('sends private ACLs even when the object key starts with public', function () {
    Storage::disk('public')->put('images/logo.png', 'logo');
    $plan = $this->storage->folderPlan('public', ['images/logo.png']);
    $public = Storage::disk('public');
    $remote = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $remote->shouldReceive('exists')->with('public/images/logo.png')->once()->andReturn(false);
    $remote->shouldReceive('writeStream')->once()->withArgs(fn ($key, $stream, $options) => $key === 'public/images/logo.png'
        && is_resource($stream) && $options['visibility'] === 'private')->andReturn(true);
    $remote->shouldReceive('readStream')->with('public/images/logo.png')->once()->andReturnUsing(function () {
        $stream = fopen('php://temp', 'w+b'); fwrite($stream, 'logo'); rewind($stream); return $stream;
    });
    Storage::shouldReceive('disk')->with('public')->andReturn($public);
    Storage::shouldReceive('disk')->with('idrive_test')->andReturn($remote);
    expect($this->storage->copy($plan)['copied'])->toBe(1);
});
