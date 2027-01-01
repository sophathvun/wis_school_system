<?php

use App\Models\Student;
use App\Services\StudentPhotoCloud;
use App\Services\StorageSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['student_photos.cloud_copy' => false, 'student_photos.cloud_serve' => false, 'student_photos.cloud_layout' => 'legacy', 'backups.idrive_student_photos_sync' => false,
        'backups.idrive_student_documents_sync' => false,
        'filesystems.disks.idrive_documents.key' => 'test-key', 'filesystems.disks.idrive_documents.secret' => 'test-secret']);
    Schema::create('tb_student', function (Blueprint $table) {
        $table->id(); $table->string('student_id'); $table->string('photo_path')->nullable(); $table->timestamps();
    });
    (require base_path('database/migrations/2026_12_28_000003_create_student_photo_cloud_copies.php'))->up();
    (require base_path('database/migrations/2026_12_29_000002_track_student_photo_previous_cloud_keys.php'))->up();
    Storage::fake('public'); Storage::fake('idrive_documents'); Storage::fake('local');
    $this->samplePhoto = UploadedFile::fake()->image('portrait.png', 20, 30);
    $this->bytes = file_get_contents($this->samplePhoto->getRealPath());
    Storage::disk('public')->put('student_photos/sample.png', $this->bytes);
    $this->student = Student::create(['student_id' => 'TEST-123', 'photo_path' => 'student_photos/sample.png']);
    $this->cloud = app(StudentPhotoCloud::class);
});


beforeEach(function () {
    config(['student_photos.cloud_serve' => true, 'filesystems.disks.idrive_documents.region' => 'test',
        'filesystems.disks.idrive_documents.bucket' => 'test', 'filesystems.disks.idrive_documents.endpoint' => 'https://example.test']);
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    foreach (['student_photo_rows' => ['before_path', 'after_path'], 'student_support_cases' => ['student_photo'],
        'tb_gep_enrollment_history' => ['before_values', 'after_values']] as $name => $columns) {
        Schema::create($name, function (Blueprint $t) use ($columns) { $t->id(); foreach ($columns as $column) $t->text($column)->nullable(); });
    }
    $this->directory = Storage::disk('local')->path('backups');
    $export = new class($this->directory) extends \App\Console\Commands\ExportStudentPhotoBackup {
        public function __construct(private string $directory) { parent::__construct(); }
        public function backupDirectory(): string { return $this->directory; }
    };
    $review = new class($this->directory) extends \App\Console\Commands\ReviewStudentPhotoCleanup {
        public function __construct(private string $directory) { parent::__construct(); }
        public function backupDirectory(): string { return $this->directory; }
    };
    app()->instance(\App\Console\Commands\ExportStudentPhotoBackup::class, $export);
    app()->instance(\App\Console\Commands\ReviewStudentPhotoCleanup::class, $review);
    $this->artisan('student-photos:export-local-backup --create')->assertSuccessful();
    $this->archive = glob($this->directory.'/*.zip')[0];
    $this->arguments = ['--backup' => $this->archive, '--backup-sha256' => hash_file('sha256', $this->archive)];
});


beforeEach(function () {
    $this->cleanup = new class extends \App\Services\StudentPhotoLocalCleanup {
        public function root(): string { return Storage::disk('local')->path('cleanup-journals'); }
    };
    app()->instance(\App\Services\StudentPhotoLocalCleanup::class, $this->cleanup);
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)->assertSuccessful();
    $this->plan = app(\App\Console\Commands\ReviewStudentPhotoCleanup::class)->reviewedPlan;
});


beforeEach(function () {
    for ($index = 2; $index <= 28; ++$index) {
        $student = Student::create(['student_id' => 'BULK-'.$index, 'photo_path' => 'student_photos/bulk-'.$index.'.png']);
        Storage::disk('public')->put($student->photo_path, $this->bytes);
        $this->cloud->copy($student, $this->cloud->review($student));
    }
    $historical = Student::create(['student_id' => 'KEEP', 'photo_path' => 'student_photos/keep.png']);
    Storage::disk('public')->put($historical->photo_path, $this->bytes);
    DB::table('student_photo_rows')->insert(['before_path' => $historical->photo_path]);
    Storage::disk('public')->put('student_photos/old-history.png', $this->bytes);
    $before = glob($this->directory.'/*.zip');
    $this->artisan('student-photos:export-local-backup --create')->assertSuccessful();
    $this->archive = array_values(array_diff(glob($this->directory.'/*.zip'), $before))[0];
    $this->arguments = ['--backup' => $this->archive, '--backup-sha256' => hash_file('sha256', $this->archive), '--after-id' => 0, '--limit' => 25];
    $this->artisan('student-photos:review-local-cleanup', $this->arguments + ['--all' => true, '--pause' => 0])->assertSuccessful();
    $this->plan = app(\App\Console\Commands\ReviewStudentPhotoCleanup::class)->reviewedPlan;
});

it('reviews the complete range and automatically removes approved subsets with individual ZIP recovery journals', function () {
    expect($this->plan['photos'])->toHaveCount(28);
    $before = DB::table('student_photo_cloud_copies')->get()->toJson();
    $this->artisan('student-photos:cleanup-reviewed-local', $this->arguments + [
        '--remaining' => true, '--pause' => 0, '--delete' => true, '--confirm-fingerprint' => $this->plan['fingerprint'],
        '--confirm-count' => 28, '--confirm-bytes' => 28 * strlen($this->bytes),
    ])->expectsOutputToContain('Automatic reviewed cleanup completed')->assertSuccessful();
    foreach ($this->plan['photos'] as $entry) Storage::disk('public')->assertMissing($entry['photo_path']);
    Storage::disk('public')->assertExists('student_photos/keep.png');
    Storage::disk('public')->assertExists('student_photos/old-history.png');
    $journals = glob($this->cleanup->root().'/*/manifest.json');
    expect($journals)->toHaveCount(3);
    foreach ($journals as $manifest) {
        $state = json_decode(file_get_contents($manifest),true);
        if ($state['type'] === 'student-photo-local-cleanup') $this->cleanup->restore(basename(dirname($manifest)));
        else expect($state['batches'])->toHaveCount(2)->and($state['status'])->toBe('completed');
    }
    foreach ($this->plan['photos'] as $entry) expect(Storage::disk('public')->get($entry['photo_path']))->toBe($this->bytes);
    expect(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before)
        ->and(hash_file('sha256', $this->archive))->toBe($this->arguments['--backup-sha256']);
});

it('refuses a single-batch fingerprint for full-range cleanup before deleting anything', function () {
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)->assertSuccessful();
    $batch = app(\App\Console\Commands\ReviewStudentPhotoCleanup::class)->reviewedPlan;
    expect(fn () => $this->cleanup->removeRemaining($this->arguments, $batch['fingerprint'], 25, 25 * strlen($this->bytes), 0, fn () => null))
        ->toThrow(RuntimeException::class, 'Complete remaining-range fingerprint');
    foreach ($this->plan['photos'] as $entry) Storage::disk('public')->assertExists($entry['photo_path']);
    expect(glob($this->cleanup->root().'/*/manifest.json'))->toBe([]);
});

it('stops the automatic run when a later batch changes and retains all unprocessed files', function () {
    $progress = function ($message) {
        if (str_starts_with($message, 'Batch complete through ID')) {
            DB::table('student_photo_rows')->insert(['before_path' => 'student_photos/bulk-26.png']);
        }
    };
    expect(fn () => $this->cleanup->removeRemaining($this->arguments, $this->plan['fingerprint'], 28, 28 * strlen($this->bytes), 0, $progress))
        ->toThrow(RuntimeException::class, 'Automatic cleanup stopped');
    Storage::disk('public')->assertMissing($this->student->photo_path);
    foreach ([26,27,28] as $id) Storage::disk('public')->assertExists('student_photos/bulk-'.$id.'.png');
    $bulk = glob($this->cleanup->root().'/bulk-*/manifest.json')[0];
    $state = json_decode(file_get_contents($bulk),true);
    expect($state['batches'])->toHaveCount(1)->and($state['status'])->toBe('stopped')->and($state['last_completed_id'])->toBe(25);
});

it('rejects a full review with any remote failure and validates pause and restore options', function () {
    $key = DB::table('student_photo_cloud_copies')->where('source_path', 'student_photos/bulk-28.png')->value('object_key');
    Storage::disk('idrive_documents')->delete($key);
    expect(fn () => $this->cleanup->removeRemaining($this->arguments, $this->plan['fingerprint'], 28, 28 * strlen($this->bytes), 0, fn () => null))
        ->toThrow(RuntimeException::class, 'Full remaining-range recheck failed');
    Storage::disk('public')->assertExists($this->student->photo_path);
    $this->artisan('student-photos:review-local-cleanup', $this->arguments + ['--all' => true, '--pause' => 31])->assertFailed();
    $this->artisan('student-photos:cleanup-reviewed-local', ['--restore' => 'bad', '--remaining' => true])->assertFailed();
});
