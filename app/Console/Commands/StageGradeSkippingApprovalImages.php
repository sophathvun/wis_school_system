<?php

namespace App\Console\Commands;

use App\Models\StudentSkippingGrade;
use App\Services\GradeSkippingApprovalQuarantine;
use Illuminate\Console\Command;

class StageGradeSkippingApprovalImages extends Command
{
    protected $signature = 'grade-skipping:stage-approval-images {--id= : One grade-skipping request ID} {--stage : Reversibly quarantine only its verified signature and stamp} {--restore= : Restore a saved recovery run UUID}';
    protected $description = 'Preview or reversibly quarantine one approval image pair for IDrive-only print/share testing';

    public function handle(GradeSkippingApprovalQuarantine $quarantine): int
    {
        $id = (string) $this->option('id'); $restore = (string) $this->option('restore');
        if (($restore !== '' && ($id !== '' || $this->option('stage'))) || ($restore === '' && (!ctype_digit($id) || strlen($id) > 15 || (int) $id < 1))) {
            $this->error('Use --id=REQUEST_ID [--stage], or --restore=RUN_UUID alone.'); return self::FAILURE;
        }
        try {
            if ($restore !== '') {
                $quarantine->restore($restore);
                $this->info('Local approval signature and stamp restored. Cloud and database mappings unchanged.');
            } elseif ($this->option('stage')) {
                $run = $quarantine->stage((int) $id);
                $this->info('Verified approval images quarantined. Test print/share with a fresh reload. No permanent deletion or disk space freed.');
                $this->line('Restore: sudo -u www-data /usr/bin/php artisan grade-skipping:stage-approval-images --restore='.$run);
            } else {
                $record = StudentSkippingGrade::findOrFail((int) $id);
                $rows = $quarantine->preview($record);
                $this->line('Request: '.$record->id.'; reference: '.$record->reference_number.'; school student ID: '.($record->student_snapshot['student_id'] ?? '(not saved in snapshot)').'.');
                $this->table(['Copy', 'Exact local path', 'Bytes'], array_map(fn ($row) => [$row['field'], $row['path'], $row['size']], $rows));
                $this->line('Preview only. No files moved. Settings, signer working copies, attachments and other requests remain unchanged.');
            }
            return self::SUCCESS;
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getFile() === (new \ReflectionClass(GradeSkippingApprovalQuarantine::class))->getFileName()) $this->error($e->getMessage());
            else $this->error('Operation incomplete. Retain files; check request ID, configuration and permissions. Inspect recovery manifests before retrying staging.');
            return self::FAILURE;
        }
    }
}
