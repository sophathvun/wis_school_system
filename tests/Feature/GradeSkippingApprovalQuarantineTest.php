<?php

use App\Models\StudentSkippingGrade;
use App\Services\{GradeSkippingApprovalImages, GradeSkippingApprovalQuarantine, IdriveUploadSync};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, File, Schema, Storage};
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_documents');
    config(['grade_skipping_storage.approval_cloud_serve' => true, 'filesystems.disks.idrive_documents.key' => 'key',
        'filesystems.disks.idrive_documents.secret' => 'secret']);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    Schema::create('tb_student_skipping_grade', function (Blueprint $table) {
        $table->id(); $table->unsignedBigInteger('student_id'); $table->string('reference_number'); $table->string('status');
        $table->json('approval_snapshot'); $table->json('workflow_signer_snapshot')->nullable(); $table->json('student_snapshot')->nullable();
        $table->softDeletes(); $table->timestamps();
    });
    $this->record = StudentSkippingGrade::create(['student_id' => 53582, 'reference_number' => 'SG-PILOT', 'status' => 'approved',
        'approval_snapshot' => ['signature_path' => 'grade-skipping/approvals/1/signature.png', 'stamp_path' => 'grade-skipping/approvals/1/stamp.png'],
        'student_snapshot' => ['student_id' => 'SCHOOL-ID']]);
    $this->png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j3ioAAAAASUVORK5CYII=');
    $sync = app(IdriveUploadSync::class);
    foreach ($this->record->approval_snapshot as $path) {
        Storage::disk('local')->put($path, $this->png);
        $source = ['key' => 'private/'.$path, 'absolute' => Storage::disk('local')->path($path)];
        $sync->copy($sync->scope(), $source, $sync->describe($source));
    }
    $this->recoveryRoot = storage_path('framework/testing/skipping-approval-'.Str::uuid());
    $this->quarantine = new class($this->recoveryRoot) extends GradeSkippingApprovalQuarantine {
        public function __construct(private string $testRoot) {}
        public function root(): string { return $this->testRoot; }
    };
    app()->instance(GradeSkippingApprovalQuarantine::class, $this->quarantine);
    $this->cleanup = new class($this->recoveryRoot.'-cleanup') extends \App\Services\GradeSkippingApprovalCleanup {
        public function __construct(private string $testRoot) {}
        public function root(): string { return $this->testRoot; }
    };
    app()->instance(\App\Services\GradeSkippingApprovalCleanup::class, $this->cleanup);
});

afterEach(function () {
    if (isset($this->recoveryRoot) && str_starts_with($this->recoveryRoot, storage_path('framework/testing/skipping-approval-'))
        && !is_link($this->recoveryRoot)) File::deleteDirectory($this->recoveryRoot);
    if (isset($this->recoveryRoot) && str_starts_with($this->recoveryRoot, storage_path('framework/testing/skipping-approval-'))
        && !is_link($this->recoveryRoot.'-cleanup')) File::deleteDirectory($this->recoveryRoot.'-cleanup');
});

it('previews read-only then stages and restores only the image pair with cloud and database unchanged', function () {
    $before = $this->record->fresh()->getAttributes(); $receipts = DB::table('idrive_upload_receipts')->get()->toJson();
    $paths = array_values($this->record->approval_snapshot);
    Storage::disk('local')->put('grade-skipping/settings/working.png', $this->png);
    $this->artisan('grade-skipping:stage-approval-images', ['--id' => $this->record->id])
        ->expectsOutputToContain('school student ID: SCHOOL-ID')->expectsOutputToContain('Preview only')->assertSuccessful();
    expect(is_dir($this->recoveryRoot))->toBeFalse();
    $run = $this->quarantine->stage($this->record->id);
    Storage::disk('local')->assertMissing($paths);
    foreach (['signature_path', 'stamp_path'] as $field) {
        expect(app(GradeSkippingApprovalImages::class)->data($this->record, $field))->toBe('data:image/png;base64,'.base64_encode($this->png));
        Storage::disk('idrive_documents')->assertExists('private/'.$this->record->approval_snapshot[$field]);
    }
    expect($this->record->fresh()->getAttributes())->toBe($before)
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($receipts);
    $this->artisan('grade-skipping:stage-approval-images', ['--restore' => $run])->assertSuccessful();
    $this->quarantine->restore($run);
    foreach ($paths as $path) expect(Storage::disk('local')->get($path))->toBe($this->png);
    Storage::disk('local')->assertExists('grade-skipping/settings/working.png');
});

it('blocks corrupt cloud bytes before moving either image', function () {
    Storage::disk('idrive_documents')->put('private/'.$this->record->approval_snapshot['stamp_path'], 'bad');
    $this->artisan('grade-skipping:stage-approval-images', ['--id' => $this->record->id, '--stage' => true])->assertFailed();
    Storage::disk('local')->assertExists(array_values($this->record->approval_snapshot));
    expect(is_dir($this->recoveryRoot))->toBeFalse();
});

it('blocks shared snapshot paths including soft-deleted request references', function () {
    $shared = $this->record->replicate(); $shared->save(); $shared->delete();
    expect(fn () => $this->quarantine->stage($this->record->id))->toThrow(RuntimeException::class, 'shared');
    Storage::disk('local')->assertExists(array_values($this->record->approval_snapshot));
});

it('validates both restore destinations before restoring either copy', function () {
    $run = $this->quarantine->stage($this->record->id);
    Storage::disk('local')->put($this->record->approval_snapshot['stamp_path'], 'changed');
    expect(fn () => $this->quarantine->restore($run))->toThrow(RuntimeException::class, 'Destination differs');
    Storage::disk('local')->assertMissing($this->record->approval_snapshot['signature_path']);
});

it('recovers a planned run interrupted after only one move', function () {
    $run = $this->quarantine->stage($this->record->id); $directory = $this->recoveryRoot.'/'.$run;
    rename($directory.'/stamp_path.bin', Storage::disk('local')->path($this->record->approval_snapshot['stamp_path']));
    $state = json_decode(File::get($directory.'/manifest.json'), true); $state['status'] = 'planned';
    File::put($directory.'/manifest.json', json_encode($state));
    $this->quarantine->restore($run);
    Storage::disk('local')->assertExists(array_values($this->record->approval_snapshot));
});

it('blocks changed mappings unsafe paths and invalid options', function () {
    $run = $this->quarantine->stage($this->record->id);
    $this->record->update(['reference_number' => 'changed']);
    expect(fn () => $this->quarantine->restore($run))->toThrow(RuntimeException::class, 'mapping changed');
    $this->record->update(['approval_snapshot' => ['signature_path' => 'grade-skipping/settings/private.png', 'stamp_path' => '../bad']]);
    expect(fn () => $this->quarantine->preview($this->record))->toThrow(RuntimeException::class, 'Unsupported');
    $this->artisan('grade-skipping:stage-approval-images', ['--restore' => '../bad'])->assertFailed();
    $this->artisan('grade-skipping:stage-approval-images', ['--id' => 1, '--restore' => $run])->assertFailed();
});

it('previews exact cleanup read-only then removes only reviewed local images retaining cloud and database', function () {
    $plan = $this->cleanup->plan();
    $before = $this->record->fresh()->getAttributes(); $receipts = DB::table('idrive_upload_receipts')->get()->toJson();
    Storage::disk('local')->put('grade-skipping/settings/working.png', $this->png);
    Storage::disk('local')->put('grade-skipping/attachments/retain.pdf', 'attachment');
    $this->artisan('grade-skipping:cleanup-approval-images')->expectsOutputToContain('1 approved requests; 2 local images;')
        ->expectsOutputToContain('Review fingerprint: '.$plan['fingerprint'])->assertSuccessful();
    expect(is_dir($this->cleanup->root()))->toBeFalse();
    $result = $this->cleanup->deleteReviewed($plan['fingerprint'], 2, $plan['bytes'], true);
    expect($result['files'])->toBe(2)->and($result['bytes'])->toBe($plan['bytes'])
        ->and($this->record->fresh()->getAttributes())->toBe($before)
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($receipts);
    Storage::disk('local')->assertMissing(array_values($this->record->approval_snapshot));
    Storage::disk('local')->assertExists(['grade-skipping/settings/working.png', 'grade-skipping/attachments/retain.pdf']);
    foreach (['signature_path', 'stamp_path'] as $field) expect(app(GradeSkippingApprovalImages::class)->verifiedCloudBytes($this->record, $field))->toBe($this->png);
    $events = array_map(fn ($line) => json_decode($line, true), file($result['journal'].'/events.jsonl', FILE_IGNORE_NEW_LINES));
    expect(array_column($events, 'event'))->toBe(['started', 'removing', 'removed', 'removing', 'removed', 'complete']);
});

it('blocks unmapped physical images and images belonging to soft-deleted requests from cleanup', function () {
    Storage::disk('local')->put('grade-skipping/approvals/999/unmapped.png', $this->png);
    expect(fn () => $this->cleanup->plan())->toThrow(RuntimeException::class, 'Unmapped local approval images: 1');
    Storage::disk('local')->delete('grade-skipping/approvals/999/unmapped.png');
    $this->record->delete();
    expect(fn () => $this->cleanup->plan())->toThrow(RuntimeException::class, 'deleted or not approved');
    Storage::disk('local')->assertExists(array_values($this->record->approval_snapshot));
});

it('rejects cleanup without acknowledgement or with a changed review or cloud image', function () {
    $plan = $this->cleanup->plan();
    expect(fn () => $this->cleanup->deleteReviewed($plan['fingerprint'], 2, $plan['bytes'], false))->toThrow(RuntimeException::class);
    expect(fn () => $this->cleanup->deleteReviewed(str_repeat('0', 64), 2, $plan['bytes'], true))->toThrow(RuntimeException::class, 'before deletion');
    expect(fn () => $this->cleanup->deleteReviewed($plan['fingerprint'], 3, $plan['bytes'], true))->toThrow(RuntimeException::class, 'before deletion');
    Storage::disk('idrive_documents')->put('private/'.$this->record->approval_snapshot['stamp_path'], 'corrupt');
    expect(fn () => $this->cleanup->deleteReviewed($plan['fingerprint'], 2, $plan['bytes'], true))->toThrow(RuntimeException::class, 'before deletion');
    Storage::disk('local')->assertExists(array_values($this->record->approval_snapshot));
    $this->artisan('grade-skipping:cleanup-approval-images', ['--delete' => true])->assertFailed();
});

it('journals partial cleanup failure and leaves the next request pair intact', function () {
    $other = $this->record->replicate();
    $other->approval_snapshot = ['signature_path' => 'grade-skipping/approvals/2/signature.png', 'stamp_path' => 'grade-skipping/approvals/2/stamp.png'];
    $other->save();
    $sync = app(IdriveUploadSync::class);
    foreach ($other->approval_snapshot as $path) {
        Storage::disk('local')->put($path, $this->png);
        $source = ['key' => 'private/'.$path, 'absolute' => Storage::disk('local')->path($path)];
        $sync->copy($sync->scope(), $source, $sync->describe($source));
    }
    $plan = $this->cleanup->plan();
    $progress = function ($message) use ($other) {
        if (str_starts_with($message, 'Removed reviewed approval copies for request ')) Storage::disk('idrive_documents')->put('private/'.$other->approval_snapshot['stamp_path'], 'bad');
    };
    expect(fn () => $this->cleanup->deleteReviewed($plan['fingerprint'], 4, $plan['bytes'], true, $progress))
        ->toThrow(RuntimeException::class, 'some images may already be removed');
    Storage::disk('local')->assertMissing(array_values($this->record->approval_snapshot));
    Storage::disk('local')->assertExists(array_values($other->approval_snapshot));
    $journals = glob($this->cleanup->root().'/*/events.jsonl');
    expect($journals)->toHaveCount(1);
    $last = json_decode(array_last(file($journals[0], FILE_IGNORE_NEW_LINES)), true);
    expect($last['event'])->toBe('stopped')->and($last['files'])->toBe(2);
});

it('reports missing owners and soft-deleted snapshot references for unmapped images without changes', function () {
    $missing = 'grade-skipping/approvals/999/unmapped.png';
    Storage::disk('local')->put($missing, $this->png);
    $sync = app(IdriveUploadSync::class); $source = ['key' => 'private/'.$missing, 'absolute' => Storage::disk('local')->path($missing)];
    $sync->copy($sync->scope(), $source, $sync->describe($source));
    $before = DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('grade-skipping:review-unmapped-approval-images')
        ->expectsTable(['Exact local path', 'Folder request ID', 'Owner reference', 'Owner state', 'Snapshot refs', 'Bytes', 'IDrive'],
            [[$missing, '999', '-', 'owner absent', 0, strlen($this->png), 'fresh bytes verified']])
        ->expectsOutputToContain('Unmapped images reviewed: 1;')->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before);
    Storage::disk('local')->assertExists($missing);
    $this->record->delete();
    $this->artisan('grade-skipping:review-unmapped-approval-images')
        ->expectsOutputToContain('Unmapped images reviewed: 3;')->assertSuccessful();
    Storage::disk('idrive_documents')->put('private/'.$missing, 'bad');
    $this->artisan('grade-skipping:review-unmapped-approval-images')
        ->expectsOutputToContain('verification failures: 1.')->assertFailed();
});

it('includes explicitly reviewed owner-absent images in the exact plan and preserves their cloud copies on removal', function () {
    $path = 'grade-skipping/approvals/999/old-signature.png';
    Storage::disk('local')->put($path, $this->png);
    $sync = app(IdriveUploadSync::class); $source = ['key' => 'private/'.$path, 'absolute' => Storage::disk('local')->path($path)];
    $sync->copy($sync->scope(), $source, $sync->describe($source));
    expect(fn () => $this->cleanup->plan())->toThrow(RuntimeException::class, 'Unmapped local approval images');
    $plan = $this->cleanup->plan(null, true);
    expect($plan['files'])->toBe(3)->and($plan['unmapped'])->toHaveCount(1);
    $this->artisan('grade-skipping:cleanup-approval-images', ['--include-unmapped' => true])
        ->expectsOutputToContain('Reviewed unmapped images included: 1.')
        ->expectsOutputToContain('Review fingerprint: '.$plan['fingerprint'])->assertSuccessful();
    $result = $this->cleanup->deleteReviewed($plan['fingerprint'], 3, $plan['bytes'], true, null, true);
    expect($result['files'])->toBe(3);
    Storage::disk('local')->assertMissing([$path, ...array_values($this->record->approval_snapshot)]);
    expect(Storage::disk('idrive_documents')->get('private/'.$path))->toBe($this->png);
});

it('refuses unmapped images with existing owners or request references even with inclusion selected', function () {
    $path = 'grade-skipping/approvals/1/unmapped.png';
    Storage::disk('local')->put($path, $this->png);
    expect(fn () => $this->cleanup->plan(null, true))->toThrow(RuntimeException::class, 'existing owner');
    Storage::disk('local')->delete($path);
    $path = 'grade-skipping/approvals/999/old.png';
    Storage::disk('local')->put($path, $this->png);
    $this->record->update(['workflow_signer_snapshot' => ['signature_path' => $path]]);
    expect(fn () => $this->cleanup->plan(null, true))->toThrow(RuntimeException::class, 'referenced by a request snapshot');
    Storage::disk('local')->assertExists($path);
});

it('rechecks absent owners immediately before removing reviewed unmapped images', function () {
    $path = 'grade-skipping/approvals/999/old.png';
    Storage::disk('local')->put($path, $this->png);
    $sync = app(IdriveUploadSync::class); $source = ['key' => 'private/'.$path, 'absolute' => Storage::disk('local')->path($path)];
    $sync->copy($sync->scope(), $source, $sync->describe($source));
    $plan = $this->cleanup->plan(null, true);
    $progress = function ($message) {
        if (str_starts_with($message, 'Cleanup journal:')) {
            $new = $this->record->replicate(); $new->forceFill(['id' => 999, 'approval_snapshot' => []]); $new->save();
        }
    };
    expect(fn () => $this->cleanup->deleteReviewed($plan['fingerprint'], 3, $plan['bytes'], true, $progress, true))
        ->toThrow(RuntimeException::class, 'some images may already be removed');
    Storage::disk('local')->assertExists([$path, ...array_values($this->record->approval_snapshot)]);
});
