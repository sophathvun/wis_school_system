<?php

namespace App\Console\Commands;

use App\Models\G9ExamCertificateFile;
use App\Services\G9ExamDocumentQuarantine;
use Illuminate\Console\Command;

class StageG9ExamDocument extends Command
{
    protected $signature = 'g9-exams:stage-local-document {--id= : One G9 file record ID} {--stage : Reversibly quarantine its verified master and thumbnail} {--restore= : Restore a saved recovery run UUID}';
    protected $description = 'Preview or reversibly quarantine one G9 document for cloud-only delivery testing; never deletes files';

    public function handle(G9ExamDocumentQuarantine $quarantine): int
    {
        $id = (string) $this->option('id'); $restore = (string) $this->option('restore');
        if (($restore !== '' && ($id !== '' || $this->option('stage'))) || ($restore === '' && (!ctype_digit($id) || strlen($id) > 15 || (int) $id < 1))) {
            $this->error('Use --id=FILE_ID [--stage], or --restore=RUN_UUID alone.'); return self::FAILURE;
        }
        try {
            if ($restore !== '') {
                $quarantine->restore($restore);
                $this->info('Local document copies restored. Cloud and database mappings unchanged.');
            } elseif ($this->option('stage')) {
                $run = $quarantine->stage((int) $id);
                $this->info('Verified local copies quarantined; cloud-only reader passed. No permanent deletion or disk space freed.');
                $this->line('Restore: sudo -u www-data /usr/bin/php artisan g9-exams:stage-local-document --restore='.$run);
            } else {
                $file = G9ExamCertificateFile::findOrFail((int) $id);
                $rows = $quarantine->preview($file);
                $this->table(['File ID', 'Candidate ID', 'Copy', 'Exact local path', 'Bytes'],
                    array_map(fn ($row) => [$file->id, $file->candidate_id, $row['role'], $row['path'], $row['size']], $rows));
                $this->line('Preview only. With --stage, only these copies move outside storage/app. Other modules and files are not approved for cleanup.');
            }
            return self::SUCCESS;
        } catch (\Throwable $e) {
            // Only controlled service messages are printed; provider errors are suppressed.
            if ($e instanceof \RuntimeException && $e->getFile() === (new \ReflectionClass(G9ExamDocumentQuarantine::class))->getFileName()) {
                $this->error($e->getMessage());
            } else $this->error('Operation incomplete. Retain all files and check configuration, record ID and permissions. Check recovery manifests before retrying staging.');
            return self::FAILURE;
        }
    }
}
