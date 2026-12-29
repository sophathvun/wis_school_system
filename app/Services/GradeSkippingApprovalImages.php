<?php

namespace App\Services;

use App\Models\StudentSkippingGrade;
use Illuminate\Support\Facades\Storage;

/** Used inside already-authorized approval print/share endpoints. */
class GradeSkippingApprovalImages
{
    public function data(StudentSkippingGrade $record, string $field): ?string
    {
        if (!in_array($field, ['signature_path', 'stamp_path'], true)) return null;
        $path = $record->approval_snapshot[$field] ?? null;
        if (!is_string($path) || !$path) return null;
        $bytes = $this->verifiedCloudBytes($record, $field);
        if ($bytes === null) {
            // Preserve existing historical/local preview paths; settings and signer working copies remain local.
            if (preg_match('/[\\\\\x00-\x1f]/', $path) || str_starts_with($path, '/')
                || in_array('..', explode('/', $path), true) || !Storage::disk('local')->exists($path)) return null;
            $bytes = Storage::disk('local')->get($path);
        }
        $mime = $this->mime($bytes);
        return $mime === null ? null : 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /** Fresh verified IDrive bytes only; never uses the local fallback. */
    public function verifiedCloudBytes(StudentSkippingGrade $record, string $field): ?string
    {
        if (!config('grade_skipping_storage.approval_cloud_serve') || !in_array($field, ['signature_path', 'stamp_path'], true)) return null;
        $path = $record->approval_snapshot[$field] ?? null;
        if (!is_string($path) || !preg_match('~^grade-skipping/approvals/'.preg_quote((string) $record->id, '~').'/[^/\\\\\x00-\x1f]+$~D', $path)
            || in_array(basename($path), ['.', '..'], true)) return null;
        try {
            $sync = app(IdriveUploadSync::class); $scope = $sync->scope(); $key = 'private/'.$path;
            $receipt = $sync->receipt($scope, ['key' => $key]);
            if (!$receipt || $receipt->object_key !== $key || (int) $receipt->size < 1 || (int) $receipt->size > 20 * 1048576
                || !preg_match('/^[a-f0-9]{64}$/D', $receipt->sha256)) return null;
            $stream = Storage::disk('idrive_documents')->readStream($key);
            if (!is_resource($stream)) return null;
            try {
                $bytes = stream_get_contents($stream, (int) $receipt->size + 1);
                if (!is_string($bytes) || !feof($stream) || strlen($bytes) !== (int) $receipt->size
                    || !hash_equals($receipt->sha256, hash('sha256', $bytes))) return null;
            } finally { fclose($stream); }
            if ($sync->scope() !== $scope || $this->mime($bytes) === null) return null;
            return $bytes;
        } catch (\Throwable) {
            return null; // Provider errors and object URLs are never exposed in approval pages.
        }
    }

    private function mime(string $bytes): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        return in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) && @getimagesizefromstring($bytes) !== false ? $mime : null;
    }
}
