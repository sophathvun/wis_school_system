<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentLocalAudit;
use Illuminate\Console\Command;

class AuditStudentDocumentLocalCopies extends Command
{
    protected $signature = 'student-documents:audit-local-copies {--id=* : Document record IDs; maximum 20} {--references : Search database text/JSON columns in bounded batches} {--reference-table= : Resume from the printed table} {--reference-cursor=0 : Resume from the printed row cursor}';
    protected $description = 'Read-only cloud verification and local copy review; never deletes documents';

    public function handle(StudentDocumentLocalAudit $audit): int
    {
        $ids = array_values(array_unique($this->option('id')));
        $cursor = (string) $this->option('reference-cursor');
        if (!ctype_digit($cursor) || strlen($cursor) > 18 || ($this->option('reference-table') !== null && !preg_match('/^[a-zA-Z0-9_]+$/D', $this->option('reference-table')))) {
            $this->error('Invalid reference resume table/cursor.'); return self::FAILURE;
        }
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
        $failed = false; $rows = []; $bytes = 0; $candidates = [];
        foreach ($documents as $document) {
            try {
                foreach ($audit->review($document) as $row) {
                    $rows[] = [$row['id'], $row['student_id'], $row['disk'].'/'.$row['path'], $row['bytes'], $row['status'], $row['role']];
                    if ($row['status'] === 'review candidate') {
                        $bytes += $row['bytes'];
                        $candidates[] = ($row['disk'] === 'local' ? 'private' : 'public').'/'.$row['path'];
                    }
                    if (str_starts_with($row['status'], 'blocked:')) $failed = true;
                }
            } catch (\Throwable) {
                $failed = true;
                $rows[] = [$document->id, $document->student_id, '(not reviewed)', 0, 'blocked: cloud verification or metadata failed', 'retain all local copies'];
            }
        }
        $this->table(['Document ID', 'Student record ID', 'Local copy', 'Bytes', 'Status', 'Role'], $rows);
        $this->info('Selected cloud records: '.$documents->count().'; candidate bytes before deduplication: '.$bytes.'.');
        if ($this->option('references') && $candidates) {
            $this->line('Searching database filename references. This may take time; no record contents are displayed.');
            try {
                $references = app(\App\Services\StudentDocumentReferenceAudit::class)->search($candidates, fn ($message) => $this->line($message),
                    startTable: $this->option('reference-table'), startCursor: (int) $cursor);
                $this->table(['Candidate path', 'Table', 'Column', 'Matches', 'Classification'], array_map(fn ($match) => array_values($match), $references['matches']));
                $this->info('Text/JSON columns scanned: '.$references['columns_scanned'].'.');
                if (!$references['complete']) {
                    $failed = true;
                    $this->error('Reference scan INCOMPLETE: time budget reached near '.$references['stopped_table'].'. Retain every candidate.');
                    $selected = implode('', array_map(fn ($id) => ' --id='.$id, $ids));
                    $this->line('Continue: sudo -u www-data /usr/bin/php artisan student-documents:audit-local-copies --references'.$selected
                        .' --reference-table='.$references['stopped_table'].' --reference-cursor='.$references['resume_cursor']);
                }
                if ($references['resumed']) $this->line('Resumed segment only. Keep all earlier segment results; this does not certify a complete database audit.');
                foreach ($references['matches'] as $match) {
                    if ($match['kind'] === 'possible reference; retain file') $failed = true;
                }
                $this->line('No matches does not prove a file unused: hardcoded links, external systems, binary/encoded data and dynamic paths need separate review.');
            } catch (\Throwable) {
                $failed = true;
                $this->error('Database reference scan incomplete. Retain candidates and check schema/read permissions.');
            }
        }
        $this->line('Candidates are not approved for deletion. Check other modules, rollback needs and an independent restore backup first. Local copies provide cloud-outage fallback.');
        $this->line('This command has no delete option. Active legacy/local documents and untracked files are not cleanup candidates.');
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
