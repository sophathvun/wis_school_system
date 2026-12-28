<?php

namespace App\Http\Controllers;

use App\Services\StorageSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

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
            return response()->json($payload)->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'Storage scan failed. No local files were deleted. '.$exception->getMessage()], 503);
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
        return response($this->sync->chunk($input['path'], (int) $input['index'], $file), 200,
            ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function authorize(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('settings.manage') || $user->hasPermission('database-backups.download')), 403);
    }
}
