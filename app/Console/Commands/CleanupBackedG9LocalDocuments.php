<?php

namespace App\Console\Commands;

use App\Services\G9BackedLocalCleanup;
use Illuminate\Console\Command;

class CleanupBackedG9LocalDocuments extends Command
{
    protected $signature = 'g9-exams:cleanup-backed-local-documents {--backup= : Exact reviewed backup ZIP basename} {--backup-sha256= : Independently verified ZIP checksum} {--after-id=0 : Reviewed lower ID cursor} {--through-id= : Reviewed upper bound} {--limit=25 : Exact reviewed record limit, or automatic batch size, 1..100} {--delete : Permanently remove the exact freshly reverified local copies} {--confirm= : Exact review fingerprint} {--expect-files= : Exact reviewed file count} {--expect-bytes= : Exact reviewed byte count} {--backup-confirmed : Confirm independent backup, recovery test and reference review} {--restore= : Restore missing copies from a cleanup journal UUID; no --delete} {--remaining : Execute the complete --all review in paced small batches} {--pause=5 : Seconds between automatic batches, 0..30}';
    protected $description = 'Remove one explicitly reviewed G9 local batch after fresh local/cloud/backup checks; retain IDrive and backups';

    public function handle(G9BackedLocalCleanup $cleanup): int
    {
        if ($this->option('restore') !== null) {
            if ($this->option('delete') || $this->option('backup') !== null || $this->option('backup-sha256') !== null
                || $this->option('confirm') !== null || $this->option('expect-files') !== null || $this->option('expect-bytes') !== null
                || $this->option('backup-confirmed') || $this->option('through-id') !== null || $this->option('after-id') !== '0' || $this->option('limit') !== '25'
                || $this->option('remaining') || $this->option('pause') !== '5') {
                $this->error('Use --restore=JOURNAL_UUID alone.'); return self::FAILURE;
            }
            try {
                $count = $cleanup->restore((string) $this->option('restore'));
                $this->info('Restored '.$count.' missing local copies from the verified backup. Existing matching copies, database and cloud objects unchanged.');
                return self::SUCCESS;
            } catch (\Throwable) {
                $this->error('Recovery incomplete. Nothing overwritten; some missing copies may have been restored. Inspect journal, backup and destinations before retrying.');
                return self::FAILURE;
            }
        }
        if (!$this->option('delete')) {
            $this->line('Nothing changed. Use g9-exams:review-backed-local-cleanup for a read-only preview. Deletion requires explicit --delete and exact review confirmation.');
            return self::SUCCESS;
        }
        $pause = (string) $this->option('pause');
        if (!ctype_digit($pause) || strlen($pause) > 2 || (int) $pause > 30) {
            $this->error('Use --pause=0..30.'); return self::FAILURE;
        }
        foreach (['after-id', 'through-id', 'limit', 'expect-files', 'expect-bytes'] as $option) {
            $value = (string) $this->option($option);
            if (!ctype_digit($value) || strlen($value) > 15 || ($option !== 'after-id' && (int) $value < 1)) {
                $this->error('Deletion requires valid bounds and exact positive file/byte totals.'); return self::FAILURE;
            }
        }
        if ((int) $this->option('through-id') <= (int) $this->option('after-id') || (int) $this->option('limit') > 100
            || !$this->option('backup-confirmed') || !preg_match('/^[a-f0-9]{64}$/D', (string) $this->option('confirm'))
            || !preg_match('/^[a-f0-9]{64}$/D', strtolower((string) $this->option('backup-sha256')))) {
            $this->error('Deletion requires exact review bounds, fingerprint, backup checksum and --backup-confirmed.'); return self::FAILURE;
        }
        $this->warn('Rechecking the exact reviewed batch, then permanently removing only its local copies. Database transactions cannot undo filesystem removal.');
        try {
            $arguments = [(string) $this->option('backup'), strtolower((string) $this->option('backup-sha256')),
                (int) $this->option('after-id'), (int) $this->option('through-id'), (int) $this->option('limit'),
                (string) $this->option('confirm'), (int) $this->option('expect-files'), (int) $this->option('expect-bytes'), true];
            $progress = fn ($message) => $this->line($message);
            $result = $this->option('remaining') ? $cleanup->deleteRemainingReviewed(...[...$arguments, (int) $pause, $progress])
                : $cleanup->deleteReviewed(...[...$arguments, $progress]);
            $this->info('Removed '.$result['files'].' reviewed local files; '.$result['bytes'].' bytes.');
            $this->line('Cleanup journal: '.$result['journal']);
            $this->line('Post-removal IDrive reader checks passed. Database mappings, receipts, cloud objects, portraits, untracked files, backup ZIPs and quarantine copies retained.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getFile() === (new \ReflectionClass(G9BackedLocalCleanup::class))->getFileName()) $this->error($e->getMessage());
            else $this->error('Operation incomplete. Keep all remaining files and inspect cleanup journals before retrying.');
            return self::FAILURE;
        }
    }
}
