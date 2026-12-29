<?php

use App\Services\IdriveUploadSync;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_documents');
    config(['filesystems.disks.idrive_documents.key' => 'key', 'filesystems.disks.idrive_documents.secret' => 'secret',
        'idrive_uploads.enabled' => false]);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    $this->sync = app(IdriveUploadSync::class);
});

it('reports largest retained folders read-only and distinguishes missing receipts and size changes', function () {
    Storage::disk('public')->put('chat/attachments/a.txt', str_repeat('a', 500));
    Storage::disk('local')->put('exams/certificate.pdf', str_repeat('b', 2000));
    Storage::disk('local')->put('idrive-photo-bulk/progress.json', 'excluded');
    $this->artisan('idrive:sync-uploads', ['--copy' => true])->assertSuccessful();
    Storage::disk('public')->put('chat/attachments/a.txt', 'short');
    Storage::disk('public')->put('chat/attachments/new.txt', 'new');
    $before = DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('idrive:upload-folder-usage')->expectsTable(
        ['Retained folder', 'Files', 'Local MiB', 'Receipt + same size', 'Missing receipt/size differs'],
        [['private/exams', 1, '0.00', 1, 0], ['public/chat', 2, '0.00', 0, 2]]
    )->expectsOutputToContain('Retained files measured: 3')->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before);
    Storage::disk('public')->assertExists('chat/attachments/a.txt');
    $this->artisan('idrive:upload-folder-usage', ['--top' => 0])->assertFailed();
});

it('previews every retained upload type including native writes without touching cloud or source files', function () {
    Storage::disk('public')->put('chat/attachments/photo.jpg', 'photo');
    Storage::disk('local')->put('grade-skipping/attachments/proof.pdf', 'document');
    Storage::disk('local')->makeDirectory('stuimages_g12_national_exam/2026');
    file_put_contents(Storage::disk('local')->path('stuimages_g12_national_exam/2026/photo.jpg'), 'native');
    Storage::disk('local')->put('idrive-photo-bulk/progress.json', 'checkpoint');
    Storage::disk('local')->put('student-photo-ai/venv/runtime.dll', 'runtime');
    $this->artisan('idrive:sync-uploads')->expectsOutputToContain('Scanned: 3;')->assertSuccessful();
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    expect(DB::table('idrive_upload_receipts')->count())->toBe(0);
    $this->artisan('idrive:sync-uploads', ['--copy' => true])->assertSuccessful();
    expect(Storage::disk('idrive_documents')->get('public/chat/attachments/photo.jpg'))->toBe('photo')
        ->and(Storage::disk('idrive_documents')->get('private/grade-skipping/attachments/proof.pdf'))->toBe('document')
        ->and(Storage::disk('idrive_documents')->get('private/stuimages_g12_national_exam/2026/photo.jpg'))->toBe('native');
    Storage::disk('idrive_documents')->assertMissing('private/student-photo-ai/venv/runtime.dll');
    Storage::disk('public')->assertExists('chat/attachments/photo.jpg');
    expect(DB::table('idrive_upload_receipts')->count())->toBe(3);
    $this->artisan('idrive:sync-uploads', ['--copy' => true])->expectsOutputToContain('unchanged receipts: 3')->assertSuccessful();
});

it('resumes bounded runs and retains prior cloud versions before syncing edits without cloud deletions', function () {
    Storage::disk('public')->put('branding/logo.png', 'first');
    Storage::disk('local')->put('support/document.pdf', 'second');
    $this->artisan('idrive:sync-uploads', ['--copy' => true, '--limit' => 1])->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->count())->toBe(1);
    $this->artisan('idrive:sync-uploads', ['--copy' => true, '--limit' => 1])->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->count())->toBe(2);
    Storage::disk('public')->put('branding/logo.png', 'updated');
    $this->artisan('idrive:sync-uploads', ['--copy' => true])->assertSuccessful();
    $history = 'wis-sis-upload-history/'.hash('sha256', 'public/branding/logo.png').'/'.hash('sha256', 'first');
    expect(Storage::disk('idrive_documents')->get($history))->toBe('first')
        ->and(Storage::disk('idrive_documents')->get('public/branding/logo.png'))->toBe('updated');
    Storage::disk('public')->delete('branding/logo.png');
    $this->artisan('idrive:sync-uploads', ['--copy' => true])->assertSuccessful();
    Storage::disk('idrive_documents')->assertExists('public/branding/logo.png');
});

it('reuses matching existing objects and refuses unknown conflicting cloud destinations', function () {
    Storage::disk('public')->put('student_photos/existing.webp', 'match');
    Storage::disk('idrive_documents')->put('public/student_photos/existing.webp', 'match');
    Storage::disk('local')->put('proofs/file.pdf', 'local');
    Storage::disk('idrive_documents')->put('private/proofs/file.pdf', 'different');
    $this->artisan('idrive:sync-uploads', ['--copy' => true])->assertFailed();
    expect(DB::table('idrive_upload_receipts')->count())->toBe(1)
        ->and(Storage::disk('idrive_documents')->get('private/proofs/file.pdf'))->toBe('different');
    Storage::disk('local')->assertExists('proofs/file.pdf');
});

it('refuses changed reviewed bytes and does not advance receipts before verification', function () {
    Storage::disk('public')->put('photos/a.png', 'initial');
    $file = iterator_to_array($this->sync->files())[0];
    $review = $this->sync->describe($file);
    Storage::disk('public')->put('photos/a.png', 'changed');
    expect(fn () => $this->sync->copy($this->sync->scope(), $file, $review))->toThrow(RuntimeException::class);
    expect(DB::table('idrive_upload_receipts')->count())->toBe(0);
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    $this->artisan('idrive:sync-uploads', ['--limit' => 0])->assertFailed();
    $this->artisan('idrive:sync-uploads', ['--wait' => 301])->assertFailed();
});

it('identifies lock contention without copying or unlocking the other worker', function () {
    Storage::disk('local')->makeDirectory('idrive-upload-sync');
    $lock = fopen(Storage::disk('local')->path('idrive-upload-sync/run.lock'), 'c');
    flock($lock, LOCK_EX | LOCK_NB);
    try {
        $this->artisan('idrive:sync-uploads', ['--copy' => true])
            ->expectsOutputToContain('Another upload sync is running. This invocation copied nothing.')->assertFailed();
        $second = fopen(Storage::disk('local')->path('idrive-upload-sync/run.lock'), 'c');
        try { expect(flock($second, LOCK_EX | LOCK_NB))->toBeFalse(); }
        finally { fclose($second); }
        expect(DB::table('idrive_upload_receipts')->count())->toBe(0);
        Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    } finally { flock($lock, LOCK_UN); fclose($lock); }
    $this->artisan('idrive:sync-uploads', ['--copy' => true, '--wait' => 1])->assertSuccessful();
});

it('does not record a successful receipt when cloud read-back is corrupt', function () {
    Storage::disk('public')->put('photos/a.png', 'original');
    $file = iterator_to_array($this->sync->files())[0];
    $review = $this->sync->describe($file);
    $scope = $this->sync->scope();
    $public = Storage::disk('public');
    $local = Storage::disk('local');
    $remote = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $remote->shouldReceive('exists')->with('public/photos/a.png')->once()->andReturn(false);
    $remote->shouldReceive('writeStream')->once()->andReturn(true);
    $remote->shouldReceive('readStream')->once()->andReturnUsing(function () {
        $stream = fopen('php://temp', 'w+'); fwrite($stream, 'corrupt'); rewind($stream); return $stream;
    });
    Storage::shouldReceive('disk')->with('idrive_documents')->andReturn($remote);
    Storage::shouldReceive('disk')->with('public')->andReturn($public);
    Storage::shouldReceive('disk')->with('local')->andReturn($local);
    expect(fn () => $this->sync->copy($scope, $file, $review))->toThrow(RuntimeException::class, 'verification failed');
    expect(DB::table('idrive_upload_receipts')->count())->toBe(0);
});
