<?php

namespace App\Console\Commands;

use App\Services\G12DocumentLocalCleanup;
use Illuminate\Console\Command;

class CleanupG12LocalDocuments extends Command
{
    protected $signature = 'g12-exams:cleanup-local-documents {--through-id= : Upper ID from the complete preview} {--delete : Permanently remove exactly the reviewed local copies} {--confirm= : Complete review fingerprint} {--expect-files= : Exact reviewed local file count} {--expect-bytes= : Exact reviewed byte count} {--backup-confirmed : Acknowledge an independent restorable backup and prior reference review}';
    protected $description = 'Reverify a complete G12 cleanup review; deletion requires explicit exact review and backup acknowledgement';

    public function handle(G12DocumentLocalCleanup $cleanup): int
    {
        $upper = (string) $this->option('through-id');
        if (!ctype_digit($upper) || strlen($upper) > 15 || (int) $upper < 1) {
            $this->error('Specify the positive --through-id from the full preview.'); return self::FAILURE;
        }
        $delete = (bool) $this->option('delete');
        if ($delete) {
            foreach (['expect-files', 'expect-bytes'] as $option) {
                $value = (string) $this->option($option);
                if (!ctype_digit($value) || strlen($value) > 15 || (int) $value < 1) {
                    $this->error('Deletion requires exact positive --expect-files and --expect-bytes totals.'); return self::FAILURE;
                }
            }
            if (!$this->option('backup-confirmed') || !preg_match('/^[a-f0-9]{64}$/D', (string) $this->option('confirm'))) {
                $this->error('Deletion requires --backup-confirmed and the exact --confirm fingerprint.'); return self::FAILURE;
            }
        } elseif ($this->option('confirm') !== null || $this->option('backup-confirmed') || $this->option('expect-files') !== null || $this->option('expect-bytes') !== null) {
            $this->error('Review confirmation options require --delete; omit them for read-only verification.'); return self::FAILURE;
        }
        try {
            if (!$delete) {
                $this->line('READ-ONLY review verification. No moves, deletions, journals or database changes.');
                $plan = $cleanup->plan((int) $upper, fn ($message) => $this->line($message));
                $this->info('Reviewed plan: '.$plan['record_count'].' documents; '.$plan['file_count'].' local files; '.$plan['bytes'].' bytes.');
                $this->line('Review fingerprint: '.$plan['fingerprint']);
                $this->line('No files deleted. Compare these totals and fingerprint with the complete exact-path preview.');
            } else {
                $this->warn('Rechecking the complete plan, then permanently removing only matching local copies. Filesystem removals cannot be rolled back by a database transaction.');
                $result = $cleanup->deleteReviewed((int) $upper, (string) $this->option('confirm'), (int) $this->option('expect-files'),
                    (int) $this->option('expect-bytes'), true, fn ($message) => $this->line($message));
                $this->info('Removed '.$result['files'].' reviewed local files; '.$result['bytes'].' bytes.');
                $this->line('Cleanup journal: '.$result['journal']);
                $this->line('IDrive objects, database mappings, receipts, portraits, untracked files, backups and quarantine copies retained.');
            }
            return self::SUCCESS;
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getFile() === (new \ReflectionClass(G12DocumentLocalCleanup::class))->getFileName()) $this->error($e->getMessage());
            else $this->error('Verification failed. Keep all files and check local/cloud reads, receipts, configuration and permissions.');
            return self::FAILURE;
        }
    }
}
