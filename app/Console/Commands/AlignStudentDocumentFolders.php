<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentFolderAlignment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AlignStudentDocumentFolders extends Command
{
    protected $signature = 'student-documents:align-folders {--id=* : Selected document IDs; maximum 10} {--copy : Verify matching copies and switch selected mappings}';
    protected $description = 'Preview or align cloud document paths with public server folders while retaining previous copies';

    public function handle(StudentDocumentFolderAlignment $alignment): int
    {
        $ids = array_values(array_unique($this->option('id')));
        if (count($ids) > 10 || array_filter($ids, fn ($id) => !ctype_digit((string) $id) || (int) $id < 1) || ($this->option('copy') && !$ids)) {
            $this->error('Copy requires 1 to 10 explicit --id values. Run without --copy to preview first.');
            return self::FAILURE;
        }
        $query = StudentDocument::where('storage_disk', 'idrive_documents')->orderBy('id');
        if ($ids) $query->whereIn('id', $ids);
        else $query->where('file_path', 'not like', 'public/%')->limit(10);
        $documents = $query->get();
        if ($ids && count($ids) !== $documents->count()) {
            $this->error('Some selected documents are missing, deleted or not on IDrive. No copies made.');
            return self::FAILURE;
        }
        $reviews = [];
        try {
            foreach ($documents as $document) $reviews[$document->id] = $alignment->review($document);
            $targets = array_column($reviews, 'to');
            if (count($targets) !== count(array_unique($targets))) throw new \RuntimeException('Conflicting batch destinations.');
        } catch (\Throwable) {
            $this->error('Review failed. Check selected document paths, verification metadata and conflicting destinations. No copies made.');
            return self::FAILURE;
        }
        $this->table(['ID', 'Current IDrive path', 'Matching folder path', 'Bytes', 'Status'], array_map(fn ($row) => [
            $row['id'], $row['from'], $row['to'], $row['size'], $row['status'],
        ], array_values($reviews)));
        if (!$this->option('copy')) {
            $this->info('Preview only. No cloud requests or database updates. Select --id values and add --copy.');
            return self::SUCCESS;
        }
        foreach ($documents as $document) {
            try {
                $alignment->align($document, $reviews[$document->id]);
                $this->info('Document #'.$document->id.': verified alignment complete.');
            } catch (\Throwable $exception) {
                Log::warning('Student document folder alignment stopped.', ['document_id' => $document->id, 'exception_type' => get_class($exception)]);
                $this->error('Stopped at document #'.$document->id.'. Check connectivity, copy hashes, destination conflicts and database migration. Existing copies are retained. Earlier documents may have completed; rerun selected IDs.');
                return self::FAILURE;
            }
        }
        $this->info('Selected mappings use matching public/ folders. Old cloud keys and server copies remain. Test View/Download, then run local backup.');
        return self::SUCCESS;
    }
}
