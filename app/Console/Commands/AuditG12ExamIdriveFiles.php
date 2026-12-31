<?php

namespace App\Console\Commands;

use App\Models\G12ExamFile;
use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AuditG12ExamIdriveFiles extends Command
{
    protected $signature = 'g12-exams:audit-idrive-files {--id=* : G12 file record IDs, maximum 10} {--limit=10 : Records per run; 1..10, or 1..100 with --batch} {--batch : Audit a bounded sequential batch} {--after-id=0 : With --batch, resume after this file ID} {--through-id= : With --batch, preserve the upper file ID printed by the first run} {--cloud-only : Verify actual cloud bytes without requiring local copies}';
    protected $description = 'Read-only fresh local/cloud verification of G12 documents and thumbnails; never deletes files';

    public function handle(IdriveUploadSync $sync): int
    {
        $limit = (string) $this->option('limit');
        $ids = $this->option('id');
        $batch = (bool) $this->option('batch');
        $after = (string) $this->option('after-id'); $through = (string) $this->option('through-id');
        if (!ctype_digit($limit) || strlen($limit) > 3 || (int) $limit < 1 || (int) $limit > ($batch ? 100 : 10) || count($ids) > 10
            || !ctype_digit($after) || strlen($after) > 15 || ($through !== '' && (!ctype_digit($through) || strlen($through) > 15))
            || ($batch && $ids) || (!$batch && ($after !== '0' || $through !== ''))
            || ($batch && $through !== '' && (int) $after > (int) $through)
            || collect($ids)->contains(fn ($id) => !ctype_digit((string) $id) || (int) $id < 1)) {
            $this->error('Use --limit=1..10 with optional --id values, or --batch --limit=1..100 with valid --after-id/--through-id cursors.');
            return self::FAILURE;
        }
        $this->line('READ-ONLY '.($batch ? 'batch' : 'sample').' audit. Reading fresh local and IDrive bytes; no file or database changes.');
        try {
            $scope = $sync->scope();
            $upper = $through !== '' ? (int) $through : (int) G12ExamFile::where('kind', '!=', 'portrait')->max('id');
            $query = G12ExamFile::query()->orderBy('id');
            if ($ids) $query->whereIn('id', $ids);
            else $query->where('kind', '!=', 'portrait');
            if ($batch) {
                $query->where('id', '>', (int) $after)->where('id', '<=', $upper);
                $this->line('Batch scope: '.$scope.'; after ID: '.$after.'; through ID: '.$upper.'.');
            }
            $files = $query->limit($ids ? 10 : (int) $limit)->get();
            if ((!$batch && $files->isEmpty()) || ($ids && $files->count() !== count(array_unique($ids)))) {
                throw new RuntimeException('Requested document records not found.');
            }
            $rows = []; $failed = 0;
            foreach ($files as $file) {
                foreach (['master' => $file->path, 'thumbnail' => $file->thumbnail_path] as $role => $path) {
                    if ($role === 'thumbnail' && !$path) continue;
                    $this->line('Checking file '.$file->id.' '.$role.'...');
                    try {
                        if ($this->option('cloud-only')) {
                            if (!config('g12_exam_storage.cloud_serve')) throw new RuntimeException('Cloud delivery is disabled; review required');
                            $identity=$file->only(['path','thumbnail_path','size','thumbnail_size','sha256','kind']);
                            $bytes=app(\App\Services\G12ExamDocumentReader::class)->verifiedCloudBytes($file,$role==='thumbnail');
                            if ($bytes===null) throw new RuntimeException('Cloud verification failed: check object, receipt, record hash and access');
                            unset($bytes);
                            if ($file->fresh()?->only(array_keys($identity))!==$identity || $sync->scope()!==$scope) throw new RuntimeException('Record or storage changed during audit; retry');
                            $status='cloud bytes verified; local copy not required';
                        } else {
                            $this->verify($sync, $scope, $file, $role, $path);
                            $status = 'fresh bytes verified';
                        }
                    } catch (RuntimeException $e) {
                        $status = $e->getMessage(); ++$failed;
                    } catch (\Throwable) {
                        $status = 'Read failed; retain local file'; ++$failed;
                    }
                    $rows[] = [$file->id, $file->record_id, $file->kind, $role, $status];
                }
            }
            $this->table(['File ID', 'Exam record ID', 'Kind', 'Copy', 'Status'], $rows);
            $this->info('Exam file records checked: '.$files->count().'; copies checked: '.count($rows).'; failures: '.$failed.'.');
            if ($batch) {
                if ($failed) {
                    $this->error('Batch has failures. Resolve them and rerun this same batch before advancing.');
                } else {
                    $last = (int) ($files->last()?->id ?? $after);
                    $more = G12ExamFile::where('kind', '!=', 'portrait')->where('id', '>', $last)->where('id', '<=', $upper)->exists();
                    if ($more) $this->line('Continue: sudo -u www-data /usr/bin/php artisan g12-exams:audit-idrive-files --batch --limit='.$limit.' --after-id='.$last.' --through-id='.$upper.($this->option('cloud-only')?' --cloud-only':''));
                    else $this->info('Reached the end of this bounded ID range. Keep earlier batch results; this run alone does not certify the entire collection.');
                }
                $this->line('This is not a frozen snapshot: additions above the upper ID and edits during or after the audit require fresh checks.');
            }
            $this->line('Keep all local files. Verification does not approve cleanup or establish that other modules no longer reference these files.');
            return $failed ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Audit incomplete. Check requested IDs, receipts migration, storage permissions and IDrive configuration. Keep all local files.');
            return self::FAILURE;
        }
    }

    private function verify(IdriveUploadSync $sync, string $scope, G12ExamFile $file, string $role, mixed $path): void
    {
        if (!is_string($path) || !str_starts_with($path, 'g12_national_exam_documents/')
            || preg_match('/[\\\\\x00-\x1f]/', $path)) throw new RuntimeException('Unsupported document path; retain');
        $root = rtrim(Storage::disk('local')->path(''), '/\\');
        if (is_link($root) || !is_dir($root)) throw new RuntimeException('Local root unavailable; retain');
        $absolute = $root;
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe document path; retain');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked document path; retain');
        }
        if (!is_file($absolute)) throw new RuntimeException('Local copy missing; review required');
        $expectedSize = $role === 'master' ? $file->size : $file->thumbnail_size;
        if (!$expectedSize || $expectedSize > 20 * 1048576 || filesize($absolute) !== $expectedSize) {
            throw new RuntimeException('Local size differs from record; retain');
        }
        $source = ['key' => 'private/'.$path, 'absolute' => $absolute];
        $digest = $sync->describe($source);
        if ($role === 'master' && (!is_string($file->sha256) || !hash_equals($file->sha256, $digest['sha256']))) {
            throw new RuntimeException('Local hash differs from record; retain');
        }
        if (!$sync->matches($sync->receipt($scope, $source), $source, $digest)) {
            throw new RuntimeException('Receipt missing or differs; retain');
        }
        try {
            $stream = Storage::disk('idrive_documents')->readStream($source['key']);
        } catch (\Throwable) {
            throw new RuntimeException('Cloud copy unreadable; retain');
        }
        if (!is_resource($stream)) throw new RuntimeException('Cloud copy unreadable; retain');
        try {
            $hash = hash_init('sha256');
            $size = hash_update_stream($hash, $stream, $digest['size'] + 1);
            if (!feof($stream) || $size !== $digest['size'] || !hash_equals($digest['sha256'], hash_final($hash))) {
                throw new RuntimeException('Cloud bytes differ; retain');
            }
        } finally { fclose($stream); }
        if ($sync->scope() !== $scope || $sync->describe($source) !== $digest) {
            throw new RuntimeException('Source changed during audit; retry');
        }
    }
}
