<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackupService;
use App\Services\StorageCleanupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StorageCleanupController
{
    public function __construct(private readonly StorageCleanupService $cleanup) {}

    public function review(Request $request)
    {
        $this->authorize($request);
        $review = $this->cleanup->review();
        $token = Str::random(48);
        Cache::put('storage-cleanup:'.$token, ['user' => (string) $request->user()->getAuthIdentifier(), 'review' => $review], now()->addMinutes(15));
        return response()->json(['token' => $token, 'groups' => $this->cleanup->summary($review)])->header('Cache-Control', 'private, no-store');
    }

    public function clean(Request $request)
    {
        $this->authorize($request);
        $input = $request->validate(['token' => 'required|string|size:48', 'groups' => 'required|array|min:1|max:100', 'groups.*' => 'required|string|distinct|max:200', 'confirmed' => 'required|accepted']);
        $lock = Cache::lock('storage-cleanup:running', 600);
        abort_unless($lock->get(), 409, 'Storage cleanup is already running.');
        try {
            $key = 'storage-cleanup:'.$input['token'];
            $snapshot = Cache::get($key);
            abort_unless($snapshot && $snapshot['user'] === (string) $request->user()->getAuthIdentifier(), 409, 'Cleanup review expired. Review storage again.');
            Cache::forget($key);
            $result = $this->cleanup->clean($snapshot['review'], $input['groups']);
            app(DatabaseBackupService::class)->clearStorageUsageCache();
            Log::info('Storage cleanup completed', ['user_id' => $request->user()->getAuthIdentifier(), 'groups' => $input['groups']] + $result);
            return response()->json($result)->header('Cache-Control', 'private, no-store');
        } finally { $lock->release(); }
    }

    private function authorize(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('settings.manage')), 403);
    }
}
