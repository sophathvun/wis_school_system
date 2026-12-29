<?php

namespace App\Services;

use App\Models\StudentSkippingGrade;
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;
use RuntimeException;

/** Reversible pilot of one approved request's signature/stamp. Never deletes bytes. */
class GradeSkippingApprovalQuarantine
{
    private const FIELDS = ['signature_path', 'stamp_path'];

    public function root(): string { return storage_path('idrive-grade-skipping-approval-quarantine'); }

    public function preview(StudentSkippingGrade $record): array
    {
        if ($record->status !== 'approved' || !config('grade_skipping_storage.approval_cloud_serve')) {
            throw new RuntimeException('Select an approved request and enable approval cloud serving first.');
        }
        $rows = []; $seen = [];
        foreach (self::FIELDS as $field) {
            $path = $record->approval_snapshot[$field] ?? null;
            $absolute = $this->localPath($record->id, $path);
            if (isset($seen[$path])) throw new RuntimeException('Signature and stamp share a path; retain both.');
            $seen[$path] = true;
            $shared = StudentSkippingGrade::withTrashed()->where('id', '!=', $record->id)->where(function ($query) use ($path) {
                foreach (['approval_snapshot', 'workflow_signer_snapshot'] as $snapshot) {
                    foreach (self::FIELDS as $field) $query->orWhere($snapshot.'->'.$field, $path);
                }
            })->exists();
            if ($shared) throw new RuntimeException('An image path is shared by another request; retain it.');
            $digest = $this->digest($absolute);
            $bytes = app(GradeSkippingApprovalImages::class)->verifiedCloudBytes($record, $field);
            if ($bytes === null || strlen($bytes) !== $digest['size'] || hash('sha256', $bytes) !== $digest['sha256']) {
                throw new RuntimeException('Fresh cloud/local image verification failed; retain both copies.');
            }
            $rows[] = ['field' => $field, 'path' => $path] + $digest;
        }
        return $rows;
    }

    public function stage(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $record = StudentSkippingGrade::whereKey($id)->lockForUpdate()->firstOrFail();
            $rows = $this->preview($record); $identity = $this->identity($record);
            $this->directory($this->root(), true);
            if (stat($this->root())['dev'] !== stat(Storage::disk('local')->path(''))['dev']) {
                throw new RuntimeException('Recovery and local storage must share a filesystem.');
            }
            $run = (string) Str::uuid(); $directory = $this->root().'/'.$run;
            $this->directory($directory, true);
            $state = ['version' => 1, 'identity' => $identity, 'rows' => $rows, 'status' => 'planned', 'created_at' => now()->toIso8601String()];
            $this->save($directory, $state);
            try {
                foreach ($rows as $row) {
                    $source = $this->localPath($record->id, $row['path']);
                    if ($this->identity($record->fresh()) !== $identity || $this->digest($source) !== ['size' => $row['size'], 'sha256' => $row['sha256']]) {
                        throw new RuntimeException('Request or local bytes changed before staging.');
                    }
                    if (!rename($source, $directory.'/'.$row['field'].'.bin')) throw new RuntimeException('Cannot quarantine image.');
                }
                $state['status'] = 'staged'; $this->save($directory, $state);
            } catch (\Throwable) {
                throw new RuntimeException('Staging interrupted. Restore recovery run '.$run.' before continuing.');
            }
            return $run;
        });
    }

    public function restore(string $run): void
    {
        if (!Str::isUuid($run)) throw new RuntimeException('Invalid recovery UUID.');
        $this->directory($this->root()); $directory = $this->root().'/'.$run; $this->directory($directory);
        $manifest = $directory.'/manifest.json';
        if (is_link($manifest) || !is_file($manifest) || filesize($manifest) > 65536) throw new RuntimeException('Invalid recovery manifest.');
        $state = json_decode(File::get($manifest), true, 512, JSON_THROW_ON_ERROR);
        if (($state['version'] ?? null) !== 1 || !in_array($state['status'] ?? '', ['planned', 'staged', 'restored'], true)) throw new RuntimeException('Invalid recovery state.');
        DB::transaction(function () use ($state, $directory) {
            $record = StudentSkippingGrade::whereKey($state['identity']['id'] ?? 0)->lockForUpdate()->firstOrFail();
            if ($this->identity($record) !== $state['identity']) throw new RuntimeException('Request mapping changed; review recovery manually.');
            $rows = $state['rows'] ?? [];
            if (array_column($rows, 'field') !== self::FIELDS) throw new RuntimeException('Invalid recovery file list.');
            // Validate both destinations before moving either file.
            foreach ($rows as $row) {
                if (($record->approval_snapshot[$row['field']] ?? null) !== ($row['path'] ?? null)
                    || !is_int($row['size'] ?? null) || $row['size'] < 1 || $row['size'] > 20 * 1048576
                    || !preg_match('/^[a-f0-9]{64}$/D', $row['sha256'] ?? '')) throw new RuntimeException('Invalid recovery image entry.');
                $target = $this->localPath($record->id, $row['path']);
                $source = $directory.'/'.$row['field'].'.bin';
                if (is_link($source)) throw new RuntimeException('Linked recovery image.');
                $expected = ['size' => $row['size'], 'sha256' => $row['sha256']];
                if (file_exists($target)) {
                    if ($this->digest($target) !== $expected) throw new RuntimeException('Destination differs; nothing overwritten.');
                } elseif ($this->digest($source) !== $expected) throw new RuntimeException('Recovery image bytes differ.');
            }
            foreach ($rows as $row) {
                $target = $this->localPath($record->id, $row['path']);
                if (!file_exists($target) && !rename($directory.'/'.$row['field'].'.bin', $target)) throw new RuntimeException('Restore interrupted; rerun this same restore.');
            }
            $state['status'] = 'restored'; $this->save($directory, $state);
        });
    }

    private function identity(StudentSkippingGrade $record): array
    {
        return ['id' => $record->id, 'student_id' => $record->student_id, 'reference_number' => $record->reference_number,
            'status' => $record->status, 'snapshot' => $record->approval_snapshot,
            'scope' => app(IdriveUploadSync::class)->scope(), 'database' => hash('sha256', DB::connection()->getDatabaseName())];
    }

    private function localPath(int $id, mixed $path): string
    {
        if (!is_string($path) || !preg_match('~^grade-skipping/approvals/'.$id.'/[^/\\\\\x00-\x1f:]+$~D', $path)
            || in_array(basename($path), ['.', '..'], true)) throw new RuntimeException('Unsupported approval snapshot path.');
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
        if (is_link($absolute) || !is_dir($absolute)) throw new RuntimeException('Unsafe local root.');
        $parts = explode('/', $path);
        foreach ($parts as $index => $part) {
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute) || ($index < count($parts) - 1 && !is_dir($absolute))) throw new RuntimeException('Local parent missing or linked.');
        }
        return $absolute;
    }

    private function digest(string $path): array
    {
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path) || filesize($path) < 1 || filesize($path) > 20 * 1048576) throw new RuntimeException('Local/recovery image unavailable.');
        return app(IdriveUploadSync::class)->describe(['key' => 'private/check', 'absolute' => $path]);
    }

    private function directory(string $path, bool $create = false): void
    {
        if ($create && !file_exists($path) && !is_link($path)) {
            if (!is_dir(dirname($path)) || is_link(dirname($path)) || !mkdir($path, 0700)) throw new RuntimeException('Cannot create recovery directory.');
        }
        if (is_link($path) || !is_dir($path)) throw new RuntimeException('Recovery directory missing or linked.');
    }

    private function save(string $directory, array $state): void
    {
        File::replace($directory.'/manifest.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
    }
}
