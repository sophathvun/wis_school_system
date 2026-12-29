<?php

use App\Services\IdriveUploadSync;
use Illuminate\Support\Facades\{DB, Storage};

beforeEach(function () {
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_documents');
    config(['filesystems.disks.idrive_documents.key' => 'key', 'filesystems.disks.idrive_documents.secret' => 'secret']);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    Storage::disk('local')->put('grade-skipping/attachments/2026/request/document.pdf', 'document');
    Storage::disk('local')->put('grade-skipping/archives/archive/part-1.zip', 'archive');
    Storage::disk('local')->put('other/module.txt', 'other');
    $sync = app(IdriveUploadSync::class);
    foreach ($sync->files() as $source) $sync->copy($sync->scope(), $source, $sync->describe($source));
});

it('inventories subfolders and freshly verifies all grade-skipping files without changes', function () {
    $before = DB::table('idrive_upload_receipts')->get()->toJson();
    $this->artisan('grade-skipping:audit-idrive-files', ['--all' => true])
        ->expectsTable(['Grade-skipping subfolder', 'Local files', 'Local MiB'], [['attachments', 1, '0.00'], ['archives', 1, '0.00']])
        ->expectsOutputToContain('Files checked: 2; failures: 0.')->assertSuccessful();
    expect(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before)
        ->and(Storage::disk('local')->get('grade-skipping/attachments/2026/request/document.pdf'))->toBe('document');
});

it('distinguishes sampled verification from full inventory', function () {
    $this->artisan('grade-skipping:audit-idrive-files', ['--limit' => 1])
        ->expectsOutputToContain('Retained local files: 2;')
        ->expectsOutputToContain('Files checked: 1; failures: 0.')
        ->expectsOutputToContain('Coverage: sample only')->assertSuccessful();
});

it('detects corrupt same-sized cloud bytes and missing receipts while retaining originals', function () {
    Storage::disk('idrive_documents')->put('private/grade-skipping/archives/archive/part-1.zip', 'changed');
    DB::table('idrive_upload_receipts')->where('object_key', 'private/grade-skipping/attachments/2026/request/document.pdf')->delete();
    $this->artisan('grade-skipping:audit-idrive-files', ['--all' => true])
        ->expectsOutputToContain('Files checked: 2; failures: 2.')->assertFailed();
    Storage::disk('local')->assertExists(['grade-skipping/archives/archive/part-1.zip', 'grade-skipping/attachments/2026/request/document.pdf']);
    $this->artisan('grade-skipping:audit-idrive-files', ['--limit' => 101])->assertFailed();
});
