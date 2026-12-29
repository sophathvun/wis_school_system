<?php

use App\Models\StudentSkippingGrade;
use App\Services\{GradeSkippingApprovalImages, IdriveUploadSync};
use Illuminate\Support\Facades\{DB, Storage};

beforeEach(function () {
    Storage::fake('public'); Storage::fake('local'); Storage::fake('idrive_documents');
    config(['grade_skipping_storage.approval_cloud_serve' => true, 'filesystems.disks.idrive_documents.key' => 'key',
        'filesystems.disks.idrive_documents.secret' => 'secret']);
    (require base_path('database/migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    $this->png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j3ioAAAAASUVORK5CYII=');
    $this->path = 'grade-skipping/approvals/25/signature.png';
    $this->record = new StudentSkippingGrade(); $this->record->id = 25;
    $this->record->approval_snapshot = ['signature_path' => $this->path];
    Storage::disk('local')->put($this->path, $this->png);
    $sync = app(IdriveUploadSync::class);
    $source = ['key' => 'private/'.$this->path, 'absolute' => Storage::disk('local')->path($this->path)];
    $sync->copy($sync->scope(), $source, $sync->describe($source));
});

it('embeds verified cloud images when local approval copies are absent without altering receipts', function () {
    $before = DB::table('idrive_upload_receipts')->get()->toJson();
    Storage::disk('local')->delete($this->path);
    $reader = app(GradeSkippingApprovalImages::class);
    expect($reader->verifiedCloudBytes($this->record, 'signature_path'))->toBe($this->png)
        ->and($reader->data($this->record, 'signature_path'))->toBe('data:image/png;base64,'.base64_encode($this->png))
        ->and(DB::table('idrive_upload_receipts')->get()->toJson())->toBe($before);
});

it('falls back locally on cloud corruption and never embeds corrupt cloud bytes when local is absent', function () {
    Storage::disk('idrive_documents')->put('private/'.$this->path, 'corrupt');
    $reader = app(GradeSkippingApprovalImages::class);
    expect($reader->data($this->record, 'signature_path'))->toBe('data:image/png;base64,'.base64_encode($this->png));
    Storage::disk('local')->delete($this->path);
    expect($reader->data($this->record, 'signature_path'))->toBeNull();
});

it('limits cloud reads to the selected request approval snapshot and preserves disabled local behavior', function () {
    $reader = app(GradeSkippingApprovalImages::class);
    $this->record->id = 26;
    expect($reader->verifiedCloudBytes($this->record, 'signature_path'))->toBeNull();
    $this->record->id = 25;
    config(['grade_skipping_storage.approval_cloud_serve' => false]);
    expect($reader->verifiedCloudBytes($this->record, 'signature_path'))->toBeNull()
        ->and($reader->data($this->record, 'signature_path'))->toStartWith('data:image/png;base64,')
        ->and($reader->data($this->record, 'other'))->toBeNull();
});

it('requires a valid current receipt and safe mapped path', function () {
    DB::table('idrive_upload_receipts')->delete();
    $reader = app(GradeSkippingApprovalImages::class);
    expect($reader->verifiedCloudBytes($this->record, 'signature_path'))->toBeNull();
    $this->record->approval_snapshot = ['signature_path' => 'grade-skipping/approvals/25/../secret'];
    expect($reader->verifiedCloudBytes($this->record, 'signature_path'))->toBeNull()
        ->and($reader->data($this->record, 'signature_path'))->toBeNull();
});
