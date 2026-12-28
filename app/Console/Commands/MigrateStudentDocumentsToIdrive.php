<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentMigration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class MigrateStudentDocumentsToIdrive extends Command
{
    protected $signature = 'student-documents:migrate-idrive {--id=* : Document IDs; at most 10} {--copy : Verify copies and switch selected records to IDrive}';
    protected $description = 'Preview or migrate selected legacy documents to IDrive while retaining original public files';

    public function handle(StudentDocumentMigration $migration): int
    {
        $ids = array_values(array_unique($this->option('id')));
        if (count($ids) > 10 || array_filter($ids, fn ($id) => !ctype_digit((string) $id) || (int) $id < 1)
            || ($this->option('copy') && !$ids)) {
            $this->error('Provide 1 to 10 explicit --id values for copying. Without IDs, preview lists the first 10 legacy documents.');
            return self::FAILURE;
        }
        $query = StudentDocument::query()->orderBy('id');
        if ($ids) $query->whereIn('id', $ids);
        else $query->where(fn ($q) => $q->whereNull('storage_disk')->orWhere('storage_disk', 'public'))->whereNotNull('file_path')->limit(10);
        $documents = $query->get();
        if ($ids && $documents->count() !== count($ids)) {
            $this->error('One or more selected records are missing or deleted. No copies made.');
            return self::FAILURE;
        }
        $reviews = [];
        try {
            // Preflight the entire batch before the first remote write.
            foreach ($documents as $document) $reviews[$document->id] = $migration->review($document);
        } catch (\Throwable) {
            $this->error('Cannot review document #'.$document->id.'. Check its source file, type, size and permissions. No copies made.');
            return self::FAILURE;
        }
        $this->table(['Document ID', 'Status', 'Source path', 'Bytes'], array_map(fn ($row) => [
            $row['id'], $row['status'], $row['path'] ?? '-', $row['bytes'] ?? '-',
        ], array_values($reviews)));
        if (!$this->option('copy')) {
            $this->info('Preview only; no cloud requests or database changes. Repeat selected --id values with --copy.');
            return self::SUCCESS;
        }
        foreach ($documents as $document) {
            try {
                $migration->migrate($document, $reviews[$document->id]);
                $this->info('Document #'.$document->id.': '.$reviews[$document->id]['status'].' -> verified or already cloud.');
            } catch (\Throwable $exception) {
                Log::warning('Student document migration stopped.', ['document_id' => $document->id, 'exception_type' => get_class($exception)]);
                $this->error('Migration stopped at document #'.$document->id.'. Originals are retained. Earlier verified records may already be migrated; rerunning selected IDs skips those.');
                return self::FAILURE;
            }
        }
        $this->info('Selected records now use IDrive. Original public files remain. Run local backup again and check View/Download.');
        return self::SUCCESS;
    }
}
