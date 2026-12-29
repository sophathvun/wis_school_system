<?php

namespace App\Console\Commands;

use App\Models\G12ExamFile;
use App\Services\{G12ExamDocumentQuarantine, IdriveUploadSync};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PreviewG12DocumentCleanup extends Command
{
    protected $signature = 'g12-exams:preview-local-cleanup {--all : Verify every document in the bounded ID range} {--limit=100 : Records per preview, 1..100, unless --all} {--after-id=0 : Resume after this file ID} {--through-id= : Preserve the upper ID from an earlier preview}';
    protected $description = 'Read-only exact G12 local cleanup inventory with fresh cloud verification; no deletion option';

    public function handle(G12ExamDocumentQuarantine $review, IdriveUploadSync $sync): int
    {
        $limit = (string) $this->option('limit'); $after = (string) $this->option('after-id'); $through = (string) $this->option('through-id');
        if (!ctype_digit($limit) || strlen($limit) > 3 || (int) $limit < 1 || (int) $limit > 100
            || !ctype_digit($after) || strlen($after) > 15
            || ($through !== '' && (!ctype_digit($through) || strlen($through) > 15 || (int) $through < (int) $after))) {
            $this->error('Use --limit=1..100 and valid nonnegative ID bounds.'); return self::FAILURE;
        }
        $this->line('READ-ONLY cleanup preview. Fresh local/cloud reads; no moves, deletions or database writes.');
        $records = 0; $copies = 0; $bytes = 0; $last = (int) $after; $rows = [];
        try {
            $scope = $sync->scope();
            $upper = $through === '' ? (int) G12ExamFile::where('kind', '!=', 'portrait')->max('id') : (int) $through;
            $this->line('Storage scope: '.$scope.'; after ID: '.$after.'; through ID: '.$upper.'.');
            $hash = hash_init('sha256');
            hash_update($hash, json_encode(['version' => 1, 'scope' => $scope, 'database' => DB::connection()->getDatabaseName(),
                'after' => (int) $after, 'through' => $upper], JSON_THROW_ON_ERROR));
            while (true) {
                $batch = G12ExamFile::where('kind', '!=', 'portrait')->where('id', '>', $last)->where('id', '<=', $upper)
                    ->orderBy('id')->limit($this->option('all') ? 100 : (int) $limit)->get();
                if ($batch->isEmpty()) break;
                foreach ($batch as $file) {
                    $this->line('Verifying file '.$file->id.'...');
                    $mapping = $file->only(['id', 'record_id', 'kind', 'path', 'thumbnail_path', 'size', 'thumbnail_size', 'sha256']);
                    $verified = $review->preview($file);
                    if ($file->fresh()?->only(array_keys($mapping)) !== $mapping || $sync->scope() !== $scope) {
                        throw new \RuntimeException('Mapping or scope changed.');
                    }
                    hash_update($hash, json_encode(['mapping' => $mapping, 'files' => $verified], JSON_THROW_ON_ERROR));
                    foreach ($verified as $entry) {
                        $rows[] = [$file->id, $file->record_id, $entry['role'], 'private/'.$entry['path'], $entry['size'], $entry['sha256']];
                        ++$copies; $bytes += $entry['size'];
                    }
                    ++$records; $last = (int) $file->id;
                }
                $this->table(['File ID', 'Exam record ID', 'Copy', 'Exact local path', 'Bytes', 'SHA-256'], $rows);
                $rows = [];
                $this->line('Progress: '.$records.' document records; '.$copies.' local files; '.$bytes.' bytes.');
                if (!$this->option('all')) break;
            }
            $this->info('Cleanup preview: '.$records.' document records; '.$copies.' local files; '.$bytes.' bytes ('.number_format($bytes / 1048576, 2).' MiB).');
            $this->line('Review fingerprint: '.hash_final($hash));
            $more = G12ExamFile::where('kind', '!=', 'portrait')->where('id', '>', $last)->where('id', '<=', $upper)->exists();
            if ($more) $this->line('Continue: sudo -u www-data /usr/bin/php artisan g12-exams:preview-local-cleanup --limit='.$limit.' --after-id='.$last.' --through-id='.$upper);
            else $this->info('Reached the end of this bounded cleanup preview.');
            $this->line('The fingerprint records this preview only; it is not a deletion token or saved executable plan.');
            $this->line('Only tracked master/thumbnail paths were reviewed. Portraits, untracked files, backups and quarantine recovery copies are excluded.');
            $this->line('Retain all files. Review prior reference scans and filename-only/external references. Live edits and new files need fresh checks before any later cleanup.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Preview INCOMPLETE near file '.($file->id ?? $last).'. Keep every local file; check cloud bytes, receipts, local/shared paths and configuration.');
            $this->line('Earlier rows are partial results, not an approved cleanup plan. No changes made.');
            return self::FAILURE;
        }
    }
}
