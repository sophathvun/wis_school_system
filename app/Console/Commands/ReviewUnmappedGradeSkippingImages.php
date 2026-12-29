<?php

namespace App\Console\Commands;

use App\Models\StudentSkippingGrade;
use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ReviewUnmappedGradeSkippingImages extends Command
{
    protected $signature = 'grade-skipping:review-unmapped-approval-images';
    protected $description = 'Read-only owner and fresh cloud verification report for unmapped local approval images';

    public function handle(IdriveUploadSync $sync): int
    {
        $this->line('READ-ONLY unmapped-image review. No moves, deletions, database changes or cloud writes.');
        try {
            $scope = $sync->scope(); $mapped = [];
            foreach (StudentSkippingGrade::where('status', 'approved')->orderBy('id')->lazyById(100) as $record) {
                foreach (['signature_path', 'stamp_path'] as $field) {
                    $path = $record->approval_snapshot[$field] ?? null;
                    if (is_string($path)) $mapped[$path] = true;
                }
            }
            $rows = []; $failed = 0; $bytes = 0;
            foreach ($sync->files() as $source) {
                if (!str_starts_with($source['key'], 'private/grade-skipping/approvals/')) continue;
                $path = substr($source['key'], 8);
                if (isset($mapped[$path])) continue;
                $this->line('Reviewing '.$path.'...');
                $id = preg_match('~^grade-skipping/approvals/([1-9][0-9]*)/[^/]+$~D', $path, $match) ? $match[1] : null;
                $owner = $id ? StudentSkippingGrade::withTrashed()->find($id) : null;
                $state = $owner ? ($owner->trashed() ? 'soft-deleted owner' : 'owner '.$owner->status.'; different snapshot') : ($id ? 'owner absent' : 'unrecognized path');
                $references = StudentSkippingGrade::withTrashed()->where(function ($query) use ($path) {
                    foreach (['approval_snapshot', 'workflow_signer_snapshot'] as $snapshot) {
                        foreach (['signature_path', 'stamp_path'] as $field) $query->orWhere($snapshot.'->'.$field, $path);
                    }
                })->count();
                $size = 0;
                try {
                    $digest = $sync->describe($source); $size = $digest['size']; $bytes += $size;
                    if ($size < 1 || $size > 20 * 1048576 || !$sync->matches($sync->receipt($scope, $source), $source, $digest)) throw new \RuntimeException('Receipt/size mismatch');
                    $stream = Storage::disk('idrive_documents')->readStream($source['key']);
                    if (!is_resource($stream)) throw new \RuntimeException('Cloud read failed');
                    try {
                        $hash = hash_init('sha256'); $read = hash_update_stream($hash, $stream, $size + 1);
                        if (!feof($stream) || $read !== $size || hash_final($hash) !== $digest['sha256']) throw new \RuntimeException('Cloud mismatch');
                    } finally { fclose($stream); }
                    if ($sync->scope() !== $scope || $sync->describe($source) !== $digest) throw new \RuntimeException('Source changed');
                    $status = 'fresh bytes verified';
                } catch (\Throwable) { ++$failed; $status = 'verification failed; retain'; }
                $rows[] = [$path, $id ?? '-', $owner?->reference_number ?? '-', $state, $references, $size, $status];
            }
            $this->table(['Exact local path', 'Folder request ID', 'Owner reference', 'Owner state', 'Snapshot refs', 'Bytes', 'IDrive'], $rows);
            $this->info('Unmapped images reviewed: '.count($rows).'; local bytes measured: '.$bytes.'; verification failures: '.$failed.'.');
            $this->line('Snapshot refs include approval/workflow-signer mappings in active and soft-deleted requests. Other database fields, filename-only links and external references are not covered.');
            $this->line('Verified cloud bytes do not establish an image is unused. Keep all images until their exact cleanup scope is reviewed.');
            return $failed ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Review incomplete. Keep every image and check schema, local roots, receipts and IDrive configuration.');
            return self::FAILURE;
        }
    }
}
