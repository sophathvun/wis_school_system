<?php

namespace App\Console\Commands;

use App\Services\GradeSkippingApprovalCleanup;
use Illuminate\Console\Command;

class CleanupGradeSkippingApprovalImages extends Command
{
    protected $signature = 'grade-skipping:cleanup-approval-images {--include-unmapped : Include explicitly reviewed images only when their owners are absent and snapshot references are zero} {--delete : Permanently remove only the exact reviewed local approval image set} {--confirm= : Exact fingerprint from the read-only preview} {--expect-files= : Reviewed local file count} {--expect-bytes= : Reviewed byte count} {--backup-confirmed : Acknowledge an independent restorable backup}';
    protected $description = 'Preview exact grade-skipping approval image cleanup; deletion requires explicit review and backup acknowledgement';

    public function handle(GradeSkippingApprovalCleanup $cleanup): int
    {
        $delete = (bool) $this->option('delete');
        if ($delete) {
            foreach (['expect-files', 'expect-bytes'] as $option) {
                $value = (string) $this->option($option);
                if (!ctype_digit($value) || strlen($value) > 15 || (int) $value < 1) {
                    $this->error('Specify positive --expect-files and --expect-bytes totals from the exact preview.'); return self::FAILURE;
                }
            }
            if (!$this->option('backup-confirmed') || !preg_match('/^[a-f0-9]{64}$/D', (string) $this->option('confirm'))) {
                $this->error('Deletion requires --backup-confirmed and the exact --confirm fingerprint.'); return self::FAILURE;
            }
        } elseif ($this->option('confirm') !== null || $this->option('backup-confirmed') || $this->option('expect-files') !== null || $this->option('expect-bytes') !== null) {
            $this->error('Omit confirmation options for read-only preview.'); return self::FAILURE;
        }
        try {
            if (!$delete) {
                $this->line('READ-ONLY exact approval-image cleanup preview. No files or database records changed.');
                $plan = $cleanup->plan(fn ($message) => $this->line($message), (bool) $this->option('include-unmapped'));
                $rows = [];
                foreach ($plan['entries'] as $entry) foreach ($entry['files'] as $file) {
                    $rows[] = [$entry['mapping']['id'], $file['field'], 'private/'.$file['path'], $file['size'], $file['sha256']];
                }
                foreach ($plan['unmapped'] as $file) $rows[] = [$file['request_id'], 'reviewed unmapped; owner absent', 'private/'.$file['path'], $file['size'], $file['sha256']];
                $this->table(['Request ID', 'Copy', 'Exact local path', 'Bytes', 'SHA-256'], $rows);
                $this->info('Reviewed plan: '.$plan['records'].' approved requests; '.$plan['files'].' local images; '.$plan['bytes'].' bytes ('.number_format($plan['bytes'] / 1048576, 2).' MiB).');
                $this->line('Review fingerprint: '.$plan['fingerprint']);
                $this->line('Reviewed unmapped images included: '.count($plan['unmapped']).'.');
                $this->line('No images deleted. Shared, existing/deleted-owner unmapped, or unverified images block the whole plan.');
            } else {
                $this->warn('Freshly checking the complete exact plan before permanent local removal. Filesystem unlinks cannot be rolled back.');
                $result = $cleanup->deleteReviewed((string) $this->option('confirm'), (int) $this->option('expect-files'), (int) $this->option('expect-bytes'), true,
                    fn ($message) => $this->line($message), (bool) $this->option('include-unmapped'));
                $this->info('Removed '.$result['files'].' reviewed local approval images; '.$result['bytes'].' bytes.');
                $this->line('Cleanup journal: '.$result['journal']);
            }
            $this->line('IDrive objects, database snapshots, settings, workflow signer copies, attachments, backups and quarantine copies retained.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getFile() === (new \ReflectionClass(GradeSkippingApprovalCleanup::class))->getFileName()) $this->error($e->getMessage());
            else $this->error('Review incomplete. Keep all images; check current mappings, shared paths, local/cloud bytes, receipts and permissions.');
            return self::FAILURE;
        }
    }
}
