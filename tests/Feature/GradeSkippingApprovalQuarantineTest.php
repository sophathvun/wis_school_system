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
});

afterEach(function () {
    if (isset($this->recoveryRoot) && str_starts_with($this->recoveryRoot, storage_path('framework/testing/skipping-approval-'))
        && !is_link($this->recoveryRoot)) File::deleteDirectory($this->recoveryRoot);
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
