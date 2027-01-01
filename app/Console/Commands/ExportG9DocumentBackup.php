<?php

namespace App\Console\Commands;

use App\Models\G9ExamCertificateFile;
use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class ExportG9DocumentBackup extends Command
{
    protected $signature = 'g9-exams:export-local-backup {--create : Create and verify a private ZIP; keep every source file} {--through-id= : Bounded upper document ID}';
    protected $description = 'Preview or export G9 local documents with exact paths, metadata and verified recovery hashes';

    public function backupDirectory(): string { return storage_path('g9-document-backups'); }

    public function handle(IdriveUploadSync $sync): int
    {
        $through = (string) $this->option('through-id');
        if ($through !== '' && (!ctype_digit($through) || strlen($through) > 15 || (int) $through < 1)) {
            $this->error('Use a positive --through-id.'); return self::FAILURE;
        }
        $lock = null; $archive = null; $open = false; $partial = null;
        try {
            $scope = $sync->scope();
            $upper = $through !== '' ? (int) $through : (int) G9ExamCertificateFile::max('id');
            $files = G9ExamCertificateFile::where('id', '<=', $upper)->orderBy('id')->get();
            if ($files->isEmpty()) throw new RuntimeException('No documents in this range.');
            $identities = $files->mapWithKeys(fn ($file) => [$file->id => $file->getRawOriginal()])->all();
            $sources = []; $total = 0;
            foreach ($files as $file) {
                foreach (['master' => $file->path, 'thumbnail' => $file->thumbnail_path] as $role => $path) {
                    if ($role === 'thumbnail' && !$path) continue;
                    $source = $this->source($path);
                    $size = filesize($source['absolute']);
                    if ($size < 1 || $size > 20 * 1048576 || ($role === 'master' && $size !== $file->size)) {
                        throw new RuntimeException('File '.$file->id.' '.$role.' has an unsupported or changed local size.');
                    }
                    $sources[] = ['file_id' => $file->id, 'role' => $role, 'path' => $path, 'source' => $source, 'size' => $size];
                    $total += $size;
                }
            }
            $this->info('Backup scope: through ID '.$upper.'; '.$files->count().' records; '.count($sources).' copies; '.number_format($total / 1048576, 2).' MiB.');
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
                throw new RuntimeException('Insufficient free disk space for this backup plus safety margin. No document files changed.');
            }
            $target = $directory.'/g9-through-'.$upper.'-'.Str::uuid().'.zip';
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
                $entry = 'files/'.$item['file_id'].'/'.$item['role'].'.bin';
                if (!$archive->addFile($source['absolute'], $entry) || !$archive->setCompressionName($entry, ZipArchive::CM_STORE)) {
                    throw new RuntimeException('Cannot add recovery bytes.');
                }
                $receipt = $sync->receipt($scope, $source);
                $entries[] = ['file_id' => $item['file_id'], 'role' => $item['role'], 'path' => $item['path'], 'entry' => $entry] + $digest
                    + ['receipt' => $receipt ? ['object_key' => $receipt->object_key, 'size' => (int) $receipt->size, 'sha256' => $receipt->sha256] : null];
                if (($index + 1) % 100 === 0) $this->line('Prepared '.($index + 1).' copies...');
            }
            $manifest = json_encode(['version' => 1, 'type' => 'g9-document-recovery', 'created_at' => now()->toIso8601String(),
                'through_id' => $upper, 'scope' => $scope, 'records' => $identities, 'files' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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
            $current = G9ExamCertificateFile::where('id', '<=', $upper)->orderBy('id')->get()->mapWithKeys(fn ($file) => [$file->id => $file->getRawOriginal()])->all();
            if ($current !== $identities || $sync->scope() !== $scope) throw new RuntimeException('Records or storage changed; retry export.');
            if (!rename($partial, $target)) throw new RuntimeException('Cannot finalize verified backup.');
            $this->info('Verified backup: '.$target);
            $this->line('ZIP bytes: '.filesize($target));
            $this->line('ZIP SHA-256: '.hash_file('sha256', $target));
            $this->line('Download this private ZIP off the server and compare its SHA-256. Until then it is not an independent backup.');
            $this->line('All source files remain. Newer IDs and later edits are outside this snapshot. No cleanup is approved.');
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
        if (!is_string($path) || !str_starts_with($path, 'g9_national_exam_documents/') || preg_match('/[\\\\:\x00-\x1f\x7f]/', $path)) throw new RuntimeException('Unsupported source path.');
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) throw new RuntimeException('Local root missing or linked.');
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe source path.');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked source path.');
        }
        clearstatcache(true, $absolute);
        if (!is_file($absolute)) throw new RuntimeException('A local copy is missing. Restore any quarantined pilot before exporting.');
        return ['key' => 'private/'.$path, 'absolute' => $absolute];
    }
}
