<?php

namespace App\Services;

use App\Models\G9ExamCertificateFile;
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;
use RuntimeException;

/** Deletes only a freshly reverified, explicitly reviewed set of local copies. */
class G9BackedLocalCleanup
{
    public function root(): string { return storage_path('idrive-g9-local-cleanup'); }

    public function deleteReviewed(string $backup, string $backupSha256, int $after, int $upper, int $limit, string $fingerprint, int $expectedFiles, int $expectedBytes, bool $backupConfirmed, ?callable $progress = null): array
    {
        if (!$backupConfirmed || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint) || $upper <= $after || $after < 0 || $limit < 1 || $limit > 100 || $expectedFiles < 1 || $expectedBytes < 1) {
            throw new RuntimeException('An exact review, positive expected totals and independent backup confirmation are required.');
        }
        $this->directory($this->root(), true);
        $lockPath = $this->root().'/run.lock';
        if (is_link($lockPath)) throw new RuntimeException('Linked cleanup lock.');
        $lock = fopen($lockPath, 'c+b');
        if (!$lock) throw new RuntimeException('Cleanup lock unavailable.');
        @chmod($lockPath, 0600);
        $journal = null; $events = null; $recoveryLock = null; $removed = 0; $removedBytes = 0;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another G9 local cleanup is running.');
            // Serialize against staging/restoration of the same working copies.
            $recoveryRoot = app(G9ExamDocumentQuarantine::class)->root();
            $this->directory($recoveryRoot, true);
            if (is_link($recoveryRoot.'/operation.lock')) throw new RuntimeException('Linked recovery lock.');
            $recoveryLock = fopen($recoveryRoot.'/operation.lock', 'c');
            if (!$recoveryLock || !flock($recoveryLock, LOCK_EX | LOCK_NB)) throw new RuntimeException('A G9 recovery operation is running.');
            $plan = app(G9BackedCleanupPlan::class)->plan($backup, $backupSha256, $after, $upper, $limit, $progress);
            if (!hash_equals($fingerprint, $plan['fingerprint']) || $expectedFiles !== $plan['file_count'] || $expectedBytes !== $plan['bytes']) {
                throw new RuntimeException('Fresh plan differs from the review or expected totals. Nothing deleted; run the read-only preview again.');
            }
            // Check the selected record set once more before the first irreversible operation.
            $ids = G9ExamCertificateFile::where('id', '>', $after)->where('id', '<=', $upper)->orderBy('id')->limit($limit)->pluck('id')->all();
            if ($ids !== array_column(array_column($plan['entries'], 'mapping'), 'id')) throw new RuntimeException('Document set changed. Nothing deleted.');
            $journal = $this->root().'/'.Str::uuid();
            $this->directory($journal, true);
            File::replace($journal.'/plan.json', json_encode($plan + ['created_at' => now()->toIso8601String(), 'backup_confirmed' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
            $savedPlan = fopen($journal.'/plan.json', 'r+b');
            if (!$savedPlan) throw new RuntimeException('Cannot open saved recovery plan.');
            try {
                if (!fflush($savedPlan) || (function_exists('fsync') && !fsync($savedPlan))) throw new RuntimeException('Cannot flush recovery plan.');
            } finally { fclose($savedPlan); }
            $events = fopen($journal.'/events.jsonl', 'x+b');
            if (!$events) throw new RuntimeException('Cannot create deletion journal.');
            @chmod($journal.'/events.jsonl', 0600);
            $this->event($events, ['event' => 'started', 'fingerprint' => $fingerprint]);
            if ($progress) $progress('Cleanup journal: '.$journal);
            foreach ($plan['entries'] as $entry) {
                DB::transaction(function () use ($entry, $plan, $events, &$removed, &$removedBytes) {
                    $file = G9ExamCertificateFile::whereKey($entry['mapping']['id'])->lockForUpdate()->firstOrFail();
                    if ($file->getRawOriginal() !== $entry['mapping'] || app(IdriveUploadSync::class)->scope() !== $plan['scope']
                        || app(G9DocumentCleanupReview::class)->preview($file) !== $entry['files']) {
                        throw new RuntimeException('Document or fresh cloud/local bytes changed.');
                    }
                    foreach ($entry['files'] as $row) {
                        $absolute = $this->localPath($row['path']);
                        $digest = app(IdriveUploadSync::class)->describe(['key' => 'private/'.$row['path'], 'absolute' => $absolute]);
                        if ($digest !== ['size' => $row['size'], 'sha256' => $row['sha256']]) throw new RuntimeException('Local bytes changed before removal.');
                        // The plan and intent are durable before unlink. A crash may leave intent without completion;
                        // recovery must inspect whether the exact path still exists, never assume rollback.
                        $this->event($events, ['event' => 'removing', 'id' => $file->id, 'path' => $row['path']]);
                        if (!unlink($absolute)) throw new RuntimeException('Cannot remove reviewed local copy.');
                        ++$removed; $removedBytes += $row['size'];
                        $this->event($events, ['event' => 'removed', 'id' => $file->id, 'path' => $row['path'], 'bytes' => $row['size']]);
                    }
                    foreach ($entry['files'] as $row) {
                        $delivered = app(G9ExamDocumentReader::class)->read($file->fresh(), $row['role'] === 'thumbnail');
                        if ($delivered['source'] !== 'idrive' || strlen($delivered['bytes']) !== $row['size']
                            || !hash_equals($row['sha256'], hash('sha256', $delivered['bytes']))) throw new RuntimeException('Post-cleanup cloud reader check failed.');
                    }
                    $this->event($events, ['event' => 'cloud_reader_passed', 'id' => $file->id]);
                });
                if ($progress) $progress('Removed reviewed copies for file '.$entry['mapping']['id'].'; total local files removed: '.$removed.'.');
            }
            $this->event($events, ['event' => 'complete', 'files' => $removed, 'bytes' => $removedBytes]);
            return ['files' => $removed, 'bytes' => $removedBytes, 'journal' => $journal];
        } catch (\Throwable) {
            if (is_resource($events)) {
                try { $this->event($events, ['event' => 'stopped', 'files' => $removed, 'bytes' => $removedBytes]); } catch (\Throwable) {}
            }
            throw new RuntimeException($journal === null
                ? 'Cleanup stopped before deletion. Check review fingerprint, expected totals, fresh verification and permissions; retain all files.'
                : 'Cleanup stopped; some local files may already be removed. Journal: '.$journal.'. Do not rerun blindly; restore reviewed paths from the independent backup if needed.');
        } finally {
            if (is_resource($events)) fclose($events);
            if (is_resource($recoveryLock)) { flock($recoveryLock, LOCK_UN); fclose($recoveryLock); }
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    /** One full reviewed set, executed as independently journaled small batches. */
    public function deleteRemainingReviewed(string $backup, string $backupSha256, int $after, int $upper, int $batchSize, string $fingerprint, int $expectedFiles, int $expectedBytes, bool $backupConfirmed, int $pause = 5, ?callable $progress = null): array
    {
        if (!$backupConfirmed || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint) || $expectedFiles < 1 || $expectedBytes < 1
            || $batchSize < 1 || $batchSize > 100 || $pause < 0 || $pause > 30) throw new RuntimeException('Exact full review, backup confirmation, batch size 1..100 and pause 0..30 required.');
        $this->directory($this->root(), true);
        $lockPath = $this->root().'/remaining.lock';
        if (is_link($lockPath)) throw new RuntimeException('Linked remaining-run lock.');
        $lock = fopen($lockPath, 'c+b');
        if (!$lock) throw new RuntimeException('Cannot open remaining-run lock.');
        $run = null; $events = null; $cursor = $after; $removed = 0; $bytes = 0; $journals = [];
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another remaining-range cleanup is running.');
            $review = app(G9BackedCleanupPlan::class);
            $full = $review->fullPlan($backup, $backupSha256, $after, $upper, $progress);
            if (!hash_equals($fingerprint, $full['fingerprint']) || $full['file_count'] !== $expectedFiles || $full['bytes'] !== $expectedBytes) {
                throw new RuntimeException('Full range no longer matches the exact review and totals.');
            }
            $run = $this->root().'/bulk-'.Str::uuid();
            $this->directory($run, true);
            File::replace($run.'/review.json', json_encode($full + ['backup_confirmed' => true, 'batch_size' => $batchSize], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
            $saved = fopen($run.'/review.json', 'r+b');
            if (!$saved) throw new RuntimeException('Cannot open full-range recovery review.');
            try { if (!fflush($saved) || !fsync($saved)) throw new RuntimeException('Cannot flush full-range recovery review.'); }
            finally { fclose($saved); }
            $events = fopen($run.'/events.jsonl', 'x+b');
            if (!$events) throw new RuntimeException('Cannot open remaining-run events.');
            if (!chmod($run.'/events.jsonl', 0600)) throw new RuntimeException('Cannot protect remaining-run events.');
            $this->event($events, ['event' => 'started', 'fingerprint' => $fingerprint]);
            if ($progress) $progress('Remaining-run journal: '.$run);
            $offset = 0;
            while ($offset < count($full['entries'])) {
                $expected = array_slice($full['entries'], $offset, $batchSize);
                $batch = $review->plan($backup, $backupSha256, $cursor, $upper, $batchSize, $progress);
                if ($batch['entries'] !== $expected) throw new RuntimeException('Current batch differs from the approved full-range entries.');
                $this->event($events, ['event' => 'starting_batch', 'after_id' => $cursor, 'last_id' => $batch['last_id'], 'fingerprint' => $batch['fingerprint']]);
                $result = $this->deleteReviewed($backup, $backupSha256, $cursor, $upper, $batchSize, $batch['fingerprint'], $batch['file_count'], $batch['bytes'], true, $progress);
                $removed += $result['files']; $bytes += $result['bytes']; $journals[] = $result['journal'];
                $cursor = $batch['last_id']; $offset += count($expected);
                $this->event($events, ['event' => 'batch_complete', 'last_id' => $cursor, 'files' => $result['files'], 'bytes' => $result['bytes'], 'journal' => $result['journal']]);
                if ($progress) $progress('Batch complete through ID '.$cursor.'; total removed this run: '.$removed.' copies. Recovery journal: '.$result['journal']);
                if ($offset < count($full['entries']) && $pause > 0) sleep($pause);
            }
            if ($removed !== $expectedFiles || $bytes !== $expectedBytes) throw new RuntimeException('Completed totals differ; inspect batch journals.');
            $this->event($events, ['event' => 'complete', 'files' => $removed, 'bytes' => $bytes, 'last_id' => $cursor]);
            return ['files' => $removed, 'bytes' => $bytes, 'journal' => $run, 'batches' => $journals];
        } catch (\Throwable $e) {
            if (is_resource($events)) {
                try { $this->event($events, ['event' => 'stopped', 'last_completed_id' => $cursor, 'completed_files' => $removed, 'completed_bytes' => $bytes]); } catch (\Throwable) {}
            }
            $detail = $e instanceof RuntimeException && $e->getFile() === __FILE__ ? ' '.$e->getMessage() : '';
            throw new RuntimeException($run === null ? 'Remaining-range cleanup stopped before deletion. Recheck full preview, backup and totals.'.$detail
                : 'Remaining-range cleanup stopped. Last completed ID: '.$cursor.'. Current batch may be partially removed; do not rerun blindly. Run journal: '.$run.'. Inspect per-batch recovery journals.'.$detail);
        } finally {
            if (is_resource($events)) fclose($events);
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    /** Restore missing reviewed copies from the retained, checksum-verified ZIP. */
    public function restore(string $run): int
    {
        if (!Str::isUuid($run)) throw new RuntimeException('Invalid cleanup journal UUID.');
        $this->directory($this->root(), false);
        $directory = $this->root().'/'.$run;
        $this->directory($directory, false);
        $planPath = $directory.'/plan.json';
        if (is_link($planPath) || !is_file($planPath) || filesize($planPath) > 16 * 1048576) throw new RuntimeException('Recovery plan missing or unsafe.');
        $plan = json_decode(File::get($planPath), true, 512, JSON_THROW_ON_ERROR);
        $fingerprint = $plan['fingerprint'] ?? '';
        unset($plan['fingerprint'], $plan['created_at'], $plan['backup_confirmed']);
        if (!is_string($fingerprint) || !hash_equals($fingerprint, hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR)))
            || ($plan['version'] ?? null) !== 1 || !is_array($plan['entries'] ?? null) || count($plan['entries']) > 100
            || ($plan['database'] ?? null) !== hash('sha256', DB::connection()->getDatabaseName())
            || ($plan['scope'] ?? null) !== app(IdriveUploadSync::class)->scope()
            || !preg_match('/^g9-through-[0-9]+-[a-f0-9-]+\.zip$/D', $plan['backup'] ?? '')
            || !preg_match('/^[a-f0-9]{64}$/D', $plan['backup_sha256'] ?? '')) throw new RuntimeException('Recovery plan identity or fingerprint differs.');
        $backupDirectory = app(G9BackedCleanupPlan::class)->backupDirectory();
        $archive = $backupDirectory.'/'.$plan['backup'];
        if (is_link($backupDirectory) || is_link($archive) || !is_file($archive)
            || !hash_equals($plan['backup_sha256'], hash_file('sha256', $archive))) throw new RuntimeException('Recovery ZIP missing or checksum differs.');
        $locks = []; $zip = new \ZipArchive(); $open = false;
        try {
            foreach ([$this->root().'/run.lock', app(G9ExamDocumentQuarantine::class)->root().'/operation.lock'] as $path) {
                if (is_link($path)) throw new RuntimeException('Linked recovery operation lock.');
                $lock = fopen($path, 'c+b');
                if (!$lock) throw new RuntimeException('Cannot open recovery operation lock.');
                $locks[] = $lock;
                if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another cleanup or recovery operation is running.');
            }
            if ($zip->open($archive, \ZipArchive::RDONLY) !== true) throw new RuntimeException('Cannot open recovery ZIP.');
            $open = true; $rows = [];
            // Validate every destination and archived source before creating any file.
            foreach ($plan['entries'] as $entry) {
                $file = G9ExamCertificateFile::find($entry['mapping']['id'] ?? 0);
                if (!$file || $file->getRawOriginal() !== $entry['mapping']) throw new RuntimeException('Document mapping changed; manual recovery review required.');
                foreach ($entry['files'] as $row) {
                    if (!in_array($row['role'] ?? '', ['master', 'thumbnail'], true) || !is_int($row['size'] ?? null) || $row['size'] < 1 || $row['size'] > 20 * 1048576
                        || !preg_match('/^[a-f0-9]{64}$/D', $row['sha256'] ?? '') || $row['path'] !== ($row['role'] === 'master' ? $file->path : $file->thumbnail_path)) throw new RuntimeException('Invalid recovery file list.');
                    $name = 'files/'.$file->id.'/'.$row['role'].'.bin';
                    $bytes = $zip->getFromName($name, $row['size'] + 1);
                    if (!is_string($bytes) || strlen($bytes) !== $row['size'] || !hash_equals($row['sha256'], hash('sha256', $bytes))) throw new RuntimeException('Archived recovery bytes differ.');
                    unset($bytes);
                    $target = $this->localPath($row['path'], false);
                    if (file_exists($target) && app(IdriveUploadSync::class)->describe(['key' => 'private/'.$row['path'], 'absolute' => $target]) !== ['size' => $row['size'], 'sha256' => $row['sha256']]) throw new RuntimeException('Restore destination differs; nothing overwritten.');
                    $rows[] = $row + ['entry' => $name, 'target' => $target];
                }
            }
            $restored = 0;
            foreach ($rows as $row) {
                $target = $this->localPath($row['path'], false);
                if (file_exists($target)) continue;
                $temporary = dirname($target).'/.g9-restore-'.Str::uuid().'.tmp';
                $out = fopen($temporary, 'x+b');
                if (!$out) throw new RuntimeException('Cannot create recovery temporary file.');
                try {
                    if (!chmod($temporary, 0600)) throw new RuntimeException('Cannot protect recovery temporary file.');
                    $bytes = $zip->getFromName($row['entry'], $row['size'] + 1);
                    if (!is_string($bytes) || strlen($bytes) !== $row['size'] || !hash_equals($row['sha256'], hash('sha256', $bytes))) throw new RuntimeException('Recovery bytes changed.');
                    if (fwrite($out, $bytes) !== $row['size'] || !fflush($out) || !fsync($out)) throw new RuntimeException('Recovery write incomplete; temporary file retained.');
                } finally { fclose($out); }
                // A hard link publishes the complete file without overwriting a
                // destination another process may have created meanwhile.
                if (!link($temporary, $target)) throw new RuntimeException('Cannot publish recovered copy without overwrite; temporary file retained.');
                if (!unlink($temporary)) throw new RuntimeException('Recovered copy exists; temporary-file cleanup needs review.');
                ++$restored;
            }
            return $restored;
        } finally {
            if ($open) $zip->close();
            foreach (array_reverse($locks) as $lock) { flock($lock, LOCK_UN); fclose($lock); }
        }
    }

    private function localPath(string $path, bool $mustExist = true): string
    {
        if (!str_starts_with($path, 'g9_national_exam_documents/') || preg_match('/[\\\\:\x00-\x1f\x7f]/', $path)) throw new RuntimeException('Unsafe local path.');
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) throw new RuntimeException('Unsafe local root.');
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe path component.');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked local component.');
        }
        if (($mustExist && !is_file($absolute)) || !is_dir(dirname($absolute))) throw new RuntimeException('Local file or parent directory absent.');
        return $absolute;
    }

    private function directory(string $path, bool $create): void
    {
        if (is_link(storage_path()) || !is_dir(storage_path())) throw new RuntimeException('Unsafe storage root.');
        if ($create && !file_exists($path) && !is_link($path)) {
            if (!is_dir(dirname($path)) || is_link(dirname($path)) || !mkdir($path, 0700)) throw new RuntimeException('Cannot create private cleanup directory.');
        }
        if (is_link($path) || !is_dir($path)) throw new RuntimeException('Unsafe cleanup directory.');
    }

    private function event($stream, array $event): void
    {
        $line = json_encode($event + ['at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)."\n";
        if (fwrite($stream, $line) !== strlen($line) || !fflush($stream) || (function_exists('fsync') && !fsync($stream))) {
            throw new RuntimeException('Cannot flush cleanup journal.');
        }
    }
}
