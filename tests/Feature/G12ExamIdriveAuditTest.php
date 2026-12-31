<?php

use App\Models\G12ExamFile;
use App\Services\IdriveUploadSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_documents');
    config(['filesystems.disks.idrive_documents.key' => 'key', 'filesystems.disks.idrive_documents.secret' => 'secret']);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    Schema::create('tb_g12_exam_file', function (Blueprint $table) {
        $table->id(); $table->unsignedBigInteger('record_id'); $table->string('kind');
        $table->string('path'); $table->string('thumbnail_path')->nullable();
        $table->unsignedBigInteger('size'); $table->unsignedBigInteger('thumbnail_size')->nullable();
        $table->string('original_name')->nullable(); $table->string('mime')->nullable();
        $table->unsignedBigInteger('uploaded_by')->nullable();
        $table->unsignedInteger('width')->nullable(); $table->unsignedInteger('height')->nullable();
        $table->string('sha256'); $table->timestamps();
    });
    $this->path = 'g12_national_exam_documents/2026/student/soft_certificate/test/master.webp';
    $this->thumb = 'g12_national_exam_documents/2026/student/soft_certificate/test/master_thumbnail.webp';
    Storage::disk('local')->put($this->path, 'master');
    Storage::disk('local')->put($this->thumb, 'thumb');
    $this->file = G12ExamFile::create(['record_id' => 22, 'kind' => 'soft_certificate', 'path' => $this->path,
        'thumbnail_path' => $this->thumb, 'size' => 6, 'thumbnail_size' => 5, 'sha256' => hash('sha256', 'master')]);
    $sync = app(IdriveUploadSync::class);
    foreach ($sync->files() as $source) $sync->copy($sync->scope(), $source, $sync->describe($source));
});

it('prints a bounded continuation and excludes records beyond the preserved upper ID', function () {
    $second = $this->file->replicate(); $second->save();
    $third = $this->file->replicate(); $third->save();
    $this->artisan('g12-exams:audit-idrive-files', ['--batch' => true, '--limit' => 1, '--through-id' => $second->id])
        ->expectsOutputToContain('--after-id='.$this->file->id.' --through-id='.$second->id)->assertSuccessful();
    $this->artisan('g12-exams:audit-idrive-files', ['--batch' => true, '--after-id' => $this->file->id, '--through-id' => $second->id])
        ->expectsOutputToContain('Exam file records checked: 1;')
        ->expectsOutputToContain('Reached the end')->assertSuccessful();
    $this->artisan('g12-exams:audit-idrive-files', ['--batch' => true, '--after-id' => $third->id, '--through-id' => $third->id])
        ->expectsOutputToContain('Exam file records checked: 0;')->assertSuccessful();
});

it('does not print a continuation when a batch contains failures', function () {
    Storage::disk('idrive_documents')->put('private/'.$this->path, 'wrong');
    $this->artisan('g12-exams:audit-idrive-files', ['--batch' => true, '--limit' => 100])
        ->expectsOutputToContain('rerun this same batch')->assertFailed();
    $this->artisan('g12-exams:audit-idrive-files', ['--batch' => true, '--id' => [$this->file->id]])->assertFailed();
    $this->artisan('g12-exams:audit-idrive-files', ['--after-id' => 1])->assertFailed();
    $this->artisan('g12-exams:audit-idrive-files', ['--batch' => true, '--limit' => 101])->assertFailed();
});

it('freshly verifies both copies without changing local files, cloud objects or database', function () {
    $before = DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g12-exams:audit-idrive-files')->expectsOutputToContain('copies checked: 2; failures: 0')->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before)
        ->and(G12ExamFile::find($this->file->id)->path)->toBe($this->path)
        ->and(Storage::disk('local')->get($this->path))->toBe('master')
        ->and(Storage::disk('local')->get($this->thumb))->toBe('thumb')
        ->and(Storage::disk('idrive_documents')->get('private/'.$this->path))->toBe('master');
});

it('inventories missing tracked and untracked local files without reading cloud or changing files', function () {
    Storage::disk('local')->delete($this->thumb);
    Storage::disk('local')->put('g12_national_exam_documents/untracked.pdf','unknown');
    Storage::disk('idrive_documents')->deleteDirectory('/');
    $before=DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g12-exams:inventory-local-documents')->expectsTable(['Measure','Count'],[
        ['Document records',1],['Distinct tracked paths',2],['Existing tracked local files',1],
        ['Already absent tracked paths',1],['Shared tracked references',0],['Unsafe/unreadable entries',0],
        ['Existing tracked bytes',6],['Existing tracked MiB','0.00'],
        ['Untracked physical files (may include portraits)',1],['Untracked MiB','0.00'],
    ])->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before)
        ->and(Storage::disk('local')->get($this->path))->toBe('master');
    Storage::disk('local')->assertMissing($this->thumb);
    Storage::disk('local')->assertExists('g12_national_exam_documents/untracked.pdf');
    $this->file->update(['path'=>'g12_national_exam_documents/../outside']);
    $this->artisan('g12-exams:inventory-local-documents')->assertFailed();
});

it('detects same-size cloud corruption despite a matching receipt', function () {
    Storage::disk('idrive_documents')->put('private/'.$this->thumb, 'wrong');
    $this->artisan('g12-exams:audit-idrive-files')->expectsOutputToContain('failures: 1')->assertFailed();
    expect(Storage::disk('local')->get($this->thumb))->toBe('thumb');
});

it('requires receipt and model hash agreement', function () {
    DB::table('idrive_upload_receipts')->delete();
    $this->file->update(['sha256' => hash('sha256', 'different')]);
    $this->artisan('g12-exams:audit-idrive-files')->expectsOutputToContain('failures: 2')->assertFailed();
});

it('rejects paths outside the document folder and nonexistent IDs', function () {
    $this->file->update(['path' => 'g12_national_exam_documents/../secret']);
    $this->artisan('g12-exams:audit-idrive-files', ['--id' => [$this->file->id]])->assertFailed();
    $this->artisan('g12-exams:audit-idrive-files', ['--id' => [999]])->assertFailed();
    $this->artisan('g12-exams:audit-idrive-files', ['--limit' => 11])->assertFailed();
});

it('does not treat missing local files as verified cleanup candidates', function () {
    Storage::disk('local')->delete($this->path);
    $this->artisan('g12-exams:audit-idrive-files')->expectsOutputToContain('failures: 1')->assertFailed();
    Storage::disk('idrive_documents')->assertExists('private/'.$this->path);
});

it('audits actual cloud bytes with absent local copies without restoring files or accepting corruption', function () {
    config(['g12_exam_storage.cloud_serve'=>true]);
    Storage::disk('local')->delete([$this->path,$this->thumb]);
    $before=DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('g12-exams:audit-idrive-files',['--id'=>[$this->file->id],'--cloud-only'=>true])
        ->expectsOutputToContain('copies checked: 2; failures: 0')->assertSuccessful();
    Storage::disk('local')->assertMissing($this->path);Storage::disk('local')->assertMissing($this->thumb);
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before);
    Storage::disk('idrive_documents')->put('private/'.$this->thumb,'wrong');
    $this->artisan('g12-exams:audit-idrive-files',['--id'=>[$this->file->id],'--cloud-only'=>true])
        ->expectsOutputToContain('Cloud verification failed')->expectsOutputToContain('failures: 1')->assertFailed();
    config(['g12_exam_storage.cloud_serve'=>false]);
    $this->artisan('g12-exams:audit-idrive-files',['--id'=>[$this->file->id],'--cloud-only'=>true])
        ->expectsOutputToContain('Cloud delivery is disabled')->assertFailed();
});

it('serves verified cloud masters and thumbnails with local files absent', function () {
    config(['g12_exam_storage.cloud_serve' => true]);
    Storage::disk('local')->delete([$this->path, $this->thumb]);
    $reader = app(\App\Services\G12ExamDocumentReader::class);
    expect($reader->bytes($this->file))->toBe('master')
        ->and($reader->bytes($this->file, true))->toBe('thumb');
    $response = $reader->response($this->file, false, 'certificate.webp', ['Content-Type' => 'image/webp'], 'attachment');
    expect($response->getContent())->toBe('master')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment;', 'certificate.webp');
});

it('uses local fallback for cloud corruption and refuses corrupt bytes when fallback is absent', function () {
    config(['g12_exam_storage.cloud_serve' => true]);
    Storage::disk('idrive_documents')->put('private/'.$this->path, 'broken');
    $reader = app(\App\Services\G12ExamDocumentReader::class);
    expect($reader->bytes($this->file))->toBe('master');
    Storage::disk('local')->delete($this->path);
    expect(fn () => $reader->bytes($this->file))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('keeps local behavior with cloud serving disabled and requires matching master metadata', function () {
    $reader = app(\App\Services\G12ExamDocumentReader::class);
    config(['g12_exam_storage.cloud_serve' => false]);
    Storage::disk('local')->put($this->path, 'local');
    expect($reader->bytes($this->file))->toBe('local');
    config(['g12_exam_storage.cloud_serve' => true]);
    $this->file->sha256 = hash('sha256', 'different');
    expect($reader->bytes($this->file))->toBe('local');
});
