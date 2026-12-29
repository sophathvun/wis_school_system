<?php

namespace App\Console\Commands;

use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AuditGradeSkippingIdriveFiles extends Command
{
    protected $signature = 'grade-skipping:audit-idrive-files {--limit=10 : Fresh sample size, 1..100} {--all : Freshly verify every retained grade-skipping file}';
    protected $description = 'Read-only grade-skipping folder inventory and fresh IDrive byte verification; never deletes files';

    public function handle(IdriveUploadSync $sync): int
    {
        $limit = (string) $this->option('limit');
        if (!ctype_digit($limit) || strlen($limit) > 3 || (int) $limit < 1 || (int) $limit > 100) {
            $this->error('Use --limit=1..100, or --all.'); return self::FAILURE;
        }
        $this->line('READ-ONLY grade-skipping inventory. No moves, deletions, cloud writes or database changes.');
        try {
            $scope = $sync->scope(); $files = []; $folders = []; $total = 0;
            foreach ($sync->files() as $source) {
                if (!str_starts_with($source['key'], 'private/grade-skipping/')) continue;
                clearstatcache(true, $source['absolute']);
                $size = filesize($source['absolute']);
                if ($size === false) throw new RuntimeException('Cannot measure retained file.');
                $parts = explode('/', $source['key']);
                $folder = count($parts) > 3 ? $parts[2] : '(root files)';
                $folders[$folder] ??= ['files' => 0, 'bytes' => 0];
                ++$folders[$folder]['files']; $folders[$folder]['bytes'] += $size; $total += $size;
                $files[$source['key']] = $source;
            }
            uasort($folders, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);
            $rows = [];
            foreach ($folders as $folder => $stats) $rows[] = [$folder, $stats['files'], number_format($stats['bytes'] / 1048576, 2)];
            $this->table(['Grade-skipping subfolder', 'Local files', 'Local MiB'], $rows);
            $this->info('Retained local files: '.count($files).'; bytes: '.$total.' ('.number_format($total / 1048576, 2).' MiB).');
            if (!$files) { $this->warn('No retained files found. This does not establish that database records have no missing files.'); return self::SUCCESS; }
            ksort($files);
            $selected = $this->option('all') ? $files : array_slice($files, 0, (int) $limit, true);
            $rows = []; $failed = 0;
            foreach ($selected as $source) {
                $this->line('Checking '.$source['key'].'...');
                try {
                    $digest = $sync->describe($source);
                    // Includes retained archive ZIPs; stream hashing avoids loading large objects into memory.
                    if ($digest['size'] > 256 * 1048576) throw new RuntimeException('Oversized file; separate review required');
                    if (!$sync->matches($sync->receipt($scope, $source), $source, $digest)) throw new RuntimeException('Receipt missing or differs; retain');
                    $stream = Storage::disk('idrive_documents')->readStream($source['key']);
                    if (!is_resource($stream)) throw new RuntimeException('Cloud copy unreadable; retain');
                    try {
                        $hash = hash_init('sha256');
                        $bytes = hash_update_stream($hash, $stream, $digest['size'] + 1);
                        if (!feof($stream) || $bytes !== $digest['size'] || hash_final($hash) !== $digest['sha256']) throw new RuntimeException('Cloud bytes differ; retain');
                    } finally { fclose($stream); }
                    if ($sync->scope() !== $scope || $sync->describe($source) !== $digest) throw new RuntimeException('Source changed during audit; retry');
                    $status = 'fresh bytes verified';
                } catch (\Throwable $e) {
                    ++$failed;
                    $status = $e instanceof RuntimeException && $e->getFile() === __FILE__ ? $e->getMessage() : 'Read failed; retain file';
                }
                $rows[] = [$source['key'], $status];
            }
            $this->table(['Retained path', 'Fresh verification'], $rows);
            $this->info('Files checked: '.count($selected).'; failures: '.$failed.'.');
            $this->line('Coverage: '.($this->option('all') ? 'all inventoried physical files' : 'sample only').'; database mappings and missing database-referenced files were not audited.');
            $this->line('Keep all local files. Viewing, approval reports, organization and archive build/delete/restore workflows still depend on local storage.');
            return $failed ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Inventory incomplete. Check local roots, links, receipts migration, permissions and IDrive configuration. No changes made.');
            return self::FAILURE;
        }
    }
}
