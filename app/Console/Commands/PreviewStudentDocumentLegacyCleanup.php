<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentLocalAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class PreviewStudentDocumentLegacyCleanup extends Command
{
    protected $signature = 'student-documents:preview-legacy-cleanup {--id=* : Explicit Document IDs; maximum 20} {--delete : Permanently remove only the reviewed legacy originals and older mirrors} {--confirm= : Exact review code from the current preview} {--backup-confirmed : Confirm independent restore backup and prior cloud-only/reference tests}';
    protected $description = 'Preview legacy local copies; optional explicitly confirmed cleanup retains cloud objects and quarantine';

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
                $records[] = $this->identity($document);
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
        if ($this->option('delete')) {
            if (!$this->option('backup-confirmed') || !is_string($this->option('confirm')) || !hash_equals($token, $this->option('confirm'))) {
                $this->error('Deletion refused: exact review code and --backup-confirmed are required. No files changed.');
                return self::FAILURE;
            }
            if (!$plan) { $this->info('No legacy files remain in this selection.'); return self::SUCCESS; }
            return $this->removeReviewed($audit, $plan, $records, $token);
        }
        $this->line('READ-ONLY preview: no files moved/deleted, no database changes. Save this review code for a separately confirmed cleanup.');
        $this->line('Keep the independent Before_IDrive_Cleanup backup and all storage/idrive-document-cleanup quarantine copies.');
        $this->line('Review prior database-reference scan segments and cloud-only View/Download results before any permanent cleanup.');
        return self::SUCCESS;
    }

    private function identity(StudentDocument $document): array
    {
        return ['id' => (int) $document->id, 'cloud_path' => $document->file_path,
            'mirror_path' => $document->local_mirror_path, 'legacy_public_path' => $document->legacy_public_path,
            'history' => $document->previous_storage_locations, 'sha256' => $document->file_sha256, 'size' => (int) $document->file_size];
    }

    private function resolve(array $entry): string
    {
        [$prefix, $relative] = explode('/', $entry['path'], 2);
        $disk = $prefix === 'public' ? 'public' : ($prefix === 'private' ? 'local' : throw new \RuntimeException('Invalid disk.'));
        $root = realpath(Storage::disk($disk)->path(''));
        if (!$root) throw new \RuntimeException('Missing root.');
        $absolute = str_replace('\\', '/', $root);
        foreach (explode('/', $relative) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || str_contains($part, '\\')) throw new \RuntimeException('Unsafe component.');
            $absolute .= '/'.$part;
            if (is_link($absolute)) throw new \RuntimeException('Linked path.');
            $real = realpath($absolute);
            $real = $real === false ? '' : str_replace('\\', '/', $real);
            if (DIRECTORY_SEPARATOR === '\\' ? strcasecmp($real, $absolute) !== 0 : $real !== $absolute) throw new \RuntimeException('Redirected/missing path.');
        }
        if (!is_file($absolute) || filesize($absolute) !== $entry['bytes'] || hash_file('sha256', $absolute) !== $entry['sha256']) throw new \RuntimeException('File changed.');
        return $absolute;
    }

    private function removeReviewed(StudentDocumentLocalAudit $audit, array $plan, array $records, string $token): int
    {
        $journal = null; $deleted = [];
        try {
            DB::transaction(function () use ($audit, $plan, $records, $token, &$journal, &$deleted) {
                // Lock/recheck every selected document and all cloud sources before
                // the first unlink. There is no mapping or cloud deletion operation.
                $freshPlan = [];
                foreach ($records as $expected) {
                    $document = StudentDocument::whereKey($expected['id'])->lockForUpdate()->firstOrFail();
                    if ($this->identity($document) !== $expected) throw new \RuntimeException('Document changed.');
                    foreach ($audit->review($document) as $row) {
                        if ($row['disk'] === 'local' && $row['path'] === $document->local_mirror_path) {
                            if ($row['status'] !== 'already absent') throw new \RuntimeException('Current fallback changed.');
                            continue;
                        }
                        if (str_starts_with($row['status'], 'blocked:')) throw new \RuntimeException('Blocked copy.');
                        if ($row['status'] === 'review candidate') {
                            $key = ($row['disk'] === 'local' ? 'private' : 'public').'/'.$row['path'];
                            $freshPlan[$key] = ['document_id' => (int) $document->id, 'student_record_id' => (int) $document->student_id,
                                'path' => $key, 'bytes' => $row['bytes'], 'sha256' => $document->file_sha256];
                        }
                    }
                }
                ksort($freshPlan);
                if ($freshPlan !== $plan) throw new \RuntimeException('Cleanup selection changed.');
                foreach ($plan as $entry) $this->resolve($entry);
                $directory = storage_path('idrive-document-cleanup/legacy-deletions');
                File::ensureDirectoryExists($directory, 0700);
                $journal = $directory.'/'.Str::uuid().'.json';
                $state = ['review_code' => $token, 'files' => $plan, 'deleted' => [], 'created_at' => now()->toIso8601String()];
                $this->saveJournal($journal, $state);
                foreach ($plan as $key => $entry) {
                    $absolute = $this->resolve($entry);
                    if (!unlink($absolute)) throw new \RuntimeException('Cannot remove local copy.');
                    $deleted[] = $key;
                    $state['deleted'] = $deleted;
                    $this->saveJournal($journal, $state);
                }
            });
            $this->info('Removed '.count($deleted).' reviewed legacy local files; '.array_sum(array_column($plan, 'bytes')).' bytes.');
            $this->line('Cloud objects, database mappings, independent backup and quarantine recovery copies retained.');
            $this->line('Cleanup journal: '.$journal);
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Cleanup stopped. Removed so far: '.count($deleted).'. Earlier unlinks cannot be rolled back automatically. Keep recovery backups.');
            if ($journal) $this->line('Review cleanup journal: '.$journal);
            return self::FAILURE;
        }
    }

    private function saveJournal(string $path, array $state): void
    {
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        File::replace($path, $json, 0600);
        if (File::get($path) !== $json) throw new \RuntimeException('Cleanup journal could not be verified.');
    }
}
