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
    DB::table('tb_student')->insert(['id' => 1]);
    DB::table('tb_student_document_type')->insert(['id' => 1, 'name_en' => 'Other']);
    $user = Mockery::mock(User::class)->makePartial();
    $user->forceFill(['id' => 10, 'name' => 'Administrator']);
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $this->actingAs($user);
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_documents');
    config(['student_documents.upload_disk' => 'public',
        'filesystems.disks.idrive_documents.key' => 'test-key',
        'filesystems.disks.idrive_documents.secret' => 'test-secret']);
    $this->uploadDocument = fn () => $this->post('/student-documents', ['student_id' => 1, 'document_type_id' => 1,
        'file' => UploadedFile::fake()->image('sample.png', 8, 8)], ['Accept' => 'application/json']);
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
