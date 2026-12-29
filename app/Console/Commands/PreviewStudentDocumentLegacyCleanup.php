<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentLocalAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PreviewStudentDocumentLegacyCleanup extends Command
{
    protected $signature = 'student-documents:preview-legacy-cleanup {--id=* : Explicit Document IDs; maximum 20}';
    protected $description = 'Prepare an exact read-only list of obsolete document originals/older mirrors after cloud-only testing';

    public function handle(StudentDocumentLocalAudit $audit): int
    {
        $ids = array_values(array_unique($this->option('id')));
        if (!$ids || count($ids) > 20 || array_filter($ids, fn ($id) => !ctype_digit((string) $id) || (int) $id < 1)) {
            $this->error('Select 1 to 20 explicit Document --id values.'); return self::FAILURE;
        }
        $documents = StudentDocument::whereIn('id', $ids)->orderBy('id')->get();
        if ($documents->count() !== count($ids)) {
            $this->error('Some documents are unavailable. No files changed.'); return self::FAILURE;
        }
        $plan = []; $records = [];
        try {
            foreach ($documents as $document) {
                $rows = $audit->review($document);
                // This step only covers legacy originals and OLD mirrors, after
                // the active fallback was removed from service for delivery testing.
                foreach ($rows as $row) {
                    if ($row['path'] === $document->local_mirror_path && $row['disk'] === 'local') {
                        if ($row['status'] !== 'already absent') throw new \RuntimeException('Active fallback still present or blocked.');
                        continue;
                    }
                    if (str_starts_with($row['status'], 'blocked:')) throw new \RuntimeException('Blocked local copy.');
                    if ($row['status'] !== 'review candidate') continue;
                    $key = ($row['disk'] === 'local' ? 'private' : 'public').'/'.$row['path'];
                    if (isset($plan[$key])) throw new \RuntimeException('Shared candidate path.');
                    $plan[$key] = ['document_id' => (int) $document->id, 'student_record_id' => (int) $document->student_id,
                        'path' => $key, 'bytes' => $row['bytes'], 'sha256' => $document->file_sha256];
                }
                $records[] = ['id' => (int) $document->id, 'cloud_path' => $document->file_path,
                    'mirror_path' => $document->local_mirror_path, 'legacy_public_path' => $document->legacy_public_path,
                    'history' => $document->previous_storage_locations, 'sha256' => $document->file_sha256, 'size' => (int) $document->file_size];
            }
        } catch (\Throwable) {
            $this->error('Preview blocked. Check fresh cloud verification, local hashes/references and active fallback quarantine. No files changed.');
            return self::FAILURE;
        }
        ksort($plan);
        $token = hash('sha256', json_encode(['version' => 1, 'database' => DB::connection()->getDatabaseName(),
            'url' => config('app.url'), 'bucket' => config('filesystems.disks.idrive_documents.bucket'),
            'endpoint' => config('filesystems.disks.idrive_documents.endpoint'),
            'public_root' => Storage::disk('public')->path(''), 'private_root' => Storage::disk('local')->path(''),
            'records' => $records, 'files' => $plan], JSON_THROW_ON_ERROR));
        $this->table(['Document ID', 'Student record ID', 'Exact local path', 'Bytes', 'SHA-256'], array_map(fn ($row) => array_values($row), array_values($plan)));
        $this->info('Cleanup preview: '.count($plan).' files; '.array_sum(array_column($plan, 'bytes')).' bytes.');
        $this->line('Review code: '.$token);
        $this->line('READ-ONLY: no files moved/deleted, no database changes. This code is a plan fingerprint, not an executable deletion token.');
        $this->line('Keep the independent Before_IDrive_Cleanup backup and all storage/idrive-document-cleanup quarantine copies.');
        $this->line('Review prior database-reference scan segments and cloud-only View/Download results before any permanent cleanup.');
        return self::SUCCESS;
    }
}
