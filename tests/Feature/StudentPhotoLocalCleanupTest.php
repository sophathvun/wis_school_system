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

it('removes only the confirmed current batch then restores exact ZIP bytes without cloud or database writes', function () {
    Storage::disk('public')->put('student_photos/historical.png', $this->bytes);
    $before = DB::table('student_photo_cloud_copies')->get()->toJson();
    $run = $this->cleanup->remove($this->arguments, $this->plan['fingerprint'], 1, strlen($this->bytes), fn () => null);
    Storage::disk('public')->assertMissing($this->student->photo_path);
    Storage::disk('public')->assertExists('student_photos/historical.png');
    expect($this->cloud->image($this->student)->headers->get('X-Student-Photo-Source'))->toBe('idrive');
    $this->artisan('student-photos:cleanup-reviewed-local', ['--restore' => $run])->assertSuccessful();
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes)
        ->and(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before)
        ->and(hash_file('sha256', $this->archive))->toBe($this->arguments['--backup-sha256']);
    $this->cleanup->restore($run);
});

it('rejects mismatched confirmations and newly added history before any removal', function () {
    expect(fn () => $this->cleanup->remove($this->arguments, str_repeat('0',64), 1, strlen($this->bytes), fn () => null))->toThrow(RuntimeException::class, 'Exact reviewed');
    DB::table('student_photo_rows')->insert(['before_path' => $this->student->photo_path]);
    expect(fn () => $this->cleanup->remove($this->arguments, $this->plan['fingerprint'], 1, strlen($this->bytes), fn () => null))->toThrow(RuntimeException::class, 'Exact reviewed');
    Storage::disk('public')->assertExists($this->student->photo_path);
});

it('stops before removing local bytes when IDrive is unavailable', function () {
    Storage::disk('idrive_documents')->deleteDirectory('/');
    expect(fn () => $this->cleanup->remove($this->arguments, $this->plan['fingerprint'], 1, strlen($this->bytes), fn () => null))->toThrow(RuntimeException::class, 'Fresh batch review failed');
    Storage::disk('public')->assertExists($this->student->photo_path);
});

it('preserves recovery state after post-removal failure and restores without IDrive', function () {
    $runDirectory = null;
    $mock = Mockery::mock(StudentPhotoCloud::class)->makePartial();
    $real = $this->cloud; $calls = 0;
    $mock->shouldReceive('review')->andReturnUsing(fn ($student) => $real->review($student));
    $mock->shouldReceive('image')->andReturnUsing(function ($student) use ($real, &$calls) {
        if (++$calls >= 3) throw new RuntimeException('cloud unavailable after unlink');
        return $real->image($student);
    });
    app()->instance(StudentPhotoCloud::class, $mock);
    expect(fn () => $this->cleanup->remove($this->arguments, $this->plan['fingerprint'], 1, strlen($this->bytes), fn () => null))->toThrow(RuntimeException::class, 'Cleanup stopped');
    $manifest = glob($this->cleanup->root().'/*/manifest.json')[0];
    $state = json_decode(file_get_contents($manifest), true);
    expect($state['pending'])->toBe($this->student->id);
    Storage::disk('public')->assertMissing($this->student->photo_path);
    Storage::disk('idrive_documents')->deleteDirectory('/');
    $this->cleanup->restore(basename(dirname($manifest)));
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes);
});

it('refuses recovery over changed destination bytes and requires explicit delete options', function () {
    $this->artisan('student-photos:cleanup-reviewed-local')->assertFailed();
    $run = $this->cleanup->remove($this->arguments, $this->plan['fingerprint'], 1, strlen($this->bytes), fn () => null);
    Storage::disk('public')->put($this->student->photo_path, 'a later photo');
    expect(fn () => $this->cleanup->restore($run))->toThrow(RuntimeException::class, 'Photo bytes differ');
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe('a later photo');
});

it('accepts the exact explicit command and retains its recovery ZIP', function () {
    $this->artisan('student-photos:cleanup-reviewed-local', $this->arguments + [
        '--delete' => true, '--confirm-fingerprint' => $this->plan['fingerprint'], '--confirm-count' => 1,
        '--confirm-bytes' => strlen($this->bytes),
    ])->expectsOutputToContain('post-removal IDrive checks passed')->assertSuccessful();
    Storage::disk('public')->assertMissing($this->student->photo_path);
    expect(is_file($this->archive))->toBeTrue();
    $manifest = glob($this->cleanup->root().'/*/manifest.json')[0];
    file_put_contents($this->archive, 'changed archive');
    expect(fn () => $this->cleanup->restore(basename(dirname($manifest))))->toThrow(RuntimeException::class, 'Verified recovery ZIP is missing or changed');
});

it('initializes the internal review command in a fresh cleanup process', function () {
    // A separate Artisan process has not previously run the review instance.
    app(\App\Console\Commands\ReviewStudentPhotoCleanup::class)->setLaravel(null);
    $run = $this->cleanup->remove($this->arguments, $this->plan['fingerprint'], 1, strlen($this->bytes), fn () => null);
    Storage::disk('public')->assertMissing($this->student->photo_path);
    $this->cleanup->restore($run);
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes);
});

it('detects history added after batch review before removing its local photo', function () {
    $progress = function ($message) {
        if (str_starts_with($message, 'Recovery journal:')) {
            DB::table('student_photo_rows')->insert(['before_path' => json_encode(['photo' => $this->student->photo_path])]);
        }
    };
    expect(fn () => $this->cleanup->remove($this->arguments, $this->plan['fingerprint'], 1, strlen($this->bytes), $progress))
        ->toThrow(RuntimeException::class, 'Cleanup stopped');
    Storage::disk('public')->assertExists($this->student->photo_path);
});
