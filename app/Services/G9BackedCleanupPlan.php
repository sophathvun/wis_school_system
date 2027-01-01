<?php

namespace App\Services;

use App\Models\G9ExamCertificateFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/** A read-only bounded plan. No deletion or filesystem mutation methods. */
class G9BackedCleanupPlan
{
    public function backupDirectory(): string { return storage_path('g9-document-backups'); }

    public function fullPlan(string $backup, string $sha256, int $after, int $upper, ?callable $progress = null): array
    {
        $plan = $this->plan($backup, $sha256, $after, $upper, 2000, $progress);
        if (G9ExamCertificateFile::where('id', '>', $plan['last_id'])->where('id', '<=', $upper)->exists()) {
            throw new RuntimeException('More than 2000 records remain; use smaller explicitly bounded ranges.');
        }
        return $plan;
    }

    public function plan(string $backup, string $sha256, int $after, int $upper, int $limit, ?callable $progress = null): array
    {
        if (!preg_match('/^g9-through-[0-9]+-[a-f0-9-]+\.zip$/D', $backup) || !preg_match('/^[a-f0-9]{64}$/D', $sha256)
            || $after < 0 || $upper <= $after || $limit < 1 || ($limit > 100 && $limit !== 2000)) throw new RuntimeException('Invalid backup or batch selection.');
        $directory = $this->backupDirectory(); $archivePath = $directory.'/'.$backup;
        if (is_link(dirname($directory)) || is_link($directory) || is_link($archivePath) || !is_file($archivePath)) throw new RuntimeException('Backup missing, linked or inaccessible.');
        if ($progress) $progress('Checking archive SHA-256 against the verified off-server copy...');
        if (!hash_equals($sha256, hash_file('sha256', $archivePath))) throw new RuntimeException('Backup SHA-256 differs from the independently verified copy.');
        $sync = app(IdriveUploadSync::class); $scope = $sync->scope();
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) throw new RuntimeException('Cannot read backup ZIP.');
        try {
            $stat = $zip->statName('manifest.json');
            if (!$stat || $stat['size'] < 1 || $stat['size'] > 16 * 1048576) throw new RuntimeException('Backup manifest missing or oversized.');
            $manifest = json_decode($zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            if (($manifest['version'] ?? null) !== 1 || ($manifest['type'] ?? null) !== 'g9-document-recovery'
                || ($manifest['scope'] ?? null) !== $scope || !is_int($manifest['through_id'] ?? null) || $manifest['through_id'] < $upper
                || !is_array($manifest['records'] ?? null) || !is_array($manifest['files'] ?? null)) throw new RuntimeException('Backup type, storage scope or ID coverage differs.');
            $backupRows = [];
            foreach ($manifest['files'] as $row) {
                if (!is_array($row) || !is_int($row['file_id'] ?? null) || !in_array($row['role'] ?? '', ['master', 'thumbnail'], true)) throw new RuntimeException('Invalid backup file mapping.');
                $key = $row['file_id'].':'.$row['role'];
                if (isset($backupRows[$key])) throw new RuntimeException('Duplicate backup mapping.');
                $backupRows[$key] = $row;
            }
            $files = G9ExamCertificateFile::where('id', '>', $after)->where('id', '<=', $upper)->orderBy('id')->limit($limit)->get();
            if ($files->isEmpty()) throw new RuntimeException('No records selected.');
            $entries = []; $bytes = 0; $copies = 0;
            foreach ($files as $file) {
                if ($progress) $progress('Rechecking document '.$file->id.' local, IDrive and recovery bytes...');
                $mapping = $file->getRawOriginal();
                if (($manifest['records'][$file->id] ?? null) !== $mapping) throw new RuntimeException('Document '.$file->id.' metadata differs from backup; retain local copies and refresh backup.');
                $rows = app(G9DocumentCleanupReview::class)->preview($file);
                foreach ($rows as $row) {
                    $saved = $backupRows[$file->id.':'.$row['role']] ?? null;
                    $entryName = 'files/'.$file->id.'/'.$row['role'].'.bin';
                    if (!$saved || ($saved['entry'] ?? null) !== $entryName || ($saved['path'] ?? null) !== $row['path']
                        || ($saved['size'] ?? null) !== $row['size'] || ($saved['sha256'] ?? null) !== $row['sha256']) throw new RuntimeException('Recovery mapping or digest differs for document '.$file->id.'.');
                    $stream = $zip->getStream($entryName);
                    if (!is_resource($stream)) throw new RuntimeException('Recovery bytes missing from archive.');
                    try {
                        $hash = hash_init('sha256'); $size = hash_update_stream($hash, $stream, $row['size'] + 1);
                        if (!feof($stream) || $size !== $row['size'] || !hash_equals($row['sha256'], hash_final($hash))) throw new RuntimeException('Archived recovery bytes differ.');
                    } finally { fclose($stream); }
                    ++$copies; $bytes += $row['size'];
                }
                $entries[] = ['mapping' => $mapping, 'files' => $rows];
            }
        } finally { $zip->close(); }
        // Confirm metadata and selected IDs again after the network reads.
        $current = G9ExamCertificateFile::where('id', '>', $after)->where('id', '<=', $upper)->orderBy('id')->limit($limit)->get()->map->getRawOriginal()->all();
        if ($current !== array_column($entries, 'mapping') || $sync->scope() !== $scope
            || is_link($archivePath) || !hash_equals($sha256, hash_file('sha256', $archivePath))) throw new RuntimeException('Selection, storage or backup changed during review.');
        $last = (int) $files->last()->id;
        $plan = ['version' => 1, 'scope' => $scope, 'database' => hash('sha256', DB::connection()->getDatabaseName()),
            'backup' => $backup, 'backup_sha256' => $sha256, 'after_id' => $after, 'through_id' => $upper, 'limit' => $limit,
            'last_id' => $last, 'record_count' => $files->count(), 'file_count' => $copies, 'bytes' => $bytes, 'entries' => $entries];
        $plan['fingerprint'] = hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
        return $plan;
    }
}
