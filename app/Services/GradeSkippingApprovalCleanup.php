<?php

namespace App\Services;

use App\Models\StudentSkippingGrade;
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;
use RuntimeException;

class GradeSkippingApprovalCleanup
{
    public function root(): string { return storage_path('idrive-grade-skipping-approval-cleanup'); }

    public function plan(?callable $progress = null, bool $includeUnmapped = false): array
    {
        $sync = app(IdriveUploadSync::class); $scope = $sync->scope(); $physical = []; $entries = []; $paths = [];
        foreach ($sync->files() as $source) {
            if (str_starts_with($source['key'], 'private/grade-skipping/approvals/')) $physical[substr($source['key'], 8)] = true;
        }
        if (!$physical) throw new RuntimeException('No local approval images found. Nothing is approved for removal.');
        if ($progress) $progress('Local approval images inventoried: '.count($physical).'.');
        $query = StudentSkippingGrade::withTrashed()->where(function ($q) {
            $q->where('approval_snapshot->signature_path', 'like', 'grade-skipping/approvals/%')
                ->orWhere('approval_snapshot->stamp_path', 'like', 'grade-skipping/approvals/%');
        })->orderBy('id');
        foreach ($query->lazyById(100) as $record) {
            $snapshot = $record->approval_snapshot ?? [];
            if (!isset($physical[$snapshot['signature_path'] ?? '']) && !isset($physical[$snapshot['stamp_path'] ?? ''])) continue;
            if ($record->trashed() || $record->status !== 'approved') throw new RuntimeException('Request '.$record->id.' is deleted or not approved. Retain its images.');
            if ($progress) $progress('Verifying approval request '.$record->id.'...');
            $mapping = $this->mapping($record);
            $rows = app(GradeSkippingApprovalQuarantine::class)->preview($record);
            if ($this->mapping($record->fresh()) !== $mapping || $sync->scope() !== $scope) throw new RuntimeException('Request or storage scope changed during review.');
            foreach ($rows as $row) {
                if (!isset($physical[$row['path']]) || isset($paths[$row['path']])) throw new RuntimeException('Missing or shared image path; retain all local images.');
                $paths[$row['path']] = true;
            }
            $entries[] = ['mapping' => $mapping, 'files' => $rows];
        }
        $unmapped = array_diff_key($physical, $paths);
        if ($unmapped && !$includeUnmapped) {
            throw new RuntimeException('Unmapped local approval images: '.count($unmapped).'. First path: '.array_key_first($unmapped).'. No removal approved; review their owners separately.');
        }
        $unmappedRows = [];
        ksort($unmapped);
        foreach (array_keys($unmapped) as $path) {
            if ($progress) $progress('Verifying reviewed unmapped image '.$path.'...');
            $unmappedRows[] = $this->unmappedRow($path, $scope);
        }
        $bytes = array_sum(array_column($unmappedRows, 'size'));
        foreach ($entries as $entry) $bytes += array_sum(array_column($entry['files'], 'size'));
        $plan = ['version' => 1, 'scope' => $scope, 'database' => hash('sha256', DB::connection()->getDatabaseName()),
            'records' => count($entries), 'files' => count($paths) + count($unmappedRows), 'bytes' => $bytes, 'entries' => $entries,
            'include_unmapped' => $includeUnmapped, 'unmapped' => $unmappedRows];
        $plan['fingerprint'] = hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
        return $plan;
    }

    public function deleteReviewed(string $fingerprint, int $expectedFiles, int $expectedBytes, bool $backupConfirmed, ?callable $progress = null, bool $includeUnmapped = false): array
    {
        if (!$backupConfirmed || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint) || $expectedFiles < 1 || $expectedBytes < 1) {
            throw new RuntimeException('Exact review, expected positive totals and independent backup acknowledgement are required.');
        }
        $this->directory($this->root());
        $lockPath = $this->root().'/run.lock';
        if (is_link($lockPath)) throw new RuntimeException('Linked cleanup lock.');
        $lock = fopen($lockPath, 'c+b');
        if (!$lock) throw new RuntimeException('Cannot open cleanup lock.');
        @chmod($lockPath, 0600);
        $directory = null; $events = null; $removed = 0; $bytes = 0;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another cleanup is running.');
            $plan = $this->plan($progress, $includeUnmapped);
            if (!hash_equals($fingerprint, $plan['fingerprint']) || $plan['files'] !== $expectedFiles || $plan['bytes'] !== $expectedBytes) {
                throw new RuntimeException('Review or expected totals differ.');
            }
            $directory = $this->root().'/'.Str::uuid(); $this->directory($directory);
            File::replace($directory.'/plan.json', json_encode($plan + ['created_at' => now()->toIso8601String(), 'backup_confirmed' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
            $savedPlan = fopen($directory.'/plan.json', 'r+b');
            if (!$savedPlan) throw new RuntimeException('Cannot open recovery plan.');
            try { if (!fflush($savedPlan) || (function_exists('fsync') && !fsync($savedPlan))) throw new RuntimeException('Cannot flush recovery plan.'); }
            finally { fclose($savedPlan); }
            $events = fopen($directory.'/events.jsonl', 'x+b');
            if (!$events) throw new RuntimeException('Cannot create cleanup journal.');
            @chmod($directory.'/events.jsonl', 0600);
            $this->event($events, ['event' => 'started', 'fingerprint' => $fingerprint]);
            if ($progress) $progress('Cleanup journal: '.$directory);
            foreach ($plan['unmapped'] as $row) {
                DB::transaction(function () use ($row, $plan, $events, &$removed, &$bytes) {
                    // Lock the inferred owner slot when supported; a newly created owner stops removal.
                    if (StudentSkippingGrade::withTrashed()->whereKey($row['request_id'])->lockForUpdate()->first()
                        || $this->unmappedRow($row['path'], $plan['scope']) !== $row) throw new RuntimeException('Unmapped image ownership or bytes changed.');
                    $source = $this->localPath($row['request_id'], $row['path']);
                    $digest = app(IdriveUploadSync::class)->describe(['key' => 'private/'.$row['path'], 'absolute' => $source]);
                    if ($digest !== ['size' => $row['size'], 'sha256' => $row['sha256']]) throw new RuntimeException('Unmapped local image changed.');
                    $this->event($events, ['event' => 'removing', 'request_id' => $row['request_id'], 'path' => $row['path'], 'kind' => 'reviewed unmapped']);
                    if (!unlink($source)) throw new RuntimeException('Cannot remove reviewed unmapped image.');
                    ++$removed; $bytes += $row['size'];
                    $this->event($events, ['event' => 'removed', 'request_id' => $row['request_id'], 'path' => $row['path'], 'bytes' => $row['size'], 'kind' => 'reviewed unmapped']);
                });
                if ($progress) $progress('Removed reviewed unmapped image; total files removed: '.$removed.'.');
            }
            foreach ($plan['entries'] as $entry) {
                DB::transaction(function () use ($entry, $plan, $events, &$removed, &$bytes) {
                    $record = StudentSkippingGrade::whereKey($entry['mapping']['id'])->lockForUpdate()->firstOrFail();
                    if ($this->mapping($record) !== $entry['mapping'] || app(IdriveUploadSync::class)->scope() !== $plan['scope']
                        || app(GradeSkippingApprovalQuarantine::class)->preview($record) !== $entry['files']) {
                        throw new RuntimeException('Request or fresh cloud/local verification changed.');
                    }
                    foreach ($entry['files'] as $row) {
                        $source = $this->localPath($record->id, $row['path']);
                        $digest = app(IdriveUploadSync::class)->describe(['key' => 'private/'.$row['path'], 'absolute' => $source]);
                        if ($digest !== ['size' => $row['size'], 'sha256' => $row['sha256']]) throw new RuntimeException('Image changed before removal.');
                        $this->event($events, ['event' => 'removing', 'request_id' => $record->id, 'path' => $row['path']]);
                        if (!unlink($source)) throw new RuntimeException('Cannot remove reviewed local image.');
                        ++$removed; $bytes += $row['size'];
                        $this->event($events, ['event' => 'removed', 'request_id' => $record->id, 'path' => $row['path'], 'bytes' => $row['size']]);
                    }
                });
                if ($progress) $progress('Removed reviewed approval copies for request '.$entry['mapping']['id'].'; total files removed: '.$removed.'.');
            }
            $this->event($events, ['event' => 'complete', 'files' => $removed, 'bytes' => $bytes]);
            return ['files' => $removed, 'bytes' => $bytes, 'journal' => $directory];
        } catch (\Throwable) {
            if (is_resource($events)) { try { $this->event($events, ['event' => 'stopped', 'files' => $removed, 'bytes' => $bytes]); } catch (\Throwable) {} }
            throw new RuntimeException($directory === null ? 'Cleanup stopped before deletion. Check fresh verification, fingerprint, totals and permissions; retain all images.'
                : 'Cleanup stopped; some images may already be removed. Journal: '.$directory.'. Do not retry blindly; use the independent backup for recovery.');
        } finally {
            if (is_resource($events)) fclose($events);
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    private function mapping(StudentSkippingGrade $record): array
    {
        return ['id' => $record->id, 'student_id' => $record->student_id, 'reference_number' => $record->reference_number,
            'status' => $record->status, 'snapshot' => $record->approval_snapshot, 'deleted_at' => $record->getRawOriginal('deleted_at')];
    }

    private function unmappedRow(string $path, string $scope): array
    {
        if (!preg_match('~^grade-skipping/approvals/([1-9][0-9]{0,14})/[^/]+$~D', $path, $match)) throw new RuntimeException('Unrecognized unmapped image path.');
        $id = (int) $match[1];
        if (StudentSkippingGrade::withTrashed()->whereKey($id)->exists()) throw new RuntimeException('Unmapped image has an existing owner; review separately.');
        $referenced = StudentSkippingGrade::withTrashed()->where(function ($query) use ($path) {
            foreach (['approval_snapshot', 'workflow_signer_snapshot'] as $snapshot) {
                foreach (['signature_path', 'stamp_path'] as $field) $query->orWhere($snapshot.'->'.$field, $path);
            }
        })->exists();
        if ($referenced) throw new RuntimeException('Unmapped image is referenced by a request snapshot; retain it.');
        $source = ['key' => 'private/'.$path, 'absolute' => $this->localPath($id, $path)];
        $sync = app(IdriveUploadSync::class); $digest = $sync->describe($source);
        if ($digest['size'] < 1 || $digest['size'] > 20 * 1048576 || !$sync->matches($sync->receipt($scope, $source), $source, $digest)) throw new RuntimeException('Unmapped image receipt/size verification failed.');
        $stream = Storage::disk('idrive_documents')->readStream($source['key']);
        if (!is_resource($stream)) throw new RuntimeException('Unmapped cloud image unavailable.');
        try {
            $hash = hash_init('sha256'); $size = hash_update_stream($hash, $stream, $digest['size'] + 1);
            if (!feof($stream) || $size !== $digest['size'] || hash_final($hash) !== $digest['sha256']) throw new RuntimeException('Unmapped cloud image bytes differ.');
        } finally { fclose($stream); }
        if ($sync->scope() !== $scope || $sync->describe($source) !== $digest) throw new RuntimeException('Unmapped image or scope changed.');
        return ['request_id' => $id, 'path' => $path] + $digest;
    }

    private function localPath(int $id, string $path): string
    {
        if (!preg_match('~^grade-skipping/approvals/'.$id.'/[^/\\\\\x00-\x1f:]+$~D', $path) || in_array(basename($path), ['.', '..'], true)) throw new RuntimeException('Unsafe approval path.');
        $source = rtrim(Storage::disk('local')->path(''), '/\\');
        if (is_link($source) || !is_dir($source)) throw new RuntimeException('Unsafe local root.');
        foreach (explode('/', $path) as $part) {
            $source .= DIRECTORY_SEPARATOR.$part;
            if (is_link($source)) throw new RuntimeException('Linked approval path.');
        }
        if (!is_file($source)) throw new RuntimeException('Approval image unavailable.');
        return $source;
    }

    private function directory(string $path): void
    {
        if (is_link(storage_path()) || !is_dir(storage_path())) throw new RuntimeException('Unsafe storage root.');
        if (!file_exists($path) && !is_link($path)) {
            if (!is_dir(dirname($path)) || is_link(dirname($path)) || !mkdir($path, 0700)) throw new RuntimeException('Cannot create private cleanup directory.');
        }
        if (is_link($path) || !is_dir($path)) throw new RuntimeException('Unsafe cleanup directory.');
    }

    private function event($stream, array $event): void
    {
        $line = json_encode($event + ['at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)."\n";
        if (fwrite($stream, $line) !== strlen($line) || !fflush($stream) || (function_exists('fsync') && !fsync($stream))) throw new RuntimeException('Cannot flush cleanup journal.');
    }
}
