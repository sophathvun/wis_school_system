<?php

namespace App\Console\Commands;

use App\Models\G9ExamCertificateFile;
use App\Services\G9DocumentCleanupReview;
use Illuminate\Console\Command;

class PreviewG9DocumentCleanup extends Command
{
    protected $signature = 'g9-exams:preview-local-cleanup {--id=* : Required file record IDs, maximum 10}';
    protected $description = 'Read-only G9 pilot review: fresh cloud bytes, local hashes and known shared references';

    public function handle(G9DocumentCleanupReview $review): int
    {
        $ids = $this->option('id');
        if (!$ids || count($ids) > 10 || collect($ids)->contains(fn ($id) => !ctype_digit((string) $id) || strlen((string) $id) > 15 || (int) $id < 1)) {
            $this->error('Specify 1..10 valid --id values.'); return self::FAILURE;
        }
        $this->line('READ-ONLY pilot preview. No moves, deletions, uploads or database changes.');
        try {
            $files = G9ExamCertificateFile::whereIn('id', $ids)->orderBy('id')->get();
            if ($files->count() !== count(array_unique($ids))) throw new \RuntimeException('Requested records not found.');
            $rows = []; $bytes = 0;
            foreach ($files as $file) {
                foreach ($review->preview($file) as $row) {
                    $rows[] = [$file->id, $row['role'], $row['path'], $row['size'], $row['sha256']];
                    $bytes += $row['size'];
                }
            }
            $this->table(['File ID', 'Copy', 'Local path', 'Bytes', 'SHA-256'], $rows);
            $this->info('Pilot review passed: '.$files->count().' records; '.count($rows).' copies; '.$bytes.' bytes ('.number_format($bytes / 1048576, 2).' MiB).');
            $this->line('Next: a reversible quarantine and restore test with independent recovery bytes. This preview does not authorize deletion.');
            $this->line('Keep all local files. New uploads and filename-maintenance tools still require local storage. Known G9 document/portrait references were checked; external consumers are not certified.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Review incomplete: '.($e instanceof \RuntimeException ? $e->getMessage() : 'Check database, storage access and deployment.'));
            $this->line('Keep all local files.'); return self::FAILURE;
        }
    }
}
