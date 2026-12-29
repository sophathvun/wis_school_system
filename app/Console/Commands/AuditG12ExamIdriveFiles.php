<?php

namespace App\Console\Commands;

use App\Models\G12ExamFile;
use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AuditG12ExamIdriveFiles extends Command
{
    protected $signature = 'g12-exams:audit-idrive-files {--id=* : G12 file record IDs, maximum 10} {--limit=10 : Sample size, 1..10}';
    protected $description = 'Read-only fresh local/cloud verification of G12 documents and thumbnails; never deletes files';

    public function handle(IdriveUploadSync $sync): int
    {
        $limit = (string) $this->option('limit');
        $ids = $this->option('id');
        if (!ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 10 || count($ids) > 10
            || collect($ids)->contains(fn ($id) => !ctype_digit((string) $id) || (int) $id < 1)) {
            $this->error('Use --limit=1..10 and at most ten positive --id values.');
            return self::FAILURE;
        }
        $this->line('READ-ONLY sample audit. Reading fresh local and IDrive bytes; no file or database changes.');
        try {
            $scope = $sync->scope();
            $query = G12ExamFile::query()->orderBy('id');
            if ($ids) $query->whereIn('id', $ids);
            else $query->where('path', 'like', 'g12_national_exam_documents/%');
            $files = $query->limit($ids ? 10 : (int) $limit)->get();
            if ($files->isEmpty() || ($ids && $files->count() !== count(array_unique($ids)))) {
                throw new RuntimeException('Requested document records not found.');
            }
            $rows = []; $failed = 0;
            foreach ($files as $file) {
                foreach (['master' => $file->path, 'thumbnail' => $file->thumbnail_path] as $role => $path) {
                    if ($role === 'thumbnail' && !$path) continue;
                    $this->line('Checking file '.$file->id.' '.$role.'...');
                    try {
                        $this->verify($sync, $scope, $file, $role, $path);
                        $status = 'fresh bytes verified';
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
            $this->line('Keep all local files. This sample does not approve cleanup; previews, downloads and editing still require local storage.');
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
