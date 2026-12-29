<?php

use App\Models\{G12ExamFile, User};
use App\Services\{G12DocumentLocalCleanup, G12ExamDocumentReader, G12NationalExamFiles, G12NationalExams, IdriveUploadSync};
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

beforeEach(function () {
    createG12NationalSchema(); Storage::fake('public'); Storage::fake('idrive_documents');
    config(['g12_exam_storage.cloud_serve' => true, 'filesystems.disks.idrive_documents.key' => 'key',
        'filesystems.disks.idrive_documents.secret' => 'secret']);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    $this->cleanupRoot = storage_path('framework/testing/g12-cleanup-'.Str::uuid());
    $this->cleanup = new class($this->cleanupRoot) extends G12DocumentLocalCleanup {
        public function __construct(private string $testRoot) {}
        public function root(): string { return $this->testRoot; }
    };
    app()->instance(G12DocumentLocalCleanup::class, $this->cleanup);
    $this->record = app(G12NationalExams::class)->save(User::find(1), g12ExamData());
    $this->file = app(G12NationalExamFiles::class)->store(User::find(1), $this->record, 'soft_certificate', g12PhotoBytes(), 'scan.png');
    $this->syncFile = function ($file) {
        $sync = app(IdriveUploadSync::class);
        foreach (array_filter([$file->path, $file->thumbnail_path]) as $path) {
            $source = ['key' => 'private/'.$path, 'absolute' => Storage::disk('local')->path($path)];
            $sync->copy($sync->scope(), $source, $sync->describe($source));
        }
    };
    ($this->syncFile)($this->file);
});

afterEach(function () {
    if (isset($this->cleanupRoot) && str_starts_with($this->cleanupRoot, storage_path('framework/testing/g12-cleanup-'))
        && !is_link($this->cleanupRoot)) File::deleteDirectory($this->cleanupRoot);
});

it('matches the existing full preview fingerprint and remains read-only by default', function () {
    $plan = $this->cleanup->plan($this->file->id);
    $this->artisan('g12-exams:preview-local-cleanup', ['--all' => true, '--through-id' => $this->file->id])
        ->expectsOutputToContain('Review fingerprint: '.$plan['fingerprint'])->assertSuccessful();
    $this->artisan('g12-exams:cleanup-local-documents', ['--through-id' => $this->file->id])
        ->expectsOutputToContain('Review fingerprint: '.$plan['fingerprint'])->assertSuccessful();
    expect(is_dir($this->cleanupRoot))->toBeFalse();
    Storage::disk('local')->assertExists([$this->file->path, $this->file->thumbnail_path]);
});

it('removes only the exact reviewed copies retaining cloud mappings receipts and untracked files', function () {
    $plan = $this->cleanup->plan($this->file->id);
    $mapping = $this->file->fresh()->getAttributes();
    $receipts = DB::table('idrive_upload_receipts')->get()->toJson();
    Storage::disk('local')->put('g12_national_exam_documents/untracked.txt', 'retain');
    Storage::disk('local')->put('stuimages_g12_national_exam/portrait.webp', 'portrait');
    $result = $this->cleanup->deleteReviewed($this->file->id, $plan['fingerprint'], $plan['file_count'], $plan['bytes'], true);
    expect($result['files'])->toBe(2)->and($result['bytes'])->toBe($plan['bytes'])
        ->and($this->file->fresh()->getAttributes())->toBe($mapping)
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($receipts)
        ->and(app(G12ExamDocumentReader::class)->verifiedCloudBytes($this->file))->not->toBeNull();
    Storage::disk('local')->assertMissing([$this->file->path, $this->file->thumbnail_path]);
    Storage::disk('local')->assertExists(['g12_national_exam_documents/untracked.txt', 'stuimages_g12_national_exam/portrait.webp']);
    $events = array_map(fn ($line) => json_decode($line, true), file($result['journal'].'/events.jsonl', FILE_IGNORE_NEW_LINES));
    expect(array_column($events, 'event'))->toBe(['started', 'removing', 'removed', 'removing', 'removed', 'complete'])
        ->and(json_decode(File::get($result['journal'].'/plan.json'), true)['fingerprint'])->toBe($plan['fingerprint']);
});

it('refuses absent acknowledgement mismatched fingerprints totals and corrupt cloud copies before deletion', function () {
    $plan = $this->cleanup->plan($this->file->id);
    expect(fn () => $this->cleanup->deleteReviewed($this->file->id, $plan['fingerprint'], 2, $plan['bytes'], false))->toThrow(RuntimeException::class);
    expect(fn () => $this->cleanup->deleteReviewed($this->file->id, str_repeat('0', 64), 2, $plan['bytes'], true))->toThrow(RuntimeException::class, 'before deletion');
    expect(fn () => $this->cleanup->deleteReviewed($this->file->id, $plan['fingerprint'], 3, $plan['bytes'], true))->toThrow(RuntimeException::class, 'before deletion');
    Storage::disk('idrive_documents')->put('private/'.$this->file->thumbnail_path, 'corrupt');
    expect(fn () => $this->cleanup->deleteReviewed($this->file->id, $plan['fingerprint'], 2, $plan['bytes'], true))->toThrow(RuntimeException::class, 'before deletion');
    Storage::disk('local')->assertExists([$this->file->path, $this->file->thumbnail_path]);
});

it('rechecks cloud immediately before each pair and journals partial failure without pretending rollback', function () {
    $second = app(G12NationalExamFiles::class)->store(User::find(1), $this->record, 'hard_certificate', g12PhotoBytes(), 'scan.png');
    ($this->syncFile)($second);
    $plan = $this->cleanup->plan($second->id);
    $callback = function ($message) use ($second) {
        if (str_starts_with($message, 'Removed reviewed copies for file ')) {
            Storage::disk('idrive_documents')->put('private/'.$second->path, 'changed');
        }
    };
    expect(fn () => $this->cleanup->deleteReviewed($second->id, $plan['fingerprint'], 4, $plan['bytes'], true, $callback))
        ->toThrow(RuntimeException::class, 'some local files may already be removed');
    Storage::disk('local')->assertMissing([$this->file->path, $this->file->thumbnail_path]);
    Storage::disk('local')->assertExists([$second->path, $second->thumbnail_path]);
    $journals = glob($this->cleanupRoot.'/*/events.jsonl');
    expect($journals)->toHaveCount(1);
    $last = json_decode(array_last(file($journals[0], FILE_IGNORE_NEW_LINES)), true);
    expect($last['event'])->toBe('stopped')->and($last['files'])->toBe(2);
});

it('rejects deletion command arguments before scanning or removing anything', function () {
    $this->artisan('g12-exams:cleanup-local-documents', ['--through-id' => $this->file->id, '--delete' => true])->assertFailed();
    $this->artisan('g12-exams:cleanup-local-documents', ['--through-id' => $this->file->id, '--confirm' => str_repeat('a', 64)])->assertFailed();
    $this->artisan('g12-exams:cleanup-local-documents', ['--through-id' => -1])->assertFailed();
    expect(is_dir($this->cleanupRoot))->toBeFalse();
});
