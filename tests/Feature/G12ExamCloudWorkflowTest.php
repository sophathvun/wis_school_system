<?php

use App\Models\{G12ExamFile, User};
use App\Services\{G12ExamDocumentReader, G12NationalExamFiles, G12NationalExams, IdriveUploadSync, RenameG12CertificateFiles};
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

beforeEach(function () {
    createG12NationalSchema();
    Storage::fake('public'); Storage::fake('idrive_documents');
    config(['g12_exam_storage.cloud_serve' => true, 'filesystems.disks.idrive_documents.key' => 'key',
        'filesystems.disks.idrive_documents.secret' => 'secret']);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    $this->user = User::find(1);
    $this->record = app(G12NationalExams::class)->save($this->user, g12ExamData());
    $this->file = app(G12NationalExamFiles::class)->store($this->user, $this->record, 'soft_certificate', g12PhotoBytes(), 'scan.png');
    $this->syncFile = function (G12ExamFile $file) {
        $sync = app(IdriveUploadSync::class);
        foreach (array_filter([$file->path, $file->thumbnail_path]) as $path) {
            $source = ['key' => 'private/'.$path, 'absolute' => Storage::disk('local')->path($path)];
            $sync->copy($sync->scope(), $source, $sync->describe($source));
        }
    };
});

it('renames cloud-only certificates and verifies both new cloud objects before switching paths', function () {
    $disk = Storage::disk('local');
    $old = [];
    foreach (['path' => 'legacy.webp', 'thumbnail_path' => 'legacy_thumbnail.webp'] as $column => $name) {
        $path = dirname($this->file->$column).'/'.$name;
        $disk->move($this->file->$column, $path);
        $this->file->$column = $path; $old[$column] = $path;
    }
    $this->file->save(); ($this->syncFile)($this->file);
    $master = $disk->get($this->file->path); $thumb = $disk->get($this->file->thumbnail_path);
    $disk->delete(array_values($old));
    $renamer = app(RenameG12CertificateFiles::class);
    $preview = $renamer->run();
    expect($preview['blockers'])->toBeEmpty()->and($preview['changes'])->toHaveCount(1);
    $renamer->run(true, $this->user->id, 1);
    $fresh = $this->file->fresh();
    expect($fresh->path)->not->toBe($old['path']);
    foreach ($old as $path) Storage::disk('idrive_documents')->assertExists('private/'.$path);
    $disk->delete([$fresh->path, $fresh->thumbnail_path]);
    expect(app(G12ExamDocumentReader::class)->verifiedCloudBytes($fresh))->toBe($master)
        ->and(app(G12ExamDocumentReader::class)->verifiedCloudBytes($fresh, true))->toBe($thumb);
});

it('blocks corrupt cloud-only sources without changing database paths', function () {
    ($this->syncFile)($this->file);
    Storage::disk('local')->delete([$this->file->path, $this->file->thumbnail_path]);
    Storage::disk('idrive_documents')->put('private/'.$this->file->path, 'corrupt');
    $renamer = app(RenameG12CertificateFiles::class);
    expect($renamer->run()['blockers'])->not->toBeEmpty();
    expect(fn () => $renamer->run(true, $this->user->id, 1))->toThrow(RuntimeException::class, 'Rename blocked');
    expect($this->file->fresh()->path)->toBe($this->file->path);
});

it('rolls back rename mappings when a conflicting cloud destination cannot be verified', function () {
    $disk = Storage::disk('local');
    $target = $this->file->path;
    $legacy = dirname($target).'/legacy.webp';
    $disk->move($target, $legacy); $this->file->update(['path' => $legacy]);
    Storage::disk('idrive_documents')->put('private/'.$target, 'unowned-conflict');
    expect(fn () => app(RenameG12CertificateFiles::class)->run(true, $this->user->id, 1))->toThrow(RuntimeException::class, 'cloud copy');
    expect($this->file->fresh()->path)->toBe($legacy)
        ->and(Storage::disk('idrive_documents')->get('private/'.$target))->toBe('unowned-conflict');
    $disk->assertExists($legacy); $disk->assertMissing($target);
});

it('keeps cloud-only older versions readable while new uploads await sync and deduplicates repeat uploads', function () {
    ($this->syncFile)($this->file);
    Storage::disk('local')->delete([$this->file->path, $this->file->thumbnail_path]);
    $reader = app(G12ExamDocumentReader::class);
    $older = $reader->bytes($this->file);
    $store = app(G12NationalExamFiles::class);
    $same = $store->store($this->user, $this->record, 'soft_certificate', g12PhotoBytes(), 'repeat.png');
    expect($same->id)->toBe($this->file->id)->and($reader->bytes($same))->toBe($older);
    $new = $store->store($this->user, $this->record, 'soft_certificate', g12PhotoBytes(40), 'new.png', true);
    expect($new->id)->not->toBe($same->id)
        ->and($reader->verifiedCloudBytes($new))->toBeNull()
        ->and($reader->bytes($new))->toBe(Storage::disk('local')->get($new->path))
        ->and($reader->bytes($same))->toBe($older);
    ($this->syncFile)($new);
    Storage::disk('local')->delete([$new->path, $new->thumbnail_path]);
    expect($reader->verifiedCloudBytes($new))->not->toBeNull()
        ->and($reader->bytes($same))->toBe($older)
        ->and(G12ExamFile::count())->toBe(2);
});
