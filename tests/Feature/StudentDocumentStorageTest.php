<?php

use App\Models\StudentDocument;
use App\Models\User;
use App\Services\StudentDocumentStorage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutMiddleware([
        \App\Http\Middleware\IsolateVerificationHost::class,
        \App\Http\Middleware\TrackUserPresence::class,
        \App\Http\Middleware\ResolveProgramWorkspace::class,
        \App\Http\Middleware\ResolveCampusContext::class,
        \App\Http\Middleware\EnsurePermission::class,
    ]);
    Schema::create('tb_student', fn (Blueprint $table) => $table->id());
    Schema::create('tb_student_document_type', function (Blueprint $table) {
        $table->id(); $table->string('name_en');
    });
    Schema::create('tb_student_document', function (Blueprint $table) {
        $table->id(); $table->integer('student_id'); $table->integer('document_type_id')->nullable();
        foreach (['document_type','title','document_number','description','file_path','original_filename','mime_type'] as $column) $table->string($column)->nullable();
        $table->date('issue_date')->nullable(); $table->date('expiry_date')->nullable();
        $table->integer('uploaded_by')->nullable(); $table->integer('file_size')->nullable();
        $table->integer('status')->default(1); $table->timestamps(); $table->softDeletes();
    });
    $this->migration = require base_path('database/migrations/2026_12_28_000001_add_storage_tracking_to_student_documents.php');
    $this->migration->up();
    (require base_path('database/migrations/2026_12_28_000002_track_student_document_migration_sources.php'))->up();
    (require base_path('database/migrations/2026_12_29_000001_track_student_document_previous_locations.php'))->up();
    DB::table('tb_student')->insert(['id' => 1]);
    DB::table('tb_student_document_type')->insert(['id' => 1, 'name_en' => 'Other']);
    $user = Mockery::mock(User::class)->makePartial();
    $user->forceFill(['id' => 10, 'name' => 'Administrator']);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $this->actingAs($user);
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_documents');
    config(['student_documents.upload_disk' => 'public', 'student_documents.cloud_layout' => 'legacy',
        'filesystems.disks.idrive_documents.key' => 'test-key',
        'filesystems.disks.idrive_documents.secret' => 'test-secret']);
    $this->uploadDocument = fn () => $this->post('/student-documents', ['student_id' => 1, 'document_type_id' => 1,
        'file' => UploadedFile::fake()->image('sample.png', 8, 8)], ['Accept' => 'application/json']);
});

it('quarantines only the current fallback reversibly and proves cloud-only view and download', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $bytes = Storage::disk('local')->get($document->local_mirror_path);
    $root = storage_path('framework/testing/document-quarantine-'.bin2hex(random_bytes(6)));
    $quarantine = new class($root) extends \App\Services\StudentDocumentMirrorQuarantine {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
    app()->instance(\App\Services\StudentDocumentMirrorQuarantine::class, $quarantine);
    try {
        $document->legacy_public_path = 'student-documents/original.png'; $document->save();
        Storage::disk('public')->put($document->legacy_public_path, $bytes);
        $before = (array) DB::table('tb_student_document')->first();
        $this->artisan('student-documents:stage-local-mirror', ['--id' => $document->id])->assertSuccessful();
        Storage::disk('local')->assertExists($document->local_mirror_path);
        $run = $quarantine->stage($document->id);
        Storage::disk('local')->assertMissing($document->local_mirror_path);
        Storage::disk('public')->assertExists($document->legacy_public_path);
        expect(file_get_contents($root.'/'.$run.'/mirror.bin'))->toBe($bytes)
            ->and((array) DB::table('tb_student_document')->first())->toBe($before);
        expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($bytes);
        expect($this->get('/student-documents/'.$document->id.'/download')->assertOk()->streamedContent())->toBe($bytes);
        // Legacy original cannot mask a failed cloud-only delivery test.
        Storage::disk('idrive_documents')->put($document->file_path, 'corrupt');
        $this->getJson('/student-documents/'.$document->id.'/view')->assertStatus(503);
        $quarantine->restore($run); // Restore does not require cloud availability.
        $quarantine->restore($run); // Safe repeat.
        expect(Storage::disk('local')->get($document->local_mirror_path))->toBe($bytes);
        expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($bytes);
        $this->artisan('student-documents:stage-local-mirror', ['--restore' => '../escape'])->assertFailed();
    } finally { \Illuminate\Support\Facades\File::deleteDirectory($root); }
});

it('refuses to replace a different fallback while restoring a quarantined mirror', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $root = storage_path('framework/testing/document-quarantine-'.bin2hex(random_bytes(6)));
    $quarantine = new class($root) extends \App\Services\StudentDocumentMirrorQuarantine {
        public function __construct(private string $directory) {}
        public function root(): string { return $this->directory; }
    };
    try {
        $run = $quarantine->stage($document->id);
        Storage::disk('local')->put($document->local_mirror_path, 'different');
        expect(fn () => $quarantine->restore($run))->toThrow(RuntimeException::class, 'different contents');
        expect(Storage::disk('local')->get($document->local_mirror_path))->toBe('different')
            ->and(is_file($root.'/'.$run.'/mirror.bin'))->toBeTrue();
    } finally { \Illuminate\Support\Facades\File::deleteDirectory($root); }
});

it('audits cloud document local copies without deleting originals mirrors or changing mappings', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $bytes = Storage::disk('local')->get($document->local_mirror_path);
    Storage::disk('public')->put('student-documents/original.png', $bytes);
    $document->legacy_public_path = 'student-documents/original.png';
    $document->save();
    $before = DB::table('tb_student_document')->first();
    $rows = app(\App\Services\StudentDocumentLocalAudit::class)->review($document);
    expect(array_column($rows, 'status'))->toBe(['review candidate', 'review candidate']);
    $this->artisan('student-documents:audit-local-copies', ['--id' => [$document->id]])->assertSuccessful();
    expect((array) DB::table('tb_student_document')->first())->toBe((array) $before);
    Storage::disk('public')->assertExists('student-documents/original.png');
    Storage::disk('local')->assertExists($document->local_mirror_path);
    expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($bytes);
    Storage::disk('idrive_documents')->put($document->file_path, 'corrupt');
    $this->artisan('student-documents:audit-local-copies', ['--id' => [$document->id]])
        ->expectsOutputToContain('blocked: cloud verification or metadata failed')->assertFailed();
    Storage::disk('local')->assertExists($document->local_mirror_path);
});

it('blocks shared legacy originals divergent mirrors and unsafe paths during a local copy audit', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $bytes = Storage::disk('local')->get($document->local_mirror_path);
    $document->legacy_public_path = 'student-documents/shared.png'; $document->save();
    Storage::disk('public')->put($document->legacy_public_path, $bytes);
    $shared = StudentDocument::create(['student_id' => 1, 'storage_disk' => 'public', 'file_path' => $document->legacy_public_path]);
    $shared->delete(); // Soft-deleted references are still protected.
    $audit = app(\App\Services\StudentDocumentLocalAudit::class);
    $rows = $audit->review($document);
    expect($rows[1]['status'])->toBe('blocked: another document references this path');
    Storage::disk('local')->put($document->local_mirror_path, 'different');
    expect($audit->review($document)[0]['status'])->toBe('blocked: unsafe, unreadable or different local bytes');
    $document->legacy_public_path = '../outside.pdf';
    expect($audit->review($document)[1]['status'])->toBe('blocked: unsafe, unreadable or different local bytes');
    $this->artisan('student-documents:audit-local-copies', ['--id' => [$shared->id]])->assertFailed();
    $this->artisan('student-documents:audit-local-copies', ['--id' => ['invalid']])->assertFailed();
});

it('finds cross-module filename references including JSON and distinguishes tracking metadata', function () {
    Schema::create('cleanup_other_module', function (Blueprint $table) { $table->id(); $table->text('documents'); });
    DB::table('cleanup_other_module')->insert(['documents' => json_encode(['path' => 'private/idrive-student-documents/source_123.pdf'])]);
    DB::table('cleanup_other_module')->insert(['documents' => 'sourceX123.pdf']);
    StudentDocument::create(['student_id' => 1, 'file_path' => 'student-documents/source_123.pdf']);
    $result = app(\App\Services\StudentDocumentReferenceAudit::class)->search(['private/idrive-student-documents/source_123.pdf']);
    $other = collect($result['matches'])->firstWhere('table', 'cleanup_other_module');
    $metadata = collect($result['matches'])->firstWhere('table', 'tb_student_document');
    expect($other['count'])->toBe(1)->and($other['kind'])->toBe('possible reference; retain file')
        ->and($metadata['kind'])->toBe('tracking metadata; review separately');
    expect($result['complete'])->toBeTrue();
    $partial = app(\App\Services\StudentDocumentReferenceAudit::class)->search(['public/source_123.pdf'], seconds: 0);
    expect($partial['complete'])->toBeFalse()->and($partial['stopped_table'])->not->toBeNull();
});

it('reads reference tables in batches and resumes from the printed row cursor without exposing values', function () {
    Schema::create('cleanup_batch_references', function (Blueprint $table) { $table->id(); $table->text('payload'); });
    DB::table('cleanup_batch_references')->insert(array_fill(0, 205, ['payload' => 'PRIVATE CONTENT file_123.pdf']));
    $progress = [];
    $result = app(\App\Services\StudentDocumentReferenceAudit::class)->search(['public/file_123.pdf'],
        function ($line) use (&$progress) { $progress[] = $line; }, startTable: 'cleanup_batch_references', startCursor: 100);
    $match = collect($result['matches'])->firstWhere('table', 'cleanup_batch_references');
    expect($match['count'])->toBe(105)->and($result['resumed'])->toBeTrue()->and($result['complete'])->toBeTrue()
        ->and(implode(' ', $progress))->toContain('resume cursor 200')->not->toContain('PRIVATE CONTENT');
    expect(fn () => app(\App\Services\StudentDocumentReferenceAudit::class)->search(['public/file.pdf'], startTable: 'unknown_table'))
        ->toThrow(RuntimeException::class, 'Unknown resume table');
});

it('prepares an exact read-only legacy cleanup list only after the current mirror is absent', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $bytes = Storage::disk('local')->get($document->local_mirror_path);
    $document->legacy_public_path = 'student-documents/legacy.png';
    $document->previous_storage_locations = [['local_mirror_path' => 'idrive-student-documents/previous.png']];
    $document->save();
    Storage::disk('public')->put($document->legacy_public_path, $bytes);
    Storage::disk('local')->put('idrive-student-documents/previous.png', $bytes);
    $this->artisan('student-documents:preview-legacy-cleanup')->assertFailed();
    $this->artisan('student-documents:preview-legacy-cleanup', ['--id' => [$document->id]])->assertFailed();
    Storage::disk('local')->delete($document->local_mirror_path);
    $before = (array) DB::table('tb_student_document')->first();
    $this->artisan('student-documents:preview-legacy-cleanup', ['--id' => [$document->id]])
        ->expectsOutputToContain('Cleanup preview: 2 files; '.(strlen($bytes) * 2).' bytes.')
        ->expectsOutputToContain('Review code:')->assertSuccessful();
    Storage::disk('public')->assertExists($document->legacy_public_path);
    Storage::disk('local')->assertExists('idrive-student-documents/previous.png');
    expect((array) DB::table('tb_student_document')->first())->toBe($before);
    Storage::disk('local')->put('idrive-student-documents/previous.png', 'changed');
    $this->artisan('student-documents:preview-legacy-cleanup', ['--id' => [$document->id]])->assertFailed();
});

it('requires the reviewed code and backup confirmation and deletes only the exact legacy copies', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $bytes = Storage::disk('local')->get($document->local_mirror_path);
    $document->legacy_public_path = 'student-documents/to-clean.png';
    $document->previous_storage_locations = [['local_mirror_path' => 'idrive-student-documents/old-clean.png']];
    $document->save();
    Storage::disk('public')->put($document->legacy_public_path, $bytes);
    Storage::disk('local')->put('idrive-student-documents/old-clean.png', $bytes);
    Storage::disk('local')->put('unrelated/keep.pdf', 'keep');
    Storage::disk('local')->delete($document->local_mirror_path);
    $before = (array) DB::table('tb_student_document')->first();
    $options = ['--id' => [$document->id]];
    \Illuminate\Support\Facades\Artisan::call('student-documents:preview-legacy-cleanup', $options);
    preg_match('/Review code: ([a-f0-9]{64})/', \Illuminate\Support\Facades\Artisan::output(), $match);
    $code = $match[1];
    $this->artisan('student-documents:preview-legacy-cleanup', $options + ['--delete' => true, '--confirm' => $code])->assertFailed();
    $this->artisan('student-documents:preview-legacy-cleanup', $options + ['--delete' => true, '--confirm' => str_repeat('0', 64), '--backup-confirmed' => true])->assertFailed();
    Storage::disk('public')->assertExists($document->legacy_public_path);
    $journalRoot = storage_path('idrive-document-cleanup/legacy-deletions');
    $oldJournals = glob($journalRoot.'/*.json') ?: [];
    try {
        $this->artisan('student-documents:preview-legacy-cleanup', $options + ['--delete' => true, '--confirm' => $code, '--backup-confirmed' => true])
            ->expectsOutputToContain('Removed 2 reviewed legacy local files')->assertSuccessful();
        Storage::disk('public')->assertMissing($document->legacy_public_path);
        Storage::disk('local')->assertMissing('idrive-student-documents/old-clean.png');
        Storage::disk('local')->assertExists('unrelated/keep.pdf');
        Storage::disk('idrive_documents')->assertExists($document->file_path);
        expect((array) DB::table('tb_student_document')->first())->toBe($before);
        expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($bytes);
    } finally {
        foreach (array_diff(glob($journalRoot.'/*.json') ?: [], $oldJournals) as $journal) unlink($journal);
    }
});

it('keeps new uploads local by default and serves legacy records without storage metadata', function () {
    ($this->uploadDocument)()->assertOk()->assertJsonPath('data.storage_disk', 'public');
    $document = StudentDocument::firstOrFail();
    $document->storage_disk = null; $document->save();
    $content = Storage::disk('public')->get($document->file_path);
    expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($content);
    $this->deleteJson('/student-documents/'.$document->id)->assertOk();
    Storage::disk('public')->assertMissing($document->file_path);
    expect($document->fresh()->deleted_at)->not->toBeNull();
});

it('verifies private cloud uploads and local mirrors and preserves reads when the switch is turned off', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    $response = ($this->uploadDocument)()->assertOk()->assertJsonPath('data.storage_disk', 'idrive_documents');
    expect($response->json('data'))->not->toHaveKey('local_mirror_path')->not->toHaveKey('file_sha256');
    $document = StudentDocument::firstOrFail();
    $content = Storage::disk('idrive_documents')->get($document->file_path);
    expect(hash('sha256', $content))->toBe($document->file_sha256)
        ->and(Storage::disk('local')->get($document->local_mirror_path))->toBe($content)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
    config(['student_documents.upload_disk' => 'public']);
    $view = $this->get('/student-documents/'.$document->id.'/view')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($view->headers->get('Content-Disposition'))->toContain('inline')
        ->and($view->headers->get('Cache-Control'))->toContain('private')
        ->and($view->streamedContent())->toBe($content);
    $download = $this->get('/student-documents/'.$document->id.'/download')->assertOk();
    expect($download->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($download->streamedContent())->toBe($content);
    $this->deleteJson('/student-documents/'.$document->id)->assertOk();
    Storage::disk('idrive_documents')->assertMissing($document->file_path);
    Storage::disk('local')->assertMissing($document->local_mirror_path);
    expect($document->fresh()->storage_cleanup_pending)->toBeFalsy()->and($document->fresh()->deleted_at)->not->toBeNull();
});

it('uses only a verified local fallback when remote contents are missing or corrupt', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $content = Storage::disk('local')->get($document->local_mirror_path);
    Storage::disk('idrive_documents')->put($document->file_path, 'corrupt');
    expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($content);
    Storage::disk('idrive_documents')->delete($document->file_path);
    expect($this->get('/student-documents/'.$document->id.'/download')->assertOk()->streamedContent())->toBe($content);
    Storage::disk('local')->put($document->local_mirror_path, 'also corrupt');
    $this->getJson('/student-documents/'.$document->id.'/view')->assertStatus(503);
});

it('rejects unconfigured storage without inserting a record and ignores client storage fields', function () {
    config(['student_documents.upload_disk' => 'unknown']);
    ($this->uploadDocument)()->assertStatus(503);
    expect(StudentDocument::count())->toBe(0);
    config(['student_documents.upload_disk' => 'idrive_documents', 'filesystems.disks.idrive_documents.key' => null]);
    ($this->uploadDocument)()->assertStatus(503);
    expect(StudentDocument::count())->toBe(0);
    config(['student_documents.upload_disk' => 'public']);
    $this->post('/student-documents', ['student_id' => 1, 'document_type_id' => 1,
        'storage_disk' => 'idrive_documents', 'local_mirror_path' => 'other-record',
        'file' => UploadedFile::fake()->image('sample.png')], ['Accept' => 'application/json'])->assertOk();
    expect(StudentDocument::first()->storage_disk)->toBe('public')->and(StudentDocument::first()->local_mirror_path)->toBeNull();
});

it('keeps authenticated and action permission checks before cloud access', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $this->withMiddleware(\App\Http\Middleware\EnsurePermission::class);
    auth()->user()->shouldReceive('hasPermission')->andReturn(false);
    $this->getJson('/student-documents/'.$document->id.'/view')->assertForbidden();
    $this->getJson('/student-documents/'.$document->id.'/download')->assertForbidden();
    $this->deleteJson('/student-documents/'.$document->id)->assertForbidden();
    ($this->uploadDocument)()->assertForbidden();
    auth()->logout();
    $this->getJson('/student-documents/'.$document->id.'/view')->assertUnauthorized();
    expect(StudentDocument::count())->toBe(1);
    Storage::disk('idrive_documents')->assertExists($document->file_path);
});

it('sends private upload options and handles provider failures without leaking details', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    $local = Storage::disk('local');
    $remote = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $remote->shouldReceive('writeStream')->once()->withArgs(fn ($path, $stream, $options) =>
        is_resource($stream) && $options['visibility'] === 'private' && $options['ContentType'] === 'image/png')
        ->andThrow(new RuntimeException('secret-signed-url'));
    $remote->shouldReceive('delete')->once()->andReturn(true);
    $remote->shouldReceive('exists')->once()->andReturn(false);
    Storage::shouldReceive('disk')->with('idrive_documents')->andReturn($remote);
    Storage::shouldReceive('disk')->with('local')->andReturn($local);
    $response = ($this->uploadDocument)()->assertStatus(503);
    expect($response->getContent())->not->toContain('secret-signed-url')->and(StudentDocument::count())->toBe(0);
    $local->assertDirectoryEmpty('/');
});

it('blocks altered cloud paths from reading or deleting unrelated objects', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $local = Storage::disk('local');
    $local->put('private/unrelated', 'keep');
    $document->local_mirror_path = 'private/unrelated'; $document->save();
    $this->getJson('/student-documents/'.$document->id.'/view')->assertStatus(503);
    $this->deleteJson('/student-documents/'.$document->id)->assertOk();
    $local->assertExists('private/unrelated');
    expect((bool) $document->fresh()->storage_cleanup_pending)->toBeTrue();
});

it('cleans uncommitted upload objects if inserting the database record fails', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    Schema::table('tb_student_document', fn (Blueprint $table) => $table->dropColumn('title'));
    $this->post('/student-documents', ['student_id' => 1, 'document_type_id' => 1, 'title' => 'trigger database failure',
        'file' => UploadedFile::fake()->image('sample.png')], ['Accept' => 'application/json'])->assertStatus(500);
    expect(StudentDocument::count())->toBe(0);
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    Storage::disk('local')->assertDirectoryEmpty('/');
});

it('refuses rollback that would discard live cloud document locations', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    expect(fn () => $this->migration->down())->toThrow(RuntimeException::class, 'Keep storage tracking');
    expect(Schema::hasColumn('tb_student_document', 'storage_disk'))->toBeTrue();
});

it('keeps deletion pending through an outage and retries only already deleted documents', function () {
    config(['student_documents.upload_disk' => 'idrive_documents']);
    ($this->uploadDocument)()->assertOk();
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $active = StudentDocument::latest('id')->firstOrFail();
    $remote = Storage::disk('idrive_documents');
    $local = Storage::disk('local');
    $failing = Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $failing->shouldReceive('delete')->andThrow(new RuntimeException('provider-secret-url'));
    $offline = true;
    Storage::shouldReceive('disk')->with('idrive_documents')->andReturnUsing(function () use (&$offline, $failing, $remote) {
        return $offline ? $failing : $remote;
    });
    Storage::shouldReceive('disk')->with('local')->andReturn($local);
    $this->deleteJson('/student-documents/'.$document->id)->assertOk();
    $deleted = StudentDocument::withTrashed()->findOrFail($document->id);
    expect($deleted->deleted_at)->not->toBeNull()->and((bool) $deleted->storage_cleanup_pending)->toBeTrue();
    $this->getJson('/student-documents/'.$document->id.'/view')->assertNotFound();
    $offline = false;
    $this->artisan('student-documents:retry-cleanup')->assertSuccessful();
    expect((bool) $deleted->fresh()->storage_cleanup_pending)->toBeFalse();
    $remote->assertMissing($document->file_path); $local->assertMissing($document->local_mirror_path);
    $remote->assertExists($active->file_path); $local->assertExists($active->local_mirror_path);
});

it('previews and migrates only selected existing documents while retaining originals and skipping completed IDs', function () {
    ($this->uploadDocument)()->assertOk();
    ($this->uploadDocument)()->assertOk();
    $first = StudentDocument::firstOrFail();
    $second = StudentDocument::latest('id')->firstOrFail();
    $oldPath = $first->file_path;
    $original = Storage::disk('public')->get($oldPath);
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$first->id]])->assertSuccessful();
    expect($first->fresh()->storage_disk)->toBe('public');
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$first->id], '--copy' => true])->assertSuccessful();
    $migrated = $first->fresh();
    expect($migrated->storage_disk)->toBe('idrive_documents')->and($migrated->legacy_public_path)->toBe($oldPath)
        ->and($migrated->cloud_migrated_at)->not->toBeNull()->and($second->fresh()->storage_disk)->toBe('public')
        ->and(Storage::disk('public')->get($oldPath))->toBe($original)
        ->and(Storage::disk('idrive_documents')->get($migrated->file_path))->toBe($original);
    expect($this->get('/student-documents/'.$first->id.'/view')->assertOk()->streamedContent())->toBe($original);
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$first->id], '--copy' => true])->assertSuccessful();
    expect(Storage::disk('idrive_documents')->allFiles())->toHaveCount(1);
    $this->deleteJson('/student-documents/'.$first->id)->assertOk();
    Storage::disk('public')->assertExists($oldPath);
});

it('rejects migration without explicit IDs and preflights missing or invalid sources before writing', function () {
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $this->artisan('student-documents:migrate-idrive', ['--copy' => true])->assertFailed();
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$document->id, 99999], '--copy' => true])->assertFailed();
    Storage::disk('public')->delete($document->file_path);
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$document->id], '--copy' => true])->assertFailed();
    expect($document->fresh()->storage_disk)->toBe('public');
    $document->file_path = '../secret'; $document->save();
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$document->id], '--copy' => true])->assertFailed();
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
});

it('leaves legacy records and originals intact if cloud migration cannot complete', function () {
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    config(['filesystems.disks.idrive_documents.key' => null]);
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$document->id], '--copy' => true])->assertFailed();
    expect($document->fresh()->storage_disk)->toBe('public');
    Storage::disk('public')->assertExists($document->file_path);
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
});

it('rejects source changes after review without touching cloud or database', function () {
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $migration = app(\App\Services\StudentDocumentMigration::class);
    $review = $migration->review($document);
    Storage::disk('public')->put($document->file_path, 'changed');
    expect(fn () => $migration->migrate($document, $review))->toThrow(RuntimeException::class, 'changed');
    Storage::disk('idrive_documents')->assertDirectoryEmpty('/');
    expect($document->fresh()->storage_disk)->toBe('public');
});

it('stores new folder-layout uploads privately and serves downloads and fallback before deleting current copies', function () {
    config(['student_documents.upload_disk' => 'idrive_documents', 'student_documents.cloud_layout' => 'folders']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    expect($document->file_path)->toStartWith('public/student-documents/');
    $bytes = Storage::disk('idrive_documents')->get($document->file_path);
    expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($bytes);
    Storage::disk('idrive_documents')->delete($document->file_path);
    expect($this->get('/student-documents/'.$document->id.'/download')->assertOk()->streamedContent())->toBe($bytes);
    $this->deleteJson('/student-documents/'.$document->id)->assertOk();
    Storage::disk('local')->assertMissing($document->local_mirror_path);
});

it('aligns migrated documents to already copied original filenames and retains old copies and a history record', function () {
    config(['student_documents.cloud_layout' => 'legacy']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $originalPath = $document->file_path;
    $bytes = Storage::disk('public')->get($originalPath);
    $this->artisan('student-documents:migrate-idrive', ['--id' => [$document->id], '--copy' => true])->assertSuccessful();
    $document = $document->fresh();
    $oldCloud = $document->file_path; $oldMirror = $document->local_mirror_path;
    Storage::disk('idrive_documents')->put('public/'.$originalPath, $bytes);
    $this->artisan('student-documents:align-folders', ['--id' => [$document->id]])->assertSuccessful();
    expect($document->fresh()->file_path)->toBe($oldCloud);
    $this->artisan('student-documents:align-folders', ['--id' => [$document->id], '--copy' => true])->assertSuccessful();
    $document = $document->fresh();
    expect($document->file_path)->toBe('public/'.$originalPath)->and($document->previous_storage_locations[0]['path'])->toBe($oldCloud);
    Storage::disk('idrive_documents')->assertExists($oldCloud);
    Storage::disk('local')->assertExists($oldMirror);
    Storage::disk('public')->assertExists($originalPath);
    expect($this->get('/student-documents/'.$document->id.'/view')->assertOk()->streamedContent())->toBe($bytes);
    $this->artisan('student-documents:align-folders', ['--id' => [$document->id], '--copy' => true])->assertSuccessful();
    expect($document->fresh()->previous_storage_locations)->toHaveCount(1);
    $this->deleteJson('/student-documents/'.$document->id)->assertOk();
    Storage::disk('idrive_documents')->assertMissing($document->file_path);
    Storage::disk('idrive_documents')->assertExists($oldCloud);
});

it('refuses conflicting folder copies and keeps active mappings unchanged', function () {
    config(['student_documents.upload_disk' => 'idrive_documents', 'student_documents.cloud_layout' => 'legacy']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    Storage::disk('idrive_documents')->put('public/'.$document->file_path, 'different existing file');
    $this->artisan('student-documents:align-folders', ['--id' => [$document->id], '--copy' => true])->assertFailed();
    expect($document->fresh()->file_path)->toBe($document->file_path)->and($document->fresh()->previous_storage_locations)->toBeNull()
        ->and(Storage::disk('idrive_documents')->get('public/'.$document->file_path))->toBe('different existing file');
    $this->artisan('student-documents:align-folders', ['--copy' => true])->assertFailed();
});

it('retains source mappings and reusable target copies if switching the database record fails', function () {
    config(['student_documents.upload_disk' => 'idrive_documents', 'student_documents.cloud_layout' => 'legacy']);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    Schema::table('tb_student_document', fn (Blueprint $table) => $table->dropColumn('previous_storage_locations'));
    $this->artisan('student-documents:align-folders', ['--id' => [$document->id], '--copy' => true])->assertFailed();
    expect($document->fresh()->file_path)->toBe($document->file_path);
    Storage::disk('idrive_documents')->assertExists($document->file_path);
    Storage::disk('idrive_documents')->assertExists('public/'.$document->file_path);
});

it('serves inline PDFs without the sandbox directive that blocks the Chromium viewer', function (string $disk) {
    config(['student_documents.upload_disk' => $disk]);
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $bytes = "%PDF-1.4\nPDF preview header regression fixture\n%%EOF";
    Storage::disk($disk)->put($document->file_path, $bytes);
    if ($disk === 'idrive_documents') Storage::disk('local')->put($document->local_mirror_path, $bytes);
    $document->update(['mime_type' => 'application/pdf', 'original_filename' => 'student-record.pdf',
        'file_size' => strlen($bytes), 'file_sha256' => hash('sha256', $bytes)]);
    $preview = $this->get('/student-documents/'.$document->id.'/view')->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($preview->headers->get('Content-Disposition'))->toContain('inline')
        ->and($preview->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; style-src 'unsafe-inline'")
        ->and($preview->headers->get('Cache-Control'))->toContain('private')
        ->and($preview->streamedContent())->toBe($bytes);
    $download = $this->get('/student-documents/'.$document->id.'/download')->assertOk();
    expect($download->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($download->headers->get('Content-Security-Policy'))->toStartWith('sandbox;')
        ->and($download->streamedContent())->toBe($bytes);
    if ($disk === 'idrive_documents') {
        Storage::disk($disk)->delete($document->file_path);
        $fallback = $this->get('/student-documents/'.$document->id.'/view')->assertOk();
        expect($fallback->headers->get('Content-Security-Policy'))->not->toContain('sandbox')
            ->and($fallback->streamedContent())->toBe($bytes);
    }
})->with(['public', 'idrive_documents']);

it('retains sandboxing for image previews and forces active content to download', function () {
    ($this->uploadDocument)()->assertOk();
    $document = StudentDocument::firstOrFail();
    $image = $this->get('/student-documents/'.$document->id.'/view')->assertOk();
    expect($image->headers->get('Content-Security-Policy'))->toStartWith('sandbox;');
    $image->streamedContent();
    $document->update(['mime_type' => 'text/html', 'original_filename' => 'document.html']);
    $active = $this->get('/student-documents/'.$document->id.'/view')->assertOk();
    expect($active->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($active->headers->get('Content-Security-Policy'))->toStartWith('sandbox;');
    $active->streamedContent();
});
