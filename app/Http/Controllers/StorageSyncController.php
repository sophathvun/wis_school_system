<?php

namespace App\Http\Controllers;

use App\Services\StorageSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use App\Services\IdriveDocumentBackup;
use App\Services\StudentPhotoCloud;
use Illuminate\Support\Facades\DB;

class StorageSyncController
{
    public function __construct(private readonly StorageSyncService $sync) {}

    public function manifest(Request $request)
    {
        $this->authorize($request);
        $input = $request->validate(['incremental' => 'sometimes|boolean', 'scan_token' => 'sometimes|string|size:48']);
        try {
            if (($input['incremental'] ?? false) || isset($input['scan_token'])) return $this->scanPage($request, $input);
            $manifest = $this->sync->manifest();
            $token = Str::random(48);
            Cache::put('storage-sync:'.$token, ['user' => (string) $request->user()->getAuthIdentifier(), 'manifest' => $manifest], now()->addHours(4));
            $payload = $manifest + ['token' => $token];
            $payload['files'] = (object) $manifest['files'];
            $payload['scopes'] = (object) $manifest['scopes'];
            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $exception) {
            Log::warning('Storage backup scan failed.', ['exception_type' => get_class($exception)]);
            return response()->json(['message' => 'Storage scan failed. Check server file permissions and IDrive access. No local files were deleted.'], 503);
        }
    }

    private function scanPage(Request $request, array $input)
    {
        $user = (string) $request->user()->getAuthIdentifier();
        $photos = app(StudentPhotoCloud::class);
        if (isset($input['scan_token'])) {
            $scanToken = $input['scan_token'];
            $state = Cache::get('storage-scan:'.$scanToken);
            abort_unless(is_array($state) && $state['user'] === $user, 409, 'Scan expired. Restart sync.');
            abort_unless($state['manifest']['source'] === $this->sync->source()
                && $state['manifest']['scopes'] === app(IdriveDocumentBackup::class)->scopes(), 409, 'Storage configuration changed. Restart sync.');
            $page = $photos->files($state['after_id'], 100, $state['upper_id'], metadataOnly: true);
            foreach ($page as $path => $file) {
                $existing = $state['manifest']['files'][$path] ?? null;
                if ($existing && (isset($existing['cloud_photo_id']) || $existing['size'] !== $file['size'] || $existing['chunks'] !== $file['chunks'])) {
                    throw new \RuntimeException('Server and cloud photo destinations conflict.');
                }
                $state['manifest']['files'][$path] = $file;
                $state['after_id'] = max($state['after_id'], (int) $file['cloud_photo_id']);
                $state['verified']++;
            }
            $complete = count($page) < 100 || $state['after_id'] >= $state['upper_id'];
        } else {
            // Hash local files and verify the small document collection first.
            // Page photo metadata; downloaded chunks remain cloud/hash verified.
            $manifest = $this->sync->manifest(false);
            $enabled = (bool) $photos->scope();
            $upper = $enabled ? (int) DB::table('student_photo_cloud_copies')->max('id') : 0;
            $scanToken = Str::random(48);
            $state = ['user' => $user, 'manifest' => $manifest, 'after_id' => 0, 'upper_id' => $upper,
                'verified' => 0, 'total' => $enabled ? DB::table('student_photo_cloud_copies')->where('id', '<=', $upper)->count() : 0];
            $complete = $upper === 0;
        }
        if (!$complete) {
            Cache::put('storage-scan:'.$scanToken, $state, now()->addHours(4));
            return response()->json(['scanning' => true, 'scan_token' => $scanToken,
                'verified' => $state['verified'], 'total' => $state['total']])->header('Cache-Control', 'private, no-store');
        }
        $manifest = $state['manifest'];
        ksort($manifest['files']);
        $manifest['fingerprint'] = hash('sha256', json_encode($manifest['files'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $token = Str::random(48);
        Cache::put('storage-sync:'.$token, ['user' => $user, 'manifest' => $manifest], now()->addHours(4));
        Cache::forget('storage-scan:'.$scanToken);
        $payload = $manifest + ['token' => $token];
        $payload['files'] = (object) $manifest['files'];
        $payload['scopes'] = (object) $manifest['scopes'];
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }

    public function chunk(Request $request)
    {
        $this->authorize($request);
        $input = $request->validate(['token' => 'required|string|size:48', 'path' => 'required|string|max:4096', 'index' => 'required|integer|min:0']);
        $snapshot = Cache::get('storage-sync:'.$input['token']);
        abort_unless($snapshot && $snapshot['user'] === (string) $request->user()->getAuthIdentifier()
            && $snapshot['manifest']['source'] === $this->sync->source(), 409, 'Sync session expired. Start sync again.');
        $file = $snapshot['manifest']['files'][$input['path']] ?? null;
        abort_unless($file, 404);
        try {
            if (isset($file['cloud_document_id']) || isset($file['cloud_photo_id'])) {
                $scope = $snapshot['manifest']['scopes'];
                abort_unless((array) $scope === app(IdriveDocumentBackup::class)->scopes(), 409, 'Cloud backup configuration changed. Restart sync.');
            }
            return response($this->sync->chunk($input['path'], (int) $input['index'], $file), 200,
                ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::warning('Storage backup download failed.', ['exception_type' => get_class($exception)]);
            return response()->json(['message' => 'A backup file could not be read. No local files were deleted. Please retry.'], 503);
        }
    }

    private function authorize(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('settings.manage') || $user->hasPermission('database-backups.download')), 403);
    }
}
