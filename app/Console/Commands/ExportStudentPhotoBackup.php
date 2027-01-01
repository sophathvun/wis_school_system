<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\IdriveUploadSync;
use App\Services\StudentPhotoPaths;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class ExportStudentPhotoBackup extends Command
{
    protected $signature = 'student-photos:export-local-backup {--create : Create and verify a private ZIP; keep every source file} {--through-id= : Bounded upper current student record ID}';
    protected $description = 'Preview or export current and historical WIS photo folders with exact paths, metadata and verified recovery hashes';

    public function backupDirectory(): string { return storage_path('student-photo-backups'); }

    public function handle(IdriveUploadSync $sync): int
    {
        $through = (string) $this->option('through-id');
        if ($through !== '' && (!ctype_digit($through) || strlen($through) > 15 || (int) $through < 1)) {
            $this->error('Use a positive --through-id.'); return self::FAILURE;
        }
        $lock = null; $archive = null; $open = false; $partial = null;
        try {
            $scope = $sync->scope();
            $upper = $through !== '' ? (int) $through : (int) Student::max('id');
            $identities = $this->currentRecords($upper);
            $mappings = $this->mappings();
            $sources = $this->sources();
            if (!$sources) throw new RuntimeException('No local photos found in student_photos/ or students/.');
            $byPath = array_column($sources, null, 'path');
            $currentPaths = [];
            foreach ($identities as $record) {
                if (!isset($byPath[$record['photo_path']])) throw new RuntimeException('A current WIS photo is missing or outside the supported folders. Keep all files and review before export.');
                $currentPaths[$record['photo_path']] = true;
            }
            $total = array_sum(array_column($sources, 'size'));
            $this->info('Backup scope: current student records through ID '.$upper.'; '.count($identities).' records; '.count($sources).' physical photos; '.number_format($total / 1048576, 2).' MiB.');
            $this->line('Physical photos outside current paths in this range: '.count(array_diff_key($byPath, $currentPaths)).'. All are included; none are approved for deletion.');
            if (!$this->option('create')) {
                $this->line('Preview only: no cloud requests or changes. Use --create to build a private verified ZIP.');
                return self::SUCCESS;
            }
            if (!class_exists(ZipArchive::class)) throw new RuntimeException('PHP ZIP extension is required.');
            $directory = $this->backupDirectory();
            if (is_link(dirname($directory)) || is_link($directory)) throw new RuntimeException('Linked backup directory.');
            if (!is_dir($directory) && !mkdir($directory, 0700)) throw new RuntimeException('Cannot create private backup directory.');
            if (is_link($directory.'/export.lock')) throw new RuntimeException('Linked backup lock.');
            $lock = fopen($directory.'/export.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another backup export may be running.');
            $free = disk_free_space($directory);
            if ($free === false || $free < $total + 32 * 1048576 + count($sources) * 4096) {
                throw new RuntimeException('Insufficient free disk space for this backup plus safety margin. No photo files changed.');
            }
            $target = $directory.'/student-photos-through-'.$upper.'-'.Str::uuid().'.zip';
            $partial = $target.'.partial';
            $output = fopen($partial, 'x+b');
            if (!$output) throw new RuntimeException('Cannot reserve private backup file.');
            try {
                if (!chmod($partial, 0600)) throw new RuntimeException('Cannot restrict backup permissions.');
            } finally { fclose($output); }
            $archive = new ZipArchive();
            if ($archive->open($partial, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create backup ZIP.');
            $open = true;
            $entries = [];
            foreach ($sources as $index => $item) {
                $source = $this->source($item['path']);
                $digest = $sync->describe($source);
                if ($digest['size'] !== $item['size']) throw new RuntimeException('Source size changed; retry export.');
                $entry = 'files/'.$item['path'];
                if (!$archive->addFile($source['absolute'], $entry) || !$archive->setCompressionName($entry, ZipArchive::CM_STORE)) {
                    throw new RuntimeException('Cannot add recovery bytes.');
                }
                $entries[] = ['path' => $item['path'], 'entry' => $entry] + $digest;
                if (($index + 1) % 100 === 0) $this->line('Prepared '.($index + 1).' copies...');
            }
            $manifest = json_encode(['version' => 1, 'type' => 'student-photo-recovery', 'created_at' => now()->toIso8601String(),
                'through_id' => $upper, 'scope' => $scope, 'records' => $identities, 'cloud_mappings' => $mappings, 'files' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (!$archive->addFromString('manifest.json', $manifest) || !$archive->close()) throw new RuntimeException('Cannot finish backup ZIP.');
            $open = false;
            if ($archive->open($partial, ZipArchive::RDONLY) !== true) throw new RuntimeException('Cannot reopen backup ZIP.');
            $open = true;
            if ($archive->getFromName('manifest.json') !== $manifest) throw new RuntimeException('Backup manifest verification failed.');
            foreach ($entries as $index => $entry) {
                $stream = $archive->getStream($entry['entry']);
                if (!is_resource($stream)) throw new RuntimeException('Cannot verify archived copy.');
                try {
                    $hash = hash_init('sha256'); $size = hash_update_stream($hash, $stream, $entry['size'] + 1);
                    if (!feof($stream) || $size !== $entry['size'] || !hash_equals($entry['sha256'], hash_final($hash))) throw new RuntimeException('Archived bytes differ.');
                } finally { fclose($stream); }
                if ($sync->describe($this->source($entry['path'])) !== ['size' => $entry['size'], 'sha256' => $entry['sha256']]) {
                    throw new RuntimeException('Local bytes changed during backup; retry export.');
                }
                if (($index + 1) % 100 === 0) $this->line('Verified '.($index + 1).' archived copies...');
            }
            $archive->close(); $open = false;
            if ($this->currentRecords($upper) !== $identities || $this->mappings() !== $mappings || $this->sources() !== $sources || $sync->scope() !== $scope) throw new RuntimeException('Records, cloud mappings, folder files or storage changed; retry export.');
            if (!rename($partial, $target)) throw new RuntimeException('Cannot finalize verified backup.');
            $this->info('Verified backup: '.$target);
            $this->line('ZIP bytes: '.filesize($target));
            $this->line('ZIP SHA-256: '.hash_file('sha256', $target));
            $this->line('Download this private ZIP off the server and compare its SHA-256. Until then it is not an independent backup.');
            $this->line('All physical photos in the two WIS folders are included; current record metadata is bounded by the printed upper ID. Later edits need a fresh backup. No cleanup is approved.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e instanceof RuntimeException && $e->getFile() === __FILE__ ? $e->getMessage() : 'Backup incomplete. Check ZIP support, storage access and configuration.');
            if ($partial !== null) $this->line('Any .partial archive is incomplete and must not be used for cleanup approval.');
            $this->line('Keep all local files. No source files were moved or deleted.');
            return self::FAILURE;
        } finally {
            if ($open && $archive) $archive->close();
            if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
        }
    }

    private function source(mixed $path): array
    {
        if (!is_string($path)) throw new RuntimeException('Unsupported photo path.');
        try { $key = StudentPhotoPaths::folderKey($path); }
        catch (\Throwable) { throw new RuntimeException('Unsafe or unsupported WIS photo path.'); }
        $absolute = rtrim(Storage::disk('public')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) throw new RuntimeException('Local root missing or linked.');
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe source path.');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked source path.');
        }
        clearstatcache(true, $absolute);
        if (!is_file($absolute)) throw new RuntimeException('A local photo is missing. Restore any quarantined pilot before exporting.');
        return ['key' => $key, 'absolute' => $absolute];
    }

    private function currentRecords(int $upper): array
    {
        return DB::table('tb_student')->select(['id', 'student_id', 'photo_path'])->where('id', '<=', $upper)
            ->whereNotNull('photo_path')->where('photo_path', '!=', '')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function mappings(): array
    {
        return DB::table('student_photo_cloud_copies')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function sources(): array
    {
        $root = rtrim(Storage::disk('public')->path(''), '/\\');
        if (!is_dir($root) || is_link($root)) throw new RuntimeException('Public photo root is missing or linked.');
        $sources = [];
        $walk = function (string $path) use (&$walk, &$sources, $root): void {
            $directory = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (is_link($directory) || !is_dir($directory)) throw new RuntimeException('Linked or invalid photo directory.');
            foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
                if ($entry->isLink()) throw new RuntimeException('Linked photo entry; review required.');
                $relative = $path.'/'.$entry->getFilename();
                if ($entry->isDir()) { $walk($relative); continue; }
                $source = $this->source($relative);
                $size = filesize($source['absolute']);
                if ($size === false || $size < 1 || $size > \App\Services\StudentPhotoCloud::MAX_BYTES) throw new RuntimeException('Empty or oversized local photo; review required.');
                $sources[$relative] = ['path' => $relative, 'size' => $size];
            }
        };
        foreach (['student_photos', 'students'] as $folder) {
            if (is_link($root.DIRECTORY_SEPARATOR.$folder)) throw new RuntimeException('Linked photo folder.');
            if (file_exists($root.DIRECTORY_SEPARATOR.$folder)) $walk($folder);
        }
        ksort($sources, SORT_STRING);
        return array_values($sources);
    }
}
