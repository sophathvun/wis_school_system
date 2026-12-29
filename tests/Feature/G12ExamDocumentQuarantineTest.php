<?php

use App\Models\{G12ExamFile, User};
use App\Services\{G12ExamDocumentQuarantine, G12ExamDocumentReader, G12NationalExamFiles, G12NationalExams, IdriveUploadSync};
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

beforeEach(function () {
    createG12NationalSchema();
    Storage::fake('public'); Storage::fake('idrive_documents');
    config(['g12_exam_storage.cloud_serve' => true, 'filesystems.disks.idrive_documents.key' => 'key',
        'filesystems.disks.idrive_documents.secret' => 'secret']);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    $this->recoveryRoot = storage_path('framework/testing/g12-quarantine-'.Str::uuid());
    $this->quarantine = new class($this->recoveryRoot) extends G12ExamDocumentQuarantine {
        public function __construct(private string $testRoot) {}
        public function root(): string { return $this->testRoot; }
    };
    app()->instance(G12ExamDocumentQuarantine::class, $this->quarantine);
    $user = User::find(1);
    $record = app(G12NationalExams::class)->save($user, g12ExamData());
    $this->examFile = app(G12NationalExamFiles::class)->store($user, $record, 'soft_certificate', g12PhotoBytes(), 'certificate.png');
    $sync = app(IdriveUploadSync::class);
    foreach ([$this->examFile->path, $this->examFile->thumbnail_path] as $path) {
        $source = ['key' => 'private/'.$path, 'absolute' => Storage::disk('local')->path($path)];
        $sync->copy($sync->scope(), $source, $sync->describe($source));
    }
});

afterEach(function () {
    if (isset($this->recoveryRoot) && str_starts_with($this->recoveryRoot, storage_path('framework/testing/g12-quarantine-'))
        && !is_link($this->recoveryRoot)) File::deleteDirectory($this->recoveryRoot);
});

it('previews without moving files then stages one pair and restores it without changing cloud or database', function () {
    $file = $this->examFile;
    $before = $file->fresh()->getAttributes();
    $receipts = DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g12-exams:stage-local-document', ['--id' => $file->id])->expectsOutputToContain('Preview only')->assertSuccessful();
    expect(is_dir($this->recoveryRoot))->toBeFalse();
    $master = Storage::disk('local')->get($file->path);
    $thumb = Storage::disk('local')->get($file->thumbnail_path);
    $run = $this->quarantine->stage($file->id);
    Storage::disk('local')->assertMissing([$file->path, $file->thumbnail_path]);
    expect(app(G12ExamDocumentReader::class)->bytes($file))->toBe($master)
        ->and(app(G12ExamDocumentReader::class)->bytes($file, true))->toBe($thumb)
        ->and(File::get($this->recoveryRoot.'/'.$run.'/master.bin'))->toBe($master)
        ->and($file->fresh()->getAttributes())->toBe($before)
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($receipts);
    $this->artisan('g12-exams:stage-local-document', ['--restore' => $run])->assertSuccessful();
    $this->quarantine->restore($run); // Idempotent.
    expect(Storage::disk('local')->get($file->path))->toBe($master)
        ->and(Storage::disk('local')->get($file->thumbnail_path))->toBe($thumb)
        ->and(Storage::disk('idrive_documents')->get('private/'.$file->path))->toBe($master);
});

it('builds an exact all-record cleanup preview without moving files or writing manifests', function () {
    $before = $this->examFile->fresh()->getAttributes();
    $this->artisan('g12-exams:preview-local-cleanup', ['--all' => true])
        ->expectsOutputToContain('Cleanup preview: 1 document records; 2 local files;')
        ->expectsOutputToContain('Review fingerprint:')
        ->expectsOutputToContain('Reached the end')->assertSuccessful();
    expect($this->examFile->fresh()->getAttributes())->toBe($before)
        ->and(is_dir($this->recoveryRoot))->toBeFalse();
    Storage::disk('local')->assertExists([$this->examFile->path, $this->examFile->thumbnail_path]);
});

it('withholds a completed cleanup preview when fresh verification fails', function () {
    Storage::disk('idrive_documents')->put('private/'.$this->examFile->thumbnail_path, 'bad');
    $this->artisan('g12-exams:preview-local-cleanup', ['--all' => true])
        ->expectsOutputToContain('Preview INCOMPLETE')->assertFailed();
    Storage::disk('local')->assertExists([$this->examFile->path, $this->examFile->thumbnail_path]);
    $this->artisan('g12-exams:preview-local-cleanup', ['--limit' => 101])->assertFailed();
});

it('refuses corrupt cloud bytes before moving either local copy', function () {
    Storage::disk('idrive_documents')->put('private/'.$this->examFile->thumbnail_path, 'wrong');
    $this->artisan('g12-exams:stage-local-document', ['--id' => $this->examFile->id, '--stage' => true])->assertFailed();
    Storage::disk('local')->assertExists([$this->examFile->path, $this->examFile->thumbnail_path]);
    expect(is_dir($this->recoveryRoot))->toBeFalse();
});

it('blocks disabled cloud serving and paths shared by another G12 file', function () {
    config(['g12_exam_storage.cloud_serve' => false]);
    expect(fn () => $this->quarantine->stage($this->examFile->id))->toThrow(RuntimeException::class);
    config(['g12_exam_storage.cloud_serve' => true]);
    $shared = $this->examFile->replicate();
    $shared->path .= '.other'; $shared->thumbnail_path = $this->examFile->path; $shared->save();
    expect(fn () => $this->quarantine->stage($this->examFile->id))->toThrow(RuntimeException::class, 'shared');
    Storage::disk('local')->assertExists([$this->examFile->path, $this->examFile->thumbnail_path]);
});

it('does not overwrite a different restore destination or move the other copy first', function () {
    $run = $this->quarantine->stage($this->examFile->id);
    Storage::disk('local')->put($this->examFile->thumbnail_path, 'new-content');
    expect(fn () => $this->quarantine->restore($run))->toThrow(RuntimeException::class, 'Destination differs');
    Storage::disk('local')->assertMissing($this->examFile->path);
    expect(Storage::disk('local')->get($this->examFile->thumbnail_path))->toBe('new-content');
});

it('refuses recovery if database mapping or saved bytes changed', function () {
    $run = $this->quarantine->stage($this->examFile->id);
    $this->examFile->update(['sha256' => hash('sha256', 'changed')]);
    expect(fn () => $this->quarantine->restore($run))->toThrow(RuntimeException::class, 'mapping changed');
    $this->examFile->update(['sha256' => hash_file('sha256', $this->recoveryRoot.'/'.$run.'/master.bin')]);
    File::put($this->recoveryRoot.'/'.$run.'/thumbnail.bin', 'wrong');
    expect(fn () => $this->quarantine->restore($run))->toThrow(RuntimeException::class, 'Recovery bytes differ');
    Storage::disk('local')->assertMissing([$this->examFile->path, $this->examFile->thumbnail_path]);
});

it('recovers a planned run interrupted after moving only one copy', function () {
    $run = $this->quarantine->stage($this->examFile->id);
    $directory = $this->recoveryRoot.'/'.$run;
    rename($directory.'/thumbnail.bin', Storage::disk('local')->path($this->examFile->thumbnail_path));
    $state = json_decode(File::get($directory.'/manifest.json'), true);
    $state['status'] = 'planned';
    File::put($directory.'/manifest.json', json_encode($state));
    $this->quarantine->restore($run);
    Storage::disk('local')->assertExists([$this->examFile->path, $this->examFile->thumbnail_path]);
});

it('rejects traversal paths and invalid command combinations without moving files', function () {
    $file = $this->examFile;
    $file->update(['path' => 'g12_national_exam_documents/../other.txt']);
    expect(fn () => $this->quarantine->stage($file->id))->toThrow(RuntimeException::class);
    $this->artisan('g12-exams:stage-local-document', ['--id' => $file->id, '--restore' => 'bad'])->assertFailed();
    $this->artisan('g12-exams:stage-local-document', ['--restore' => '../bad'])->assertFailed();
});
