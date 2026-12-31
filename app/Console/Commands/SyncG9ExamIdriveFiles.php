<?php

namespace App\Console\Commands;

use App\Models\G9ExamCertificateFile;
use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{File, Log, Storage};
use RuntimeException;

class SyncG9ExamIdriveFiles extends Command
{
    protected $signature = 'g9-exams:sync-idrive-files {--id=* : Required G9 file IDs, maximum 10} {--copy : Upload selected copies and verify actual cloud bytes}';
    protected $description = 'Preview or sync only explicitly selected G9 documents; retain local files and protect existing cloud versions';

    public function handle(IdriveUploadSync $sync): int
    {
        $ids = $this->option('id');
        if (!$ids || count($ids) > 10 || collect($ids)->contains(fn ($id) => !ctype_digit((string) $id) || strlen((string) $id) > 15 || (int) $id < 1)) {
            $this->error('Specify 1..10 valid --id values.');
            return self::FAILURE;
        }
        $lock = null; $locked = false;
        $currentId = null; $currentRole = null;
        try {
            $files = G9ExamCertificateFile::whereIn('id', $ids)->orderBy('id')->get();
            if ($files->count() !== count(array_unique($ids))) throw new RuntimeException('Requested records not found.');
            $scope = $sync->scope();
            if ($this->option('copy')) {
                // Share the generic upload sync lock so both cannot replace objects concurrently.
                $directory = Storage::disk('local')->path('idrive-upload-sync');
                if (is_link($directory) || is_link($directory.'/run.lock')) throw new RuntimeException('Linked sync lock; review required.');
                File::ensureDirectoryExists($directory, 0700);
                $lock = fopen($directory.'/run.lock', 'c');
                if (!$lock || !($locked = flock($lock, LOCK_EX | LOCK_NB))) throw new RuntimeException('Another sync may be running; retry later.');
            }
            // Preflight all selected sources before the first upload.
            $selected = [];
            foreach ($files as $file) {
                foreach (['master' => $file->path, 'thumbnail' => $file->thumbnail_path] as $role => $path) {
                    $currentId = $file->id; $currentRole = $role;
                    if ($role === 'thumbnail' && !$path) continue;
                    $source = $this->source($path);
                    $digest = $sync->describe($source);
                    if ($digest['size'] < 1 || $digest['size'] > 20 * 1048576
                        || ($role === 'master' && $digest['size'] !== $file->size)) throw new RuntimeException('Local size invalid or differs from record.');
                    $selected[] = compact('file', 'role', 'source', 'digest');
                }
            }
            $this->line($this->option('copy') ? 'Selected uploads only. Local files are retained; verified receipts will be recorded.' : 'PREVIEW ONLY. No cloud requests, uploads or database changes.');
            $rows = [];
            foreach ($selected as $item) {
                ['file' => $file, 'role' => $role, 'source' => $source, 'digest' => $digest] = $item;
                $currentId = $file->id; $currentRole = $role;
                if ($this->option('copy')) {
                    if ($file->fresh()?->getRawOriginal() !== $file->getRawOriginal()
                        || $this->source(substr($source['key'], 8)) !== $source
                        || $sync->describe($source) !== $digest) throw new RuntimeException('Record or local bytes changed; retry.');
                    // This service refuses to overwrite unowned/modified objects,
                    // archives owned older versions and verifies fresh remote bytes.
                    $sync->copy($scope, $source, $digest);
                    if ($file->fresh()?->getRawOriginal() !== $file->getRawOriginal()) throw new RuntimeException('Record changed during copy; audit again.');
                }
                $rows[] = [$file->id, $role, $digest['size'], $this->option('copy') ? 'cloud bytes verified; receipt recorded' : 'selected for upload'];
            }
            $this->table(['File ID', 'Copy', 'Bytes', 'Status'], $rows);
            $this->info('Selected records: '.$files->count().'; copies: '.count($selected).'; failures: 0.');
            $this->line('Keep all local files. G9 viewing and JPG downloads still require them.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::warning('Selected G9 IDrive sync stopped.', ['file_id' => $currentId, 'copy' => $currentRole, 'exception_type' => get_class($e)]);
            $this->error('Stopped at file '.($currentId ?? 'selection').' '.($currentRole ?? '').'. '.($e instanceof RuntimeException ? $e->getMessage() : 'Storage or database operation failed; check access and configuration.'));
            $this->line('Earlier successful copies may remain verified. Keep all local files; no further copies were attempted.');
            return self::FAILURE;
        } finally {
            if (is_resource($lock)) { if ($locked) flock($lock, LOCK_UN); fclose($lock); }
        }
    }

    private function source(mixed $path): array
    {
        if (!is_string($path) || !str_starts_with($path, 'g9_national_exam_documents/')
            || preg_match('/[\\\\:\x00-\x1f]/', $path)) throw new RuntimeException('Unsupported document path.');
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) throw new RuntimeException('Local root unavailable or linked.');
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe document path.');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked document path.');
        }
        if (!is_file($absolute)) throw new RuntimeException('Local copy missing.');
        return ['key' => 'private/'.$path, 'absolute' => $absolute];
    }
}
