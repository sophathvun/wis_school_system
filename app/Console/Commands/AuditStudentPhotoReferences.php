<?php

namespace App\Console\Commands;

use App\Services\StudentDocumentReferenceAudit;
use App\Models\Student;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Schema};

class AuditStudentPhotoReferences extends Command
{
    protected $signature = 'student-photos:audit-references {--reference-table= : Resume from the table printed by an incomplete segment} {--reference-cursor=0 : Resume row cursor printed with that table} {--summary : Reconcile exact current WIS/GEP folder prefixes without scanning history tables}';
    protected $description = 'Read-only bounded database search for student_photos folder references; retain all photos';

    public function handle(StudentDocumentReferenceAudit $audit): int
    {
        if ($this->option('summary')) {
            if ($this->option('reference-table') !== null || $this->option('reference-cursor') !== '0') {
                $this->error('Use --summary without resume options.'); return self::FAILURE;
            }
            return $this->summary();
        }
        $table = $this->option('reference-table'); $cursor = (string) $this->option('reference-cursor');
        if (!ctype_digit($cursor) || strlen($cursor) > 15 || ($table !== null && !preg_match('/^[a-zA-Z0-9_]+$/D', $table))
            || ($table === null && $cursor !== '0')) {
            $this->error('Use the printed resume table and nonnegative cursor together.'); return self::FAILURE;
        }
        $this->line('READ-ONLY student_photos reference search. No cloud requests, file changes, database writes or record contents displayed.');
        try {
            $result = $audit->search(['student_photos'], fn ($message) => $this->line($message), startTable: $table, startCursor: (int) $cursor);
        } catch (\Throwable) {
            $this->error('Reference scan incomplete. Check schema/read access and resume arguments. Keep every local photo.'); return self::FAILURE;
        }
        $rows = []; $dependencies = 0;
        foreach ($result['matches'] as $match) {
            $metadata = ($match['table'] === 'tb_student' && $match['column'] === 'photo_path')
                || ($match['table'] === 'student_photo_cloud_copies' && in_array($match['column'], ['source_path', 'object_key', 'previous_object_keys'], true))
                || ($match['table'] === 'idrive_upload_receipts' && $match['column'] === 'object_key');
            if (!$metadata) ++$dependencies;
            $rows[] = [$match['table'], $match['column'], $match['count'], $metadata ? 'current photo/cloud metadata; not a deletion approval' : 'possible dependency; review its reader and retain photos'];
        }
        $this->table(['Table', 'Column', 'Matching rows in this segment', 'Review'], $rows);
        $this->info('Text/JSON columns completed this segment: '.$result['columns_scanned'].'; possible dependency groups: '.$dependencies.'.');
        if (!$result['complete']) {
            $this->warn('Reference scan INCOMPLETE: time budget reached. Keep this output and continue:');
            $this->line('sudo -u www-data /usr/bin/php artisan student-photos:audit-references --reference-table='.$result['stopped_table'].' --reference-cursor='.$result['resume_cursor']);
        } else $this->info('Reached the end of the database student_photos reference scan.');
        if ($result['resumed']) $this->line('Resumed segment only: keep all earlier results; matching-row counts are not cumulative.');
        $this->line('Limited folder-name search: filename-only references, other folders, binary/encoded data, external consumers and dynamic code need separate review.');
        $this->line('No deletion approved. Keep current photos and every file outside current WIS photo paths, including historical and shared photos.');
        return self::SUCCESS;
    }

    private function summary(): int
    {
        $this->line('READ-ONLY exact-prefix reconciliation. No cloud/file reads, changes or personal record contents displayed.');
        try {
            $modelCount = Student::whereNotNull('photo_path')->where('photo_path', '!=', '')->count();
            $rows = [['WIS model records with a photo path', $modelCount]];
            foreach (['tb_student' => 'WIS', 'tb_gep_student' => 'GEP'] as $table => $label) {
                if (!Schema::hasTable($table)) { $rows[] = [$label.' table', 'not present']; continue; }
                $count = 0; $wis = 0; $gep = 0; $other = 0; $contains = 0; $distinct = [];
                foreach (DB::table($table)->select(['id', 'photo_path'])->whereNotNull('photo_path')->where('photo_path', '!=', '')->orderBy('id')->lazyById(500, 'id') as $record) {
                    ++$count; $path = (string) $record->photo_path; $distinct[$path] = true;
                    if (stripos($path, 'student_photos') !== false) ++$contains;
                    if (str_starts_with($path, 'student_photos/') || str_starts_with($path, 'students/')) ++$wis;
                    elseif (str_starts_with($path, 'gep_student_photos/')) ++$gep;
                    else ++$other;
                }
                $rows[] = [$label.' raw records with a photo path', $count];
                $rows[] = [$label.' distinct photo paths', count($distinct)];
                $rows[] = [$label.' exact student_photos/ or students/ paths', $wis];
                $rows[] = [$label.' exact gep_student_photos/ paths', $gep];
                $rows[] = [$label.' other path formats', $other];
                $rows[] = [$label.' broad substring matches (includes GEP folder)', $contains];
            }
            $this->table(['Measure', 'Count'], $rows);
            $this->line('Exact-prefix counts identify current folder assignments only. History, filename-only references and physical/cloud bytes still require review. No deletion approved.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Reconciliation incomplete. Check database schema/read access. No changes made.');
            return self::FAILURE;
        }
    }
}
