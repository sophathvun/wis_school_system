<?php

namespace App\Http\Controllers;

use App\Services\StorageSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use App\Services\IdriveDocumentBackup;

class StorageSyncController
{
    public function __construct(private readonly StorageSyncService $sync) {}

    public function manifest(Request $request)
    {
        $this->authorize($request);
        try {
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
