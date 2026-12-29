<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentMirrorQuarantine;
use Illuminate\Console\Command;

class StageStudentDocumentMirror extends Command
{
    protected $signature = 'student-documents:stage-local-mirror {--id= : One Document record ID} {--stage : Move its verified current fallback to reversible quarantine} {--restore= : Restore a saved quarantine run UUID}';
    protected $description = 'Preview or reversibly quarantine one current fallback for cloud-only view/download testing';

    public function handle(StudentDocumentMirrorQuarantine $quarantine): int
    {
        $id = $this->option('id'); $restore = $this->option('restore');
        if (($restore !== null && ($id !== null || $this->option('stage')))
            || ($restore === null && (!ctype_digit((string) $id) || (int) $id < 1))) {
            $this->error('Use --id=2 for preview, add --stage to quarantine, or use --restore=RUN separately.'); return self::FAILURE;
        }
        try {
            if ($restore !== null) {
                $quarantine->restore($restore);
                $this->info('Local fallback restored and hash verified. No cloud objects changed.');
            } else {
                $document = StudentDocument::findOrFail($id);
                $row = $quarantine->preview($document);
                $this->table(['Document ID', 'Current fallback', 'Bytes'], [[$document->id, 'private/'.$row['path'], $row['bytes']]]);
                if (!$this->option('stage')) {
                    $this->line('Preview only. With --stage, only this fallback moves outside storage/app. Legacy originals and older mirrors remain. No disk space is freed.');
                    return self::SUCCESS;
                }
                $run = $quarantine->stage((int) $id);
                $this->info('Current fallback quarantined. Test View and Download now. No files permanently deleted and no disk space freed.');
                $this->line('Restore: php artisan student-documents:stage-local-mirror --restore='.$run);
            }
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Stopped. Check cloud verification, local references/permissions, mapping and recovery manifest. No permanent deletion was requested.');
            $this->line('If staging was interrupted, keep storage/idrive-document-cleanup recovery folders for review.');
            return self::FAILURE;
        }
    }
}
