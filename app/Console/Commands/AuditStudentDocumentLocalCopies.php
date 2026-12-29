<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentLocalAudit;
use Illuminate\Console\Command;

class AuditStudentDocumentLocalCopies extends Command
{
    protected $signature = 'student-documents:audit-local-copies {--id=* : Document record IDs; maximum 20}';
    protected $description = 'Read-only cloud verification and local copy review; never deletes documents';

    public function handle(StudentDocumentLocalAudit $audit): int
    {
        $ids = array_values(array_unique($this->option('id')));
        if (count($ids) > 20 || array_filter($ids, fn ($id) => !ctype_digit((string) $id) || (int) $id < 1)) {
            $this->error('Use up to 20 positive Document --id values.'); return self::FAILURE;
        }
        $query = StudentDocument::where('storage_disk', 'idrive_documents')->orderBy('id');
        if ($ids) $query->whereIn('id', $ids); else $query->limit(20);
        $documents = $query->get();
        if ($ids && count($ids) !== $documents->count()) {
            $this->error('Some selected IDs are not active cloud documents. No changes made.'); return self::FAILURE;
        }
        $this->line('Read-only audit: reading cloud and local bytes. No deletions or database changes.');
        $failed = false; $rows = []; $bytes = 0;
        foreach ($documents as $document) {
            try {
                foreach ($audit->review($document) as $row) {
                    $rows[] = [$row['id'], $row['student_id'], $row['disk'].'/'.$row['path'], $row['bytes'], $row['status'], $row['role']];
                    if ($row['status'] === 'review candidate') $bytes += $row['bytes'];
                    if (str_starts_with($row['status'], 'blocked:')) $failed = true;
                }
            } catch (\Throwable) {
                $failed = true;
                $rows[] = [$document->id, $document->student_id, '(not reviewed)', 0, 'blocked: cloud verification or metadata failed', 'retain all local copies'];
            }
        }
        $this->table(['Document ID', 'Student record ID', 'Local copy', 'Bytes', 'Status', 'Role'], $rows);
        $this->info('Selected cloud records: '.$documents->count().'; candidate bytes before deduplication: '.$bytes.'.');
        $this->line('Candidates are not approved for deletion. Check other modules, rollback needs and an independent restore backup first. Local copies provide cloud-outage fallback.');
        $this->line('This command has no delete option. Active legacy/local documents and untracked files are not cleanup candidates.');
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
