<?php

namespace App\Console\Commands;

use App\Services\StudentDocumentReferenceAudit;
use Illuminate\Console\Command;

class AuditG12DocumentReferences extends Command
{
    protected $signature = 'g12-exams:audit-document-references {--reference-table= : Resume from the printed table} {--reference-cursor=0 : Resume from the printed row cursor}';
    protected $description = 'Read-only resumable database search for G12 document folder references; never deletes files';

    public function handle(StudentDocumentReferenceAudit $audit): int
    {
        $table = $this->option('reference-table');
        $cursor = (string) $this->option('reference-cursor');
        if (!ctype_digit($cursor) || strlen($cursor) > 15 || ($table !== null && !preg_match('/^[a-zA-Z0-9_]+$/D', $table))
            || ($table === null && $cursor !== '0')) {
            $this->error('Use the printed resume table and nonnegative cursor together.'); return self::FAILURE;
        }
        $this->line('READ-ONLY folder-reference search. No file changes, database writes or record contents displayed.');
        try {
            $result = $audit->search(['g12_national_exam_documents'], fn ($message) => $this->line($message),
                startTable: $table, startCursor: (int) $cursor);
        } catch (\Throwable) {
            $this->error('Reference scan failed or incomplete. Keep all files; check schema/read permissions and resume arguments.');
            return self::FAILURE;
        }
        $rows = []; $possible = 0;
        foreach ($result['matches'] as $match) {
            $metadata = ($match['table'] === 'tb_g12_exam_file' && in_array($match['column'], ['path', 'thumbnail_path'], true))
                || ($match['table'] === 'idrive_upload_receipts' && $match['column'] === 'object_key');
            if (!$metadata) ++$possible;
            $rows[] = [$match['table'], $match['column'], $match['count'],
                $metadata ? 'expected mapping; review separately' : 'possible dependency; retain files'];
        }
        $this->table(['Table', 'Column', 'Matching rows', 'Classification'], $rows);
        $this->info('Text/JSON columns completed this segment: '.$result['columns_scanned'].'; possible dependency groups: '.$possible.'.');
        if (!$result['complete']) {
            $this->warn('Reference scan INCOMPLETE: time budget reached. Keep this output and continue from the printed cursor.');
            $this->line('Continue: sudo -u www-data /usr/bin/php artisan g12-exams:audit-document-references --reference-table='
                .$result['stopped_table'].' --reference-cursor='.$result['resume_cursor']);
        } else $this->info('Reached the end of the database folder-reference scan.');
        if ($result['resumed']) $this->line('Resumed segment only: keep all earlier segment results.');
        $this->line('LIMITED SEARCH: detects the folder name in text/JSON columns. Filename-only links, encoded/binary data, external systems, code and dynamic paths need separate review.');
        $this->line('No deletion is approved. Keep every local file and the independent backup until an exact cleanup plan is reviewed.');
        // Continuation is normal for this bounded read-only command; genuine dependencies stop automation.
        return $possible ? self::FAILURE : self::SUCCESS;
    }
}
