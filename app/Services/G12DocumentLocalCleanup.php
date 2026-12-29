<?php

namespace App\Services;

use App\Models\G12ExamFile;
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;
use RuntimeException;

/** Deletes only a freshly reverified, explicitly reviewed set of local copies. */
class G12DocumentLocalCleanup
{
    private const FIELDS = ['id', 'record_id', 'kind', 'path', 'thumbnail_path', 'size', 'thumbnail_size', 'sha256'];

    public function root(): string { return storage_path('idrive-g12-local-cleanup'); }

    public function plan(int $upper, ?callable $progress = null): array
    {
        $scope = app(IdriveUploadSync::class)->scope();
        $hash = hash_init('sha256');
        // Identical serialization to the complete preview with --after-id=0.
        hash_update($hash, json_encode(['version' => 1, 'scope' => $scope, 'database' => DB::connection()->getDatabaseName(),
            'after' => 0, 'through' => $upper], JSON_THROW_ON_ERROR));
        $entries = []; $count = 0; $bytes = 0;
        foreach (G12ExamFile::where('kind', '!=', 'portrait')->where('id', '<=', $upper)->orderBy('id')->lazyById(100) as $file) {
            if ($progress) $progress('Verifying file '.$file->id.'...');
            $mapping = $file->only(self::FIELDS);
            $files = app(G12ExamDocumentQuarantine::class)->preview($file);
            if ($file->fresh()?->only(self::FIELDS) !== $mapping || app(IdriveUploadSync::class)->scope() !== $scope) {
                throw new RuntimeException('Mapping or storage scope changed.');
            }
            $entry = ['mapping' => $mapping, 'files' => $files];
            hash_update($hash, json_encode($entry, JSON_THROW_ON_ERROR));
            $entries[] = $entry;
            $count += count($files); $bytes += array_sum(array_column($files, 'size'));
        }
        return ['version' => 1, 'scope' => $scope, 'through_id' => $upper, 'fingerprint' => hash_final($hash),
            'record_count' => count($entries), 'file_count' => $count, 'bytes' => $bytes, 'entries' => $entries];
    }

    public function deleteReviewed(int $upper, string $fingerprint, int $expectedFiles, int $expectedBytes, bool $backupConfirmed, ?callable $progress = null): array
    {
        if (!$backupConfirmed || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint) || $upper < 1 || $expectedFiles < 1 || $expectedBytes < 1) {
            throw new RuntimeException('An exact review, positive expected totals and independent backup confirmation are required.');
        }
        $this->directory($this->root(), true);
        $lockPath = $this->root().'/run.lock';
        if (is_link($lockPath)) throw new RuntimeException('Linked cleanup lock.');
        $lock = fopen($lockPath, 'c+b');
        if (!$lock) throw new RuntimeException('Cleanup lock unavailable.');
        @chmod($lockPath, 0600);
        $journal = null; $events = null; $removed = 0; $removedBytes = 0;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another G12 local cleanup is running.');
            $plan = $this->plan($upper, $progress);
            if (!hash_equals($fingerprint, $plan['fingerprint']) || $expectedFiles !== $plan['file_count'] || $expectedBytes !== $plan['bytes']) {
                throw new RuntimeException('Fresh plan differs from the review or expected totals. Nothing deleted; run the read-only preview again.');
            }
            // Check the selected record set once more before the first irreversible operation.
            $ids = G12ExamFile::where('kind', '!=', 'portrait')->where('id', '<=', $upper)->orderBy('id')->pluck('id')->all();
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
                    $file = G12ExamFile::whereKey($entry['mapping']['id'])->lockForUpdate()->firstOrFail();
                    if ($file->only(self::FIELDS) !== $entry['mapping'] || app(IdriveUploadSync::class)->scope() !== $plan['scope']
                        || app(G12ExamDocumentQuarantine::class)->preview($file) !== $entry['files']) {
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
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    private function localPath(string $path): string
    {
        if (!str_starts_with($path, 'g12_national_exam_documents/') || preg_match('/[\\\\\x00-\x1f]/', $path)) throw new RuntimeException('Unsafe local path.');
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) throw new RuntimeException('Unsafe local root.');
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe path component.');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked local component.');
        }
        if (!is_file($absolute)) throw new RuntimeException('Local file absent.');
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
