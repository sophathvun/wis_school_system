<?php

namespace App\Services;

use App\Models\StudentDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Reversible test of cloud-only document delivery. Never purges any bytes. */
class StudentDocumentMirrorQuarantine
{
    public function root(): string { return storage_path('idrive-document-cleanup'); }

    public function preview(StudentDocument $document): array
    {
        $rows = app(StudentDocumentLocalAudit::class)->review($document);
        $row = collect($rows)->first(fn ($row) => $row['disk'] === 'local' && $row['path'] === $document->local_mirror_path);
        if (!$row || $row['status'] !== 'review candidate') throw new RuntimeException('Current mirror is missing, shared or not verified.');
        return $row;
    }

    private function identity(StudentDocument $document): array
    {
        return ['id' => $document->id, 'cloud_path' => $document->file_path, 'mirror_path' => $document->local_mirror_path,
            'sha256' => $document->file_sha256, 'size' => (int) $document->file_size,
            'scope' => hash('sha256', json_encode([config('app.url'), DB::connection()->getDatabaseName(),
                Storage::disk('local')->path(''), config('filesystems.disks.idrive_documents.bucket'),
                config('filesystems.disks.idrive_documents.endpoint')], JSON_THROW_ON_ERROR))];
    }

    public function stage(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $document = StudentDocument::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->preview($document); // Fresh cloud and local verification, no fallback.
            $identity = $this->identity($document);
            $run = (string) Str::uuid();
            $directory = $this->root().'/'.$run;
            File::ensureDirectoryExists($directory, 0700);
            $state = ['version' => 1, 'identity' => $identity, 'status' => 'planned', 'created_at' => now()->toIso8601String()];
            // Save recovery information before the atomic same-filesystem move.
            File::replace($directory.'/manifest.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
            if (!rename(Storage::disk('local')->path($document->local_mirror_path), $directory.'/mirror.bin')) throw new RuntimeException('Cannot quarantine mirror.');
            $state['status'] = 'staged';
            File::replace($directory.'/manifest.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
            return $run;
        });
    }

    public function restore(string $run): void
    {
        if (!Str::isUuid($run)) throw new RuntimeException('Invalid recovery run.');
        $directory = $this->root().'/'.$run;
        if (is_link($directory) || is_link($directory.'/manifest.json') || is_link($directory.'/mirror.bin')) throw new RuntimeException('Linked recovery path.');
        $state = json_decode(File::get($directory.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        if (($state['version'] ?? null) !== 1 || !in_array($state['status'] ?? null, ['planned', 'staged', 'restored'], true)) throw new RuntimeException('Invalid recovery state.');
        DB::transaction(function () use ($state, $directory) {
            $document = StudentDocument::whereKey($state['identity']['id'] ?? 0)->lockForUpdate()->firstOrFail();
            if ($document->storage_disk !== 'idrive_documents' || !StudentDocumentPaths::validCloud($document->file_path ?? '')
                || $document->local_mirror_path !== StudentDocumentPaths::mirror($document->file_path)
                || $this->identity($document) !== $state['identity']) throw new RuntimeException('Document mapping changed. Review recovery manually.');
            $root = realpath(Storage::disk('local')->path(''));
            if (!$root || is_link($root.'/idrive-student-documents')) throw new RuntimeException('Unsafe fallback root.');
            $target = Storage::disk('local')->path($document->local_mirror_path);
            if (is_link($target) || file_exists($target)) {
                if (is_link($target) || !is_file($target) || filesize($target) !== (int) $document->file_size
                    || hash_file('sha256', $target) !== $document->file_sha256) throw new RuntimeException('Fallback destination exists with different contents.');
                // Idempotent restore, or process interruption after the rename.
            } else {
                $source = $directory.'/mirror.bin';
                if (!is_file($source) || filesize($source) !== (int) $document->file_size
                    || hash_file('sha256', $source) !== $document->file_sha256) throw new RuntimeException('Recovery copy failed verification.');
                File::ensureDirectoryExists(dirname($target), 0750);
                if (!rename($source, $target)) throw new RuntimeException('Cannot restore fallback.');
            }
            $state['status'] = 'restored';
            File::replace($directory.'/manifest.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
        });
    }
}
