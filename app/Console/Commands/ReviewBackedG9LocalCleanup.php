<?php

namespace App\Console\Commands;

use App\Services\G9BackedCleanupPlan;
use Illuminate\Console\Command;

class ReviewBackedG9LocalCleanup extends Command
{
    protected $signature = 'g9-exams:review-backed-local-cleanup {--backup= : ZIP basename in storage/g9-document-backups} {--backup-sha256= : SHA-256 verified on the independent downloaded copy} {--after-id=0 : Lower ID cursor, excluded} {--through-id= : Upper document ID, included} {--limit=25 : Maximum records in this review, 1..100} {--all : Review every remaining record in the bounded range, maximum 2000}';
    protected $description = 'Read-only bounded G9 cleanup plan tied to independently verified recovery bytes';

    public function handle(G9BackedCleanupPlan $review): int
    {
        $after = (string) $this->option('after-id'); $upper = (string) $this->option('through-id'); $limit = (string) $this->option('limit');
        if (!ctype_digit($after) || strlen($after) > 15 || !ctype_digit($upper) || strlen($upper) > 15 || (int) $upper <= (int) $after
            || !ctype_digit($limit) || strlen($limit) > 3 || (int) $limit < 1 || (int) $limit > 100) {
            $this->error('Use valid --after-id/--through-id bounds and --limit=1..100.'); return self::FAILURE;
        }
        $this->line('READ-ONLY backed cleanup preview. No deletions, moves, uploads, journals or database changes.');
        try {
            $progress = fn ($message) => $this->line($message);
            $plan = $this->option('all')
                ? $review->fullPlan((string) $this->option('backup'), strtolower((string) $this->option('backup-sha256')), (int) $after, (int) $upper, $progress)
                : $review->plan((string) $this->option('backup'), strtolower((string) $this->option('backup-sha256')), (int) $after, (int) $upper, (int) $limit, $progress);
            $rows = [];
            foreach ($plan['entries'] as $entry) foreach ($entry['files'] as $row) {
                $rows[] = [$entry['mapping']['id'], $row['role'], $row['path'], $row['size'], $row['sha256']];
            }
            $this->table(['File ID', 'Copy', 'Exact local path', 'Bytes', 'SHA-256'], $rows);
            $this->info('Backed cleanup preview: '.$plan['record_count'].' records; '.$plan['file_count'].' local files; '.$plan['bytes'].' bytes ('.number_format($plan['bytes'] / 1048576, 2).' MiB).');
            $this->line('Selected IDs: after '.$plan['after_id'].' through '.$plan['last_id'].'; bounded upper ID '.$plan['through_id'].'.');
            $this->line('Review fingerprint: '.$plan['fingerprint']);
            if ($this->option('all')) $this->info('Complete remaining-range review passed. This fingerprint covers every selected record through the bounded upper ID.');
            $this->line('No files deleted. Keep originals and both backup copies. This review covers only the printed paths; new uploads and external consumers require separate review.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getFile() === (new \ReflectionClass(G9BackedCleanupPlan::class))->getFileName()) $this->error($e->getMessage());
            else $this->error('Review incomplete. Check local copies, shared references, IDrive access and backup deployment.');
            $this->line('No files deleted. Keep all local copies.');
            return self::FAILURE;
        }
    }
}
