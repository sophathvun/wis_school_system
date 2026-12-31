<?php

namespace App\Console\Commands;

use App\Models\G9ExamCertificateFile;
use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AuditG9ExamIdriveFiles extends Command
{
    protected $signature = 'g9-exams:audit-idrive-files {--limit=25 : Records per batch, 1..100} {--after-id=0 : Resume after this file ID} {--through-id= : Bounded upper file ID} {--remaining : Continue successful batches automatically} {--pause=5 : Seconds between batches, 0..30}';
    protected $description = 'Read-only fresh comparison of G9 local documents, upload receipts and actual IDrive bytes';

    public function handle(IdriveUploadSync $sync): int
    {
        $limit = (string) $this->option('limit');
        $after = (string) $this->option('after-id');
        $through = (string) $this->option('through-id');
        $pause = (string) $this->option('pause');
        if (!ctype_digit($limit) || strlen($limit) > 3 || (int) $limit < 1 || (int) $limit > 100
            || !ctype_digit($after) || strlen($after) > 15
            || ($through !== '' && (!ctype_digit($through) || strlen($through) > 15 || (int) $after > (int) $through))
            || !ctype_digit($pause) || strlen($pause) > 2 || (int) $pause > 30) {
            $this->error('Use --limit=1..100, valid ID cursors and --pause=0..30.');
            return self::FAILURE;
        }
        $this->line('READ-ONLY fresh local/receipt/cloud audit. No uploads, deletions or database changes.');
        $totalRecords = 0; $totalCopies = 0;
        try {
            $scope = $sync->scope();
            $upper = $through !== '' ? (int) $through : (int) G9ExamCertificateFile::max('id');
            $cursor = (int) $after;
            $this->line('Bounded scope: '.$scope.'; after ID: '.$cursor.'; through ID: '.$upper.'.');
            do {
                $batchStart = $cursor;
                $files = G9ExamCertificateFile::where('id', '>', $cursor)->where('id', '<=', $upper)->orderBy('id')->limit((int) $limit)->get();
                $rows = []; $failed = 0;
                foreach ($files as $file) {
                    foreach (['master' => $file->path, 'thumbnail' => $file->thumbnail_path] as $role => $path) {
                        if ($role === 'thumbnail' && !$path) continue;
                        $this->line('Checking file '.$file->id.' '.$role.'...');
                        try {
                            $this->verify($sync, $scope, $file, $role, $path);
                            $status = 'fresh local/receipt/cloud bytes verified';
                        } catch (RuntimeException $e) {
                            $status = $e->getMessage(); ++$failed;
                        } catch (\Throwable) {
                            $status = 'Read failed; retain local file'; ++$failed;
                        }
                        $rows[] = [$file->id, $role, $status];
                    }
                }
                $this->table(['File ID', 'Copy', 'Status'], $rows);
                $totalRecords += $files->count(); $totalCopies += count($rows);
                $this->info('Exam file records checked: '.$files->count().'; copies checked: '.count($rows).'; failures: '.$failed.'.');
                if ($failed) {
                    $this->error('Stopped at failed batch. Keep all local files. Resolve failures and retry this same batch:');
                    $this->line($this->resume($batchStart, $upper));
                    return self::FAILURE;
                }
                $cursor = (int) ($files->last()?->id ?? $cursor);
                $more = G9ExamCertificateFile::where('id', '>', $cursor)->where('id', '<=', $upper)->exists();
                if ($more) $this->line('Continue: '.$this->resume($cursor, $upper));
                if (!$more || !$this->option('remaining')) break;
                if ((int) $pause) sleep((int) $pause);
            } while (true);
            $this->info('This run: '.$totalRecords.' records; '.$totalCopies.' copies; 0 failures.');
            if (!$more) $this->info('Reached the end of this bounded ID range. Keep all earlier batch results.');
            $this->line('Additions above the upper ID and edits during or after this audit require fresh checks.');
            $this->line('G9 viewing and JPG downloads still require local files. Verification does not approve deletion.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Audit incomplete. Check receipts migration, local access and IDrive configuration. Keep all local files.');
            return self::FAILURE;
        }
    }

    private function resume(int $after, int $upper): string
    {
        return 'sudo -u www-data /usr/bin/php artisan g9-exams:audit-idrive-files --limit='.$this->option('limit').' --after-id='.$after.' --through-id='.$upper.($this->option('remaining') ? ' --remaining --pause='.$this->option('pause') : '');
    }

    private function verify(IdriveUploadSync $sync, string $scope, G9ExamCertificateFile $file, string $role, mixed $path): void
    {
        // Compare stored scalar values: Eloquent creates separate Carbon objects
        // for the same timestamp, which fail a strict object identity comparison.
        $identityKeys = array_flip(['path', 'thumbnail_path', 'size', 'sha256', 'kind', 'candidate_id', 'updated_at']);
        $identity = array_intersect_key($file->getRawOriginal(), $identityKeys);
        if (!is_string($path) || !str_starts_with($path, 'g9_national_exam_documents/')
            || preg_match('/[\\\\:\x00-\x1f]/', $path)) throw new RuntimeException('Unsupported document path; retain');
        $root = rtrim(Storage::disk('local')->path(''), '/\\');
        if (is_link($root) || !is_dir($root)) throw new RuntimeException('Local root unavailable; retain');
        $absolute = $root;
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe document path; retain');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked document path; retain');
        }
        clearstatcache(true, $absolute);
        if (!is_file($absolute)) throw new RuntimeException('Local copy missing; review required');
        $size = filesize($absolute);
        if (!$size || $size > 20 * 1048576) throw new RuntimeException('Local size unsupported; retain');
        if ($role === 'master' && $size !== $file->size) throw new RuntimeException('Local size differs from record; retain');
        $source = ['key' => 'private/'.$path, 'absolute' => $absolute];
        $digest = $sync->describe($source);
        // G9 stores the original upload hash before image optimization. Compare
        // the stored bytes with the transfer receipt and a fresh cloud read.
        $receipt = $sync->receipt($scope, $source);
        $receiptMatches = $sync->matches($receipt, $source, $digest);
        // Even a missing/stale receipt needs a fresh read to distinguish an
        // absent or different cloud object from matching bytes without a receipt.
        try {
            $stream = Storage::disk('idrive_documents')->readStream($source['key']);
        } catch (\Throwable) {
            throw new RuntimeException('Cloud copy unreadable; retain');
        }
        if (!is_resource($stream)) throw new RuntimeException('Cloud copy unreadable; retain');
        try {
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $stream, $digest['size'] + 1);
            if (!feof($stream) || $bytes !== $digest['size'] || !hash_equals($digest['sha256'], hash_final($hash))) {
                throw new RuntimeException('Cloud bytes differ; retain');
            }
        } finally { fclose($stream); }
        if ($sync->scope() !== $scope || $sync->describe($source) !== $digest
            || array_intersect_key($file->fresh()?->getRawOriginal() ?? [], $identityKeys) !== $identity) {
            throw new RuntimeException('Source, record or receipt changed during audit; retry');
        }
        if (!$receiptMatches) throw new RuntimeException('Cloud matches local; receipt missing or stale; retain');
        if (!$sync->matches($sync->receipt($scope, $source), $source, $digest)) {
            throw new RuntimeException('Source, record or receipt changed during audit; retry');
        }
    }
}
