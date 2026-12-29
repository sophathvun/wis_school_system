<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

it('reports expected mappings separately from other module dependencies without writes', function () {
    foreach (['tb_g12_exam_file', 'idrive_upload_receipts', 'other_documents'] as $name) {
        Schema::create($name, function (Blueprint $table) {
            $table->id(); $table->text('path')->nullable(); $table->text('object_key')->nullable(); $table->text('notes')->nullable();
        });
    }
    DB::table('tb_g12_exam_file')->insert(['path' => 'g12_national_exam_documents/year/master.webp']);
    DB::table('idrive_upload_receipts')->insert(['object_key' => 'private/g12_national_exam_documents/year/master.webp']);
    DB::table('other_documents')->insert(['notes' => json_encode(['attachment' => 'g12_national_exam_documents/year/master.webp'])]);
    $before = DB::table('other_documents')->get()->toJson();
    $this->artisan('g12-exams:audit-document-references')
        ->expectsOutputToContain('possible dependency groups: 1.')
        ->expectsOutputToContain('Reached the end')->assertFailed();
    expect(DB::table('other_documents')->get()->toJson())->toBe($before);
});

it('accepts mapping-only results without approving cleanup', function () {
    Schema::create('tb_g12_exam_file', function (Blueprint $table) { $table->id(); $table->text('path'); });
    DB::table('tb_g12_exam_file')->insert(['path' => 'g12_national_exam_documents/year/master.webp']);
    $this->artisan('g12-exams:audit-document-references')
        ->expectsOutputToContain('possible dependency groups: 0.')
        ->expectsOutputToContain('No deletion is approved')->assertSuccessful();
});

it('prints continuation for bounded scans and validates resume arguments', function () {
    $audit = Mockery::mock(\App\Services\StudentDocumentReferenceAudit::class);
    $audit->shouldReceive('search')->once()->andReturn(['matches' => [], 'columns_scanned' => 2,
        'complete' => false, 'stopped_table' => 'attendance_daily_marks', 'resume_cursor' => 123, 'resumed' => false]);
    app()->instance(\App\Services\StudentDocumentReferenceAudit::class, $audit);
    $this->artisan('g12-exams:audit-document-references')
        ->expectsOutputToContain('--reference-table=attendance_daily_marks --reference-cursor=123')->assertSuccessful();
    $this->artisan('g12-exams:audit-document-references', ['--reference-table' => '../bad'])->assertFailed();
    $this->artisan('g12-exams:audit-document-references', ['--reference-cursor' => 10])->assertFailed();
});
