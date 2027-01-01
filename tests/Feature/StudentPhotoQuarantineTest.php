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
    $this->quarantine = new class extends \App\Services\StudentPhotoQuarantine {
        public function root(): string { return Storage::disk('local')->path('photo-quarantine'); }
    };
    app()->instance(\App\Services\StudentPhotoQuarantine::class, $this->quarantine);
});

it('previews stages and restores exactly one current photo without changing mappings or other photos', function () {
    Storage::disk('public')->put('student_photos/history.png', $this->bytes);
    $before = DB::table('student_photo_cloud_copies')->get()->toJson();
    $this->artisan('student-photos:stage-local-photo', ['--id' => $this->student->id])->assertSuccessful();
    Storage::disk('public')->assertExists($this->student->photo_path);
    $run = $this->quarantine->stage($this->student->id);
    Storage::disk('public')->assertMissing($this->student->photo_path);
    Storage::disk('public')->assertExists('student_photos/history.png');
    expect($this->cloud->image($this->student)->headers->get('X-Student-Photo-Source'))->toBe('idrive');
    expect($this->cloud->reportPhoto($this->student->photo_path)['bytes'])->toBe($this->bytes);
    $this->artisan('student-photos:stage-local-photo', ['--restore' => $run])->assertSuccessful();
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes)
        ->and(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before);
    $this->quarantine->restore($run);
});

it('refuses staging without fresh matching cloud delivery or with a shared current path', function () {
    $key = DB::table('student_photo_cloud_copies')->value('object_key');
    Storage::disk('idrive_documents')->put($key, 'wrong');
    expect(fn () => $this->quarantine->stage($this->student->id))->toThrow(RuntimeException::class);
    Storage::disk('public')->assertExists($this->student->photo_path);
    Student::create(['student_id' => 'SHARED', 'photo_path' => $this->student->photo_path]);
    expect(fn () => $this->quarantine->stage($this->student->id))->toThrow(RuntimeException::class, 'Shared current photo');
});

it('preserves recovery bytes and refuses to overwrite a changed destination', function () {
    $run = $this->quarantine->stage($this->student->id);
    Storage::disk('public')->put($this->student->photo_path, 'new photo');
    expect(fn () => $this->quarantine->restore($run))->toThrow(RuntimeException::class, 'Destination differs');
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe('new photo')
        ->and(file_get_contents($this->quarantine->root().'/'.$run.'/photo.bin'))->toBe($this->bytes);
    expect(fn () => $this->quarantine->restore('../bad'))->toThrow(RuntimeException::class);
});

it('retains a recovery run when cloud delivery fails after moving the photo', function () {
    $real = $this->cloud;
    $mock = Mockery::mock(StudentPhotoCloud::class)->makePartial();
    $mock->shouldReceive('review')->andReturnUsing(fn ($student) => $real->review($student));
    $calls = 0;
    $mock->shouldReceive('image')->andReturnUsing(function ($student) use ($real, &$calls) {
        if (++$calls > 1) throw new RuntimeException('provider unavailable');
        return $real->image($student);
    });
    app()->instance(StudentPhotoCloud::class, $mock);
    expect(fn () => $this->quarantine->stage($this->student->id))->toThrow(RuntimeException::class, 'Recovery run:');
    $runs = glob($this->quarantine->root().'/*/manifest.json');
    expect($runs)->toHaveCount(1);
    $run = basename(dirname($runs[0]));
    $this->quarantine->restore($run);
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes);
});