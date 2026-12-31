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
    Storage::fake('public'); Storage::fake('idrive_documents');
    $this->samplePhoto = UploadedFile::fake()->image('portrait.png', 20, 30);
    $this->bytes = file_get_contents($this->samplePhoto->getRealPath());
    Storage::disk('public')->put('student_photos/sample.png', $this->bytes);
    $this->student = Student::create(['student_id' => 'TEST-123', 'photo_path' => 'student_photos/sample.png']);
    $this->cloud = app(StudentPhotoCloud::class);
});

it('audits current mappings stale bytes shared paths and unreferenced local files without cloud reads', function () {
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    Student::create(['student_id' => 'SHARED', 'photo_path' => $this->student->photo_path]);
    Storage::disk('public')->put('student_photos/unmapped.png', $this->bytes);
    Student::create(['student_id' => 'UNMAPPED', 'photo_path' => 'student_photos/unmapped.png']);
    Student::create(['student_id' => 'MISSING', 'photo_path' => 'student_photos/missing.png']);
    Storage::disk('public')->put('student_photos/old.png', $this->bytes);
    Storage::disk('public')->put('student_photos/notes.txt', 'not a photo');
    $before = DB::table('student_photo_cloud_copies')->get()->toJson();
    // Remote unavailable: this audit must still work and must not claim a remote verification.
    Storage::disk('idrive_documents')->deleteDirectory('/');
    $this->artisan('student-photos:audit-idrive')
        ->expectsTable(['Measure', 'Count'], [
            ['Student records with a photo path', 4], ['Distinct current photo paths', 3],
            ['Current records matching cloud mapping', 2], ['Current records without matching cloud mapping', 1],
            ['Current records with unreadable/unsupported local photo', 1], ['Cloud mapping rows (includes historical versions)', 1],
            ['student_photos: local image files by extension', 3], ['student_photos: images not referenced by current WIS photo paths', 1],
            ['student_photos: other files', 1], ['student_photos: links excluded', 0],
            ['students: local image files by extension', 0], ['students: images not referenced by current WIS photo paths', 0],
            ['students: other files', 0], ['students: links excluded', 0],
        ])->assertSuccessful();
    expect(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before);
    $changed = UploadedFile::fake()->image('changed.png', 40, 50);
    Storage::disk('public')->put('student_photos/sample.png', file_get_contents($changed->getRealPath()));
    $this->artisan('student-photos:audit-idrive')->expectsOutputToContain('Current bytes have no valid mapping')->assertSuccessful();
    Storage::disk('public')->assertExists('student_photos/old.png');
});

it('freshly verifies photo bytes in bounded batches without changing mappings or files', function () {
    config(['filesystems.disks.idrive_documents.region' => 'test', 'filesystems.disks.idrive_documents.bucket' => 'test', 'filesystems.disks.idrive_documents.endpoint' => 'https://example.test']);
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    $second = Student::create(['student_id' => 'SECOND', 'photo_path' => $this->student->photo_path]);
    $before = DB::table('student_photo_cloud_copies')->get()->toJson();
    $key = DB::table('student_photo_cloud_copies')->value('object_key');
    $this->artisan('student-photos:verify-idrive', ['--limit' => 1])
        ->expectsOutputToContain('Checked: 1; verified: 1; issues: 0.')
        ->expectsOutputToContain('--after-id='.$this->student->id.' --through-id='.$second->id)->assertSuccessful();
    $this->artisan('student-photos:verify-idrive', ['--limit' => 1, '--after-id' => $this->student->id, '--through-id' => $second->id])
        ->expectsOutputToContain('Checked: 1; verified: 1; issues: 0.')
        ->expectsOutputToContain('End of selected record range')->assertSuccessful();
    expect(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before);
    expect(Storage::disk('idrive_documents')->get($key))->toBe($this->bytes);
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes);
});

it('detects corrupted and missing cloud photos despite valid mappings without repairing them', function () {
    config(['filesystems.disks.idrive_documents.region' => 'test', 'filesystems.disks.idrive_documents.bucket' => 'test', 'filesystems.disks.idrive_documents.endpoint' => 'https://example.test']);
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    $before = DB::table('student_photo_cloud_copies')->get()->toJson();
    $key = DB::table('student_photo_cloud_copies')->value('object_key');
    Storage::disk('idrive_documents')->put($key, str_repeat('x', strlen($this->bytes)));
    $this->artisan('student-photos:verify-idrive')->expectsOutputToContain('IDrive contents differ')->expectsOutputToContain('Checked: 1; verified: 0; issues: 1.')->assertFailed();
    Storage::disk('idrive_documents')->delete($key);
    $this->artisan('student-photos:verify-idrive')->expectsOutputToContain('IDrive object missing or unreadable')->assertFailed();
    Storage::disk('idrive_documents')->assertMissing($key);
    expect(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before);
    Storage::disk('public')->assertExists($this->student->photo_path);
});

it('rejects invalid fresh audit batch sizes before cloud verification', function () {
    $this->artisan('student-photos:verify-idrive', ['--limit' => 101])->expectsOutputToContain('--limit=1..100')->assertFailed();
    $this->artisan('student-photos:verify-idrive', ['--after-id' => '-1'])->assertFailed();
    $this->artisan('student-photos:verify-idrive', ['--pause' => 31])->assertFailed();
});

it('automatically verifies sequential batches and stops at the first failing batch', function () {
    config(['filesystems.disks.idrive_documents.region' => 'test', 'filesystems.disks.idrive_documents.bucket' => 'test', 'filesystems.disks.idrive_documents.endpoint' => 'https://example.test']);
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    $second = Student::create(['student_id' => 'SECOND', 'photo_path' => $this->student->photo_path]);
    $this->artisan('student-photos:verify-idrive', ['--remaining' => true, '--limit' => 1, '--pause' => 0])
        ->expectsOutputToContain('Automatic run: checked 2; verified 2; issues 0; started after ID 0; last checked ID '.$second->id)->assertSuccessful();
    $key = DB::table('student_photo_cloud_copies')->value('object_key');
    Storage::disk('idrive_documents')->delete($key);
    $this->artisan('student-photos:verify-idrive', ['--remaining' => true, '--limit' => 1, '--pause' => 0])
        ->expectsOutputToContain('Automatic verification stopped.')
        ->expectsOutputToContain('Retry this batch:')
        ->expectsOutputToContain('Automatic run: checked 1; verified 0; issues 1;')->assertFailed();
    Storage::disk('idrive_documents')->assertMissing($key);
    Storage::disk('public')->assertExists($this->student->photo_path);
});

it('bulk copies in bounded invocations and resumes without repeating completed records', function () {
    Storage::fake('local');
    config(['student_photos.cloud_layout' => 'folders']);
    $second = Student::create(['student_id' => 'BULK-2', 'photo_path' => 'student_photos/sample.png']);
    $third = Student::create(['student_id' => 'BULK-3', 'photo_path' => 'student_photos/sample.png']);
    $this->artisan('student-photos:bulk-copy-idrive')->expectsOutputToContain('Current student records with photos: 3')->assertSuccessful();
    Storage::disk('local')->assertMissing('idrive-photo-bulk/progress.json');
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true, '--limit' => 1])->assertSuccessful();
    $progress = fn () => json_decode(Storage::disk('local')->get('idrive-photo-bulk/progress.json'), true);
    expect($progress()['last_id'])->toBe($this->student->id)->and($progress()['complete'])->toBeFalse();
    // Later records are outside the saved high-water mark.
    Student::create(['student_id' => 'LATER', 'photo_path' => 'missing.png']);
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true])->assertFailed();
    // A completed record is not re-read when resuming.
    $this->student->update(['photo_path' => 'missing.png']);
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true, '--resume' => true])->expectsOutputToContain('Run complete. 3 verified; 1 copied; 2 existing copies verified.')->assertSuccessful();
    expect($progress()['last_id'])->toBe($third->id)->and($progress()['complete'])->toBeTrue();
    expect(Storage::disk('idrive_documents')->allFiles())->toBe(['public/student_photos/sample.png']);
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true, '--resume' => true])->assertSuccessful();
    expect($progress()['verified'])->toBe(3);
});

it('stops bulk progress before a bad record and retries it after repair', function () {
    Storage::fake('local');
    $bad = Student::create(['student_id' => 'BAD', 'photo_path' => 'student_photos/missing.png']);
    $third = Student::create(['student_id' => 'THIRD', 'photo_path' => 'student_photos/sample.png']);
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true])->expectsOutputToContain('Stopped at record #'.$bad->id)->assertFailed();
    $progress = fn () => json_decode(Storage::disk('local')->get('idrive-photo-bulk/progress.json'), true);
    expect($progress()['last_id'])->toBe($this->student->id)->and($progress()['verified'])->toBe(1);
    Storage::disk('public')->put($bad->photo_path, $this->bytes);
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true, '--resume' => true])->assertSuccessful();
    expect($progress()['last_id'])->toBe($third->id)->and($progress()['verified'])->toBe(3);
});

it('rejects changed bulk scope concurrent runs and invalid options without cloud writes', function () {
    Storage::fake('local');
    foreach ([['--resume' => true], ['--copy' => true, '--limit' => '-1'], ['--copy' => true, '--limit' => '100001']] as $options) {
        $this->artisan('student-photos:bulk-copy-idrive', $options)->assertFailed();
    }
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true, '--resume' => true])->assertFailed();
    $path = Storage::disk('local')->path('idrive-photo-bulk/run.lock');
    $lock = fopen($path, 'c');
    flock($lock, LOCK_EX | LOCK_NB);
    try {
        $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true])->expectsOutputToContain('Another bulk photo copy is running.')->assertFailed();
    } finally { flock($lock, LOCK_UN); fclose($lock); }
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true])->assertSuccessful();
    $before = Storage::disk('local')->get('idrive-photo-bulk/progress.json');
    config(['filesystems.disks.idrive_documents.bucket' => 'changed-bucket']);
    $this->artisan('student-photos:bulk-copy-idrive', ['--copy' => true, '--resume' => true])->expectsOutputToContain('Checkpoint or storage configuration changed.')->assertFailed();
    expect(Storage::disk('local')->get('idrive-photo-bulk/progress.json'))->toBe($before)->not->toContain('test-secret');
});

it('builds large photo backup scans in bounded verified pages with user binding and no partial manifests', function () {
    config(['backups.idrive_student_photos_sync' => true, 'cache.default' => 'array']);
    $root = storage_path('framework/testing/photo-pages-'.bin2hex(random_bytes(5)));
    File::ensureDirectoryExists($root);
    $sync = new class($root) extends StorageSyncService {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
    $controller = new \App\Http\Controllers\StorageSyncController($sync);
    $request = function (array $data, int $id = 1) {
        $user = Mockery::mock(\App\Models\User::class);
        $user->shouldReceive('isSuperAdmin')->andReturn(true);
        $user->shouldReceive('getAuthIdentifier')->andReturn($id);
        $request = \Illuminate\Http\Request::create('/scan', 'POST', $data);
        $request->setUserResolver(fn () => $user);
        return $request;
    };
    try {
        foreach (range(1, 102) as $i) {
            $path = 'student_photos/page-'.$i.'.png';
            Storage::disk('public')->put($path, $this->bytes);
            $student = Student::create(['student_id' => 'PAGE-'.$i, 'photo_path' => $path]);
            $this->cloud->copy($student, $this->cloud->review($student), 'folders');
        }
        $initial = $controller->manifest($request(['incremental' => true]))->getData(true);
        expect($initial['scanning'])->toBeTrue()->and($initial['verified'])->toBe(0)->and($initial['total'])->toBe(102)
            ->and($initial)->not->toHaveKey('files')->not->toHaveKey('token');
        $page = $controller->manifest($request(['scan_token' => $initial['scan_token']]))->getData(true);
        expect($page['verified'])->toBe(100)->and($page)->not->toHaveKey('files');
        $other = $controller->manifest($request(['scan_token' => $initial['scan_token']], 2));
        expect($other->getStatusCode())->toBe(503);
        $final = $controller->manifest($request(['scan_token' => $initial['scan_token']]))->getData(true);
        expect($final['complete'])->toBeTrue()->and($final['files'])->toHaveCount(102)->and($final)->toHaveKey('token')
            ->and($final['fingerprint'])->toBe($sync->manifest()['fingerprint']);
        // Routine metadata does not audit cloud health; an actual download still
        // refuses corrupt bytes without substituting the retained server photo.
        $scan = $controller->manifest($request(['incremental' => true]))->getData(true);
        $controller->manifest($request(['scan_token' => $scan['scan_token']]));
        Storage::disk('idrive_documents')->put('public/student_photos/page-102.png', 'corrupt');
        $listed = $controller->manifest($request(['scan_token' => $scan['scan_token']]))->getData(true);
        $failed = $controller->chunk($request(['token' => $listed['token'], 'path' => 'public/student_photos/page-102.png', 'index' => 0]));
        expect($failed->getStatusCode())->toBe(503);
        $scan = $controller->manifest($request(['incremental' => true]))->getData(true);
        config(['filesystems.disks.idrive_documents.bucket' => 'changed']);
        expect($controller->manifest($request(['scan_token' => $scan['scan_token']]))->getStatusCode())->toBe(503);
    } finally { File::deleteDirectory($root); }
});

it('builds one-chunk photo metadata with no remote requests and validates all mapping fields', function () {
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    config(['backups.idrive_student_photos_sync' => true]);
    Storage::shouldReceive('disk')->with('idrive_documents')->never();
    $files = $this->cloud->files(metadataOnly: true);
    expect(array_values($files)[0]['chunks'])->toBe([hash('sha256', $this->bytes)]);
    DB::table('student_photo_cloud_copies')->update(['sha256' => 'invalid']);
    expect(fn () => $this->cloud->files(metadataOnly: true))->toThrow(RuntimeException::class, 'Invalid photo mapping');
});

it('keeps full cloud auditing separate and reads larger portraits for exact multi-chunk hashes', function () {
    config(['backups.idrive_student_photos_sync' => true]);
    $large = $this->bytes.str_repeat('x', StorageSyncService::CHUNK_BYTES);
    Storage::disk('public')->put($this->student->photo_path, $large);
    $copy = $this->cloud->copy($this->student, $this->cloud->review($this->student));
    $files = $this->cloud->files(metadataOnly: true);
    expect(array_values($files)[0]['chunks'])->toBe([
        hash('sha256', substr($large, 0, StorageSyncService::CHUNK_BYTES)),
        hash('sha256', substr($large, StorageSyncService::CHUNK_BYTES)),
    ]);
    $this->artisan('student-photos:verify-cloud')->expectsOutputToContain('1 cloud photo objects read back and verified')->assertSuccessful();
    Storage::disk('idrive_documents')->put($copy['object_key'], 'corrupt');
    $this->artisan('student-photos:verify-cloud')->assertFailed();
    expect(fn () => $this->cloud->files(metadataOnly: true))->toThrow(RuntimeException::class, 'verification failed');
});

it('previews without remote writes and copies privately without changing student or public paths', function () {
    $this->artisan('student-photos:copy-idrive')->assertSuccessful();
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    $this->artisan('student-photos:copy-idrive', ['--copy' => true])->assertFailed();
    $this->artisan('student-photos:copy-idrive', ['--record-id' => [$this->student->id], '--copy' => true])->assertSuccessful();
    $row = DB::table('student_photo_cloud_copies')->first();
    expect($row->object_key)->toStartWith('student-photos/')->and($row->mime_type)->toBe('image/png')
        ->and($row->sha256)->toBe(hash('sha256', $this->bytes))
        ->and(Storage::disk('idrive_documents')->get($row->object_key))->toBe($this->bytes)
        ->and($this->student->fresh()->photo_path)->toBe('student_photos/sample.png')
        ->and(Storage::disk('public')->get('student_photos/sample.png'))->toBe($this->bytes);
    $this->artisan('student-photos:copy-idrive', ['--record-id' => [$this->student->id], '--copy' => true])->assertSuccessful();
    expect(DB::table('student_photo_cloud_copies')->count())->toBe(1)->and(Storage::disk('idrive_documents')->allFiles())->toHaveCount(1);
});

it('previews subsequent batches without skipping the cursor boundary or writing cloud copies', function () {
    $later = collect(range(1, 11))->map(fn ($i) => Student::create(['student_id' => 'BATCH-'.$i, 'photo_path' => 'student_photos/sample.png']));
    $this->artisan('student-photos:copy-idrive', ['--after-id' => $this->student->id])
        ->expectsOutputToContain('Next preview: php artisan student-photos:copy-idrive --after-id='.$later[9]->id)->assertSuccessful();
    // An invalid source beyond the first page must not affect that page.
    $later[10]->update(['photo_path' => 'missing.png']);
    $this->artisan('student-photos:copy-idrive', ['--after-id' => $this->student->id])->assertSuccessful();
    $this->artisan('student-photos:copy-idrive', ['--after-id' => $later[9]->id])->assertFailed();
    $this->artisan('student-photos:copy-idrive', ['--after-id' => $later[10]->id])->expectsOutputToContain('No more student photos')->assertSuccessful();
    foreach ([['--after-id' => '-1'], ['--after-id' => 'abc'], ['--after-id' => '1', '--copy' => true], ['--after-id' => '1', '--record-id' => [$this->student->id]]] as $options) {
        $this->artisan('student-photos:copy-idrive', $options)->assertFailed();
    }
    expect(DB::table('student_photo_cloud_copies')->count())->toBe(0);
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
});

it('copies committed photo changes automatically and preserves working local updates through cloud failure', function () {
    config(['student_photos.cloud_copy' => true]);
    Storage::disk('public')->put('student_photos/new.png', $this->bytes);
    DB::transaction(function () {
        $this->student->update(['photo_path' => 'student_photos/new.png']);
        expect(DB::table('student_photo_cloud_copies')->count())->toBe(0);
    });
    expect(DB::table('student_photo_cloud_copies')->count())->toBe(1);
    $this->student->update(['student_id' => 'NEW-ID']);
    expect(DB::table('student_photo_cloud_copies')->count())->toBe(1);
    config(['filesystems.disks.idrive_documents.key' => null]);
    Storage::disk('public')->put('student_photos/offline.png', $this->bytes);
    $this->student->update(['photo_path' => 'student_photos/offline.png']);
    expect($this->student->fresh()->photo_path)->toBe('student_photos/offline.png')
        ->and(DB::table('student_photo_cloud_copies')->count())->toBe(1);
    Storage::disk('public')->assertExists('student_photos/offline.png');
});

it('does not copy photo updates rolled back by the enrollment transaction', function () {
    config(['student_photos.cloud_copy' => true]);
    Storage::disk('public')->put('student_photos/rollback.png', $this->bytes);
    try {
        DB::transaction(function () {
            $this->student->update(['photo_path' => 'student_photos/rollback.png']);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {}
    expect(DB::table('student_photo_cloud_copies')->count())->toBe(0)
        ->and($this->student->fresh()->photo_path)->toBe('student_photos/sample.png');
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
});

it('rejects invalid sources changed files and corrupt cloud copies without changing originals', function () {
    $review = $this->cloud->review($this->student);
    Storage::disk('public')->put($this->student->photo_path, 'invalid image');
    expect(fn () => $this->cloud->copy($this->student, $review))->toThrow(RuntimeException::class, 'changed');
    expect(fn () => $this->cloud->review($this->student))->toThrow(RuntimeException::class, 'format');
    $this->student->photo_path = '../secret';
    expect(fn () => $this->cloud->review($this->student))->toThrow(RuntimeException::class);
    $this->student->photo_path = 'student_photos/sample.png';
    Storage::disk('public')->put($this->student->photo_path, $this->bytes);
    $copy = $this->cloud->copy($this->student, $review);
    Storage::disk('idrive_documents')->put($copy['object_key'], 'corrupt');
    expect(fn () => $this->cloud->copy($this->student, $review))->toThrow(RuntimeException::class, 'verification');
    expect(Storage::disk('public')->get($this->student->photo_path))->toBe($this->bytes);
});

it('backs up verified photo versions directly from IDrive independently of Student Documents', function () {
    $copy = $this->cloud->copy($this->student, $this->cloud->review($this->student));
    config(['backups.idrive_student_photos_sync' => true]);
    $root = storage_path('framework/testing/photo-cloud-'.Str::uuid());
    File::ensureDirectoryExists($root);
    $sync = new class($root) extends StorageSyncService {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
    try {
        $manifest = $sync->manifest();
        $path = 'idrive-photos/'.$copy['object_key'];
        expect($manifest['scopes'])->toHaveKey('idrive_student_photos')->not->toHaveKey('idrive_student_documents')
            ->and($manifest['files'])->toHaveKey($path)->and($sync->chunk($path, 0, $manifest['files'][$path]))->toBe($this->bytes);
        // A replaced portrait does not silently discard the archived historical version.
        DB::table('tb_student')->where('id', $this->student->id)->update(['photo_path' => null]);
        expect($sync->manifest()['files'])->toHaveKey($path);
        Storage::disk('idrive_documents')->delete($copy['object_key']);
        expect(fn () => $sync->manifest())->toThrow(\League\Flysystem\UnableToReadFile::class);
    } finally { File::deleteDirectory($root); }
});

it('writes private options without exposing provider errors through the command', function () {
    $remote = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $remote->shouldReceive('exists')->once()->andReturn(false);
    $remote->shouldReceive('put')->once()->withArgs(fn ($key, $bytes, $options) => $options['visibility'] === 'private'
        && $options['ContentType'] === 'image/png' && $bytes === $this->bytes)->andThrow(new RuntimeException('secret-provider-url'));
    $public = Storage::disk('public');
    Storage::shouldReceive('disk')->with('public')->andReturn($public);
    Storage::shouldReceive('disk')->with('idrive_documents')->andReturn($remote);
    $this->artisan('student-photos:copy-idrive', ['--record-id' => [$this->student->id], '--copy' => true])
        ->doesntExpectOutputToContain('secret-provider-url')->assertFailed();
    expect(DB::table('student_photo_cloud_copies')->count())->toBe(0);
});

it('serves signed authenticated photo links from IDrive with verified local fallback', function () {
    $this->withoutMiddleware([
        \App\Http\Middleware\IsolateVerificationHost::class,
        \App\Http\Middleware\TrackUserPresence::class,
        \App\Http\Middleware\ResolveProgramWorkspace::class,
    ]);
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id' => 10, 'name' => 'Photo Viewer']);
    $this->actingAs($user);
    config(['student_photos.cloud_serve' => true]);
    $copy = $this->cloud->copy($this->student, $this->cloud->review($this->student));
    $url = $this->student->photo_url;
    $response = $this->get($url)->assertOk()->assertHeader('X-Student-Photo-Source', 'idrive')
        ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->getContent())->toBe($this->bytes)->and($response->headers->get('Cache-Control'))->toContain('private');
    Storage::disk('idrive_documents')->put($copy['object_key'], 'corrupt');
    $this->get($url)->assertOk()->assertHeader('X-Student-Photo-Source', 'local');
    Storage::disk('idrive_documents')->delete($copy['object_key']);
    $this->get($url)->assertOk()->assertHeader('X-Student-Photo-Source', 'local');
    Storage::disk('public')->delete($this->student->photo_path);
    $this->get($url)->assertStatus(503);
});

it('rejects missing tampered expired and guest photo links and invalidates links after a photo change', function () {
    $this->withoutMiddleware([
        \App\Http\Middleware\IsolateVerificationHost::class,
        \App\Http\Middleware\TrackUserPresence::class,
        \App\Http\Middleware\ResolveProgramWorkspace::class,
    ]);
    $user = Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id' => 10, 'name' => 'Photo Viewer']);
    $this->actingAs($user);
    config(['student_photos.cloud_serve' => true]);
    $url = $this->student->photo_url;
    $this->get('/student-photos/'.$this->student->id.'/image')->assertForbidden();
    $this->get($url.'&tampered=1')->assertForbidden();
    $this->travel(9)->hours();
    $this->get($url)->assertForbidden();
    $this->travelBack();
    DB::table('tb_student')->where('id', $this->student->id)->update(['photo_path' => 'student_photos/replaced.png']);
    $this->get($url)->assertNotFound();
    auth()->logout();
    $this->get($url)->assertRedirect('/login');
});

it('does not issue lookup queries when serializing signed photo URLs and supports uncopied legacy photos', function () {
    config(['student_photos.cloud_serve' => true]);
    DB::enableQueryLog(); DB::flushQueryLog();
    $url = $this->student->toArray()['photo_url'];
    expect($url)->toContain('/student-photos/'.$this->student->id.'/image')->toContain('signature=')
        ->and(DB::getQueryLog())->toBe([]);
    expect($this->cloud->image($this->student)->getStatusCode())->toBe(200);
});

it('delivers historical case photos by their saved path after the student photo changes', function () {
    $this->withoutMiddleware([\App\Http\Middleware\IsolateVerificationHost::class, \App\Http\Middleware\TrackUserPresence::class, \App\Http\Middleware\ResolveProgramWorkspace::class]);
    $user=Mockery::mock(\App\Models\User::class)->makePartial();
    $user->forceFill(['id'=>10,'name'=>'Case Viewer']);$this->actingAs($user);
    config(['student_photos.cloud_serve'=>true]);
    $oldPath=$this->student->photo_path;
    $this->cloud->copy($this->student,$this->cloud->review($this->student));
    $url=$this->cloud->pathUrl($oldPath);
    Storage::disk('public')->delete($oldPath);
    DB::table('tb_student')->where('id',$this->student->id)->update(['photo_path'=>'student_photos/new.png']);
    $response=$this->get($url)->assertOk()->assertHeader('X-Student-Photo-Source','idrive');
    expect($response->getContent())->toBe($this->bytes)
        ->and($this->cloud->reportDataUri($oldPath))->toBe('data:image/png;base64,'.base64_encode($this->bytes));
    $this->get('/student-photo-image?photo_path='.urlencode($oldPath))->assertForbidden();
    $this->get($url.'&tampered=1')->assertForbidden();
    $unsafe=\Illuminate\Support\Facades\URL::temporarySignedRoute('student-photos.path-image',now()->addHour(),['photo_path'=>'../.env']);
    $this->get($unsafe)->assertNotFound();
    $this->travel(9)->hours();$this->get($url)->assertForbidden();$this->travelBack();
    auth()->logout();$this->get($url)->assertRedirect('/login');
    Storage::disk('public')->assertMissing($oldPath);
});

it('embeds ID Book Excel images from verified cloud photos without restoring local files', function () {
    config(['student_photos.cloud_serve'=>true]);
    $this->cloud->copy($this->student,$this->cloud->review($this->student));
    Storage::disk('public')->delete($this->student->photo_path);
    $method=new \ReflectionMethod(\App\Http\Controllers\ReportsController::class,'studentIdBookExcelPhotos');
    $photos=$method->invoke(app(\App\Http\Controllers\ReportsController::class),collect([(object)['student'=>$this->student]]));
    expect($photos)->toHaveCount(1)->and($photos[0]['bytes'])->toBe($this->bytes)
        ->and($photos[0]['extension'])->toBe('png')->and($photos[0]['row'])->toBe(2);
    Storage::disk('public')->assertMissing($this->student->photo_path);
});

it('smoke checks deployed cloud readers without writing photos or accepting local fallback as cloud delivery', function () {
    config(['student_photos.cloud_serve'=>true,'student_photos.cloud_copy'=>true]);
    $copy=$this->cloud->copy($this->student,$this->cloud->review($this->student));
    $before=DB::table('student_photo_cloud_copies')->get()->toJson();
    $this->artisan('student-photos:check-cloud-readers',['--limit'=>1])
        ->expectsOutputToContain('Sampled: 1; passed: 1; issues: 0.')->assertSuccessful();
    Storage::disk('public')->delete($this->student->photo_path);
    $this->artisan('student-photos:check-cloud-readers',['--limit'=>1])
        ->expectsOutputToContain('Sampled: 1; passed: 1; issues: 0.')->assertSuccessful();
    Storage::disk('public')->assertMissing($this->student->photo_path);
    expect(DB::table('student_photo_cloud_copies')->get()->toJson())->toBe($before);
    Storage::disk('public')->put($this->student->photo_path,$this->bytes);
    Storage::disk('idrive_documents')->delete($copy['object_key']);
    $this->artisan('student-photos:check-cloud-readers',['--limit'=>1])
        ->expectsOutputToContain('FAIL: Current photo delivery')->assertFailed();
    config(['student_photos.cloud_serve'=>false]);
    $this->artisan('student-photos:check-cloud-readers')->expectsOutputToContain('Deployment checks failed')->assertFailed();
    $this->artisan('student-photos:check-cloud-readers',['--limit'=>6])->assertFailed();
});

it('avoids stale archive delivery after an in-place photo edit and can deliver verified cloud copies without local files', function () {
    config(['student_photos.cloud_serve' => true]);
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    Storage::disk('public')->delete($this->student->photo_path);
    $response = $this->cloud->image($this->student);
    expect($response->headers->get('X-Student-Photo-Source'))->toBe('idrive')->and($response->getContent())->toBe($this->bytes);
    $newPhoto = UploadedFile::fake()->image('changed.png', 30, 40);
    $newBytes = file_get_contents($newPhoto->getRealPath());
    Storage::disk('public')->put($this->student->photo_path, $newBytes);
    $response = $this->cloud->image($this->student);
    expect($response->headers->get('X-Student-Photo-Source'))->toBe('local')->and($response->getContent())->toBe($newBytes);
});

it('renders council PDF and workbook portraits from verified IDrive bytes without local photos', function () {
    config(['student_photos.cloud_serve' => true]);
    $this->cloud->copy($this->student, $this->cloud->review($this->student));
    $mapping = DB::table('student_photo_cloud_copies')->first();
    Storage::disk('public')->delete($this->student->photo_path);
    $images = app(\App\Services\StudentCouncilReportImage::class);
    $portrait = $images->read($this->student->photo_path, true, $this->student);
    expect($portrait)->not->toBeNull()
        ->and($portrait['width'])->toBe(64)->and($portrait['height'])->toBe(85)
        ->and($images->photoUri($this->student->photo_path, $this->student))->toStartWith('data:image/png;base64,');
    $rows = collect([['student_id' => $this->student->student_id, 'name_kh' => 'Test', 'name_en' => 'Test Student',
        'photo_path' => $this->student->photo_path, 'photo_student' => $this->student, 'academic_year' => '2026-2027', 'campus' => 'BCH', 'grade_group' => '11A-III',
        'position_kh' => 'Leader', 'position_en' => 'Leader', 'from' => '01-Dec-2026', 'to' => '31-Dec-2026']]);
    $bytes = app(\App\Services\StudentCouncilMembersWorkbook::class)->create($rows);
    $file = tempnam(sys_get_temp_dir(), 'cloud-photo-test-');
    try {
        file_put_contents($file, $bytes); $zip = new \ZipArchive;
        expect($zip->open($file))->toBeTrue();
        expect($zip->getFromName('xl/drawings/drawing1.xml'))->toContain('Student photo');
        $zip->close();
    } finally { @unlink($file); }
    Storage::disk('public')->assertMissing($this->student->photo_path);
    expect(DB::table('student_photo_cloud_copies')->first()->object_key)->toBe($mapping->object_key);
    Storage::disk('idrive_documents')->put($mapping->object_key, 'corrupted');
    expect($images->read($this->student->photo_path, true, $this->student))->toBeNull();
});

it('aligns photos to original public names while retaining old cloud objects and signed delivery behavior', function () {
    $old = $this->cloud->copy($this->student, $this->cloud->review($this->student));
    $this->artisan('student-photos:align-folders')->assertSuccessful();
    expect(DB::table('student_photo_cloud_copies')->first()->object_key)->toBe($old['object_key']);
    $this->artisan('student-photos:align-folders', ['--record-id' => [$this->student->id], '--copy' => true])->assertSuccessful();
    $row = DB::table('student_photo_cloud_copies')->first();
    expect($row->object_key)->toBe('public/student_photos/sample.png')
        ->and(json_decode($row->previous_object_keys, true)[0]['object_key'])->toBe($old['object_key'])
        ->and($this->student->fresh()->photo_path)->toBe('student_photos/sample.png');
    Storage::disk('idrive_documents')->assertExists($old['object_key']);
    Storage::disk('public')->assertExists('student_photos/sample.png');
    config(['student_photos.cloud_serve' => true]);
    $response = $this->cloud->image($this->student);
    expect($response->headers->get('X-Student-Photo-Source'))->toBe('idrive')->and($response->getContent())->toBe($this->bytes);
    $this->artisan('student-photos:align-folders', ['--record-id' => [$this->student->id], '--copy' => true])->assertSuccessful();
    expect(json_decode(DB::table('student_photo_cloud_copies')->first()->previous_object_keys, true))->toHaveCount(1);
});

it('stores new folder-mode copies and refuses to overwrite different contents at the same original filename', function () {
    config(['student_photos.cloud_layout' => 'folders']);
    $review = $this->cloud->review($this->student);
    $result = $this->cloud->copy($this->student, $review);
    expect($result['object_key'])->toBe('public/student_photos/sample.png');
    $new = UploadedFile::fake()->image('new.png', 25, 35);
    Storage::disk('public')->put($this->student->photo_path, file_get_contents($new->getRealPath()));
    expect(fn () => $this->cloud->copy($this->student, $this->cloud->review($this->student)))->toThrow(RuntimeException::class, 'verification');
    expect(Storage::disk('idrive_documents')->get($result['object_key']))->toBe($this->bytes)
        ->and(DB::table('student_photo_cloud_copies')->count())->toBe(1);
});

it('requires copied current photos and rejects corrupt alignment sources without switching mappings', function () {
    $this->artisan('student-photos:align-folders', ['--copy' => true])->assertFailed();
    $this->artisan('student-photos:align-folders', ['--record-id' => [$this->student->id], '--copy' => true])->assertFailed();
    $old = $this->cloud->copy($this->student, $this->cloud->review($this->student));
    Storage::disk('idrive_documents')->put($old['object_key'], 'corrupt');
    $this->artisan('student-photos:align-folders', ['--record-id' => [$this->student->id], '--copy' => true])->assertFailed();
    expect(DB::table('student_photo_cloud_copies')->first()->object_key)->toBe($old['object_key']);
    Storage::disk('idrive_documents')->assertMissing('public/student_photos/sample.png');
});

it('preserves aligned mappings when switching future copies back to legacy mode', function () {
    $review = $this->cloud->review($this->student);
    $this->cloud->copy($this->student, $review, 'folders');
    $this->cloud->copy($this->student, $review, 'legacy');
    expect(DB::table('student_photo_cloud_copies')->first()->object_key)->toBe('public/student_photos/sample.png')
        ->and(Storage::disk('idrive_documents')->allFiles())->toHaveCount(1);
});

it('backs up aligned photos at their public path and detects disagreement with a retained server original', function () {
    $this->cloud->copy($this->student, $this->cloud->review($this->student), 'folders');
    config(['backups.idrive_student_photos_sync' => true]);
    $root = storage_path('framework/testing/photo-aligned-'.Str::uuid());
    File::ensureDirectoryExists($root.'/public/student_photos');
    file_put_contents($root.'/public/student_photos/sample.png', $this->bytes);
    $sync = new class($root) extends StorageSyncService {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
    try {
        $manifest = $sync->manifest();
        $path = 'public/student_photos/sample.png';
        expect($manifest['files'])->toHaveCount(1)->and($manifest['files'][$path])->toHaveKey('cloud_photo_id')
            ->and($sync->chunk($path, 0, $manifest['files'][$path]))->toBe($this->bytes);
        file_put_contents($root.'/'.$path, 'different file');
        expect(fn () => $sync->manifest())->toThrow(RuntimeException::class, 'differ');
    } finally { File::deleteDirectory($root); }
});
