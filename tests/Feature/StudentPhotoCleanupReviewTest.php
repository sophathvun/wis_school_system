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

it('reviews matching local recovery and cloud bytes without modifying any files or mappings', function () {
    $before = DB::table('student_photo_cloud_copies')->get()->toJson();
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)
        ->expectsOutputToContain('Reviewed current photos: 1;')
        ->expectsOutputToContain('Review fingerprint:')->assertSuccessful();
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes)
        ->and(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before)
        ->and(hash_file('sha256', $this->archive))->toBe($this->arguments['--backup-sha256']);
});

it('retains current paths referenced by history including nested JSON', function () {
    DB::table('tb_gep_enrollment_history')->insert(['before_values' => json_encode(['nested' => ['photo_path' => $this->student->photo_path]])]);
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)
        ->expectsOutputToContain('Reviewed current photos: 0; bytes: 0; history/shared records skipped: 1.')->assertSuccessful();
    DB::table('student_photo_rows')->insert(['before_path' => 'https://unknown.test/student_photos/old.png']);
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)->expectsOutputToContain('Unresolved history path')->assertFailed();
});

it('rejects unavailable cloud bytes instead of accepting local delivery fallback', function () {
    Storage::disk('idrive_documents')->deleteDirectory('/');
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)->expectsOutputToContain('Fresh IDrive delivery does not match')->assertFailed();
    Storage::disk('public')->assertExists($this->student->photo_path);
});

it('rejects changed local photos and an incorrect independent backup hash', function () {
    $this->artisan('student-photos:review-local-cleanup', array_replace($this->arguments, ['--backup-sha256' => str_repeat('0', 64)]))
        ->expectsOutputToContain('Backup SHA-256 differs')->assertFailed();
    $new = UploadedFile::fake()->image('new.png', 50, 60);
    Storage::disk('public')->put($this->student->photo_path, file_get_contents($new->getRealPath()));
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)->expectsOutputToContain('Local photo differs from recovery metadata')->assertFailed();
});

it('skips shared current photos and enforces the requested record bound', function () {
    Student::create(['student_id' => 'SHARED', 'photo_path' => $this->student->photo_path]);
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)
        ->expectsOutputToContain('Reviewed current photos: 0; bytes: 0; history/shared records skipped: 1.')->assertSuccessful();
    $this->artisan('student-photos:review-local-cleanup', array_replace($this->arguments, ['--limit' => 101]))->assertFailed();
});

it('checks archived recovery bytes against the manifest rather than trusting ZIP presence', function () {
    $zip = new ZipArchive(); $zip->open($this->archive);
    $zip->addFromString('files/'.$this->student->photo_path, 'corrupt recovery'); $zip->close();
    $this->artisan('student-photos:review-local-cleanup', array_replace($this->arguments, ['--backup-sha256' => hash_file('sha256', $this->archive)]))
        ->expectsOutputToContain('Recovery bytes differ')->assertFailed();
    Storage::disk('public')->assertExists($this->student->photo_path);
});

it('finds exact historical dependencies through filtered raw nested and Unicode escaped values', function () {
    $path = $this->student->photo_path;
    $review = app(\App\Console\Commands\ReviewStudentPhotoCleanup::class);
    foreach ([$path, json_encode(['photo' => $path]), '{"photo":"student_photos\\/\\u0073ample.png"}'] as $value) {
        DB::table('student_photo_rows')->delete();
        DB::table('student_photo_rows')->insert(['before_path' => $value]);
        expect(isset($review->historyPaths($path)[$path]))->toBeTrue();
    }
    DB::table('student_photo_rows')->delete();
    DB::table('student_photo_rows')->insert(['before_path' => 'student_photos/another.png']);
    expect($review->historyPaths($path))->toBe([]);
});

it('reports the failure stage and internal record ID without printing provider exception messages', function () {
    $mock = Mockery::mock(\App\Services\StudentPhotoCloud::class)->makePartial();
    $mock->shouldReceive('review')->andThrow(new RuntimeException('private-provider-detail'));
    app()->instance(\App\Services\StudentPhotoCloud::class, $mock);
    $this->artisan('student-photos:review-local-cleanup', $this->arguments)
        ->expectsOutputToContain('Diagnostic stage: current local photo; student record ID: '.$this->student->id.'.')
        ->doesntExpectOutputToContain('private-provider-detail')->assertFailed();
    Storage::disk('public')->assertExists($this->student->photo_path);
});
