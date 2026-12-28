<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class IdriveTestController
{
    public function index(Request $request)
    {
        $this->authorize($request);
        return view('idrive-test', ['configured' => $this->configured(),
            'adapterInstalled' => class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class),
            'bucket' => config('filesystems.disks.idrive_test.bucket'),
            'region' => config('filesystems.disks.idrive_test.region'),
            'files' => $this->files($request)]);
    }

    public function probe(Request $request)
    {
        $this->authorize($request);
        $this->requireConfigured();
        $key = $this->prefix($request).'probe-'.Str::uuid().'.txt';
        $disk = Storage::disk('idrive_test');
        $bytes = 'WIS IDrive connection test '.Str::random(40);
        $started = microtime(true);
        try {
            if (!$disk->put($key, $bytes, ['visibility' => 'private', 'ContentType' => 'text/plain'])) throw new \RuntimeException('Write failed');
            if (!hash_equals(hash('sha256', $bytes), hash('sha256', $disk->get($key)))) throw new \RuntimeException('Read verification failed');
            if (!$disk->delete($key) || $disk->exists($key)) throw new \RuntimeException('Delete verification failed');
            return response()->json(['message' => 'Connection passed: private write, read verification and deletion.', 'elapsed_ms' => round((microtime(true) - $started) * 1000)]);
        } catch (\Throwable) {
            try {$disk->delete($key);} catch (\Throwable) {}
            return $this->failure();
        }
    }

    public function upload(Request $request)
    {
        $this->authorize($request);
        $this->requireConfigured();
        $request->validate(['file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240']);
        $files = $this->files($request);
        abort_if(count($files) >= 5, 422, 'Remove a test file before uploading another (maximum 5).');
        $file = $request->file('file');
        $id = (string) Str::uuid();
        $extension = $file->guessExtension();
        $key = $this->prefix($request).$id.'.'.$extension;
        $start = microtime(true);
        try {
            $disk = Storage::disk('idrive_test');
            $stream = fopen($file->getRealPath(), 'rb');
            try {
                if (!$disk->put($key, $stream, ['visibility' => 'private', 'ContentType' => $file->getMimeType()])) throw new \RuntimeException('Write failed');
            } finally { if (is_resource($stream)) fclose($stream); }
            if (!hash_equals(hash_file('sha256', $file->getRealPath()), hash('sha256', $disk->get($key)))) throw new \RuntimeException('Content verification failed');
            $files[$id] = ['id' => $id, 'key' => $key, 'name' => Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 150, ''), 'mime' => $file->getMimeType(), 'size' => $file->getSize()];
            Cache::put($this->cacheKey($request), $files, now()->addDays(30));
            return response()->json(['message' => 'Test file uploaded privately and verified.', 'elapsed_ms' => round((microtime(true) - $start) * 1000)]);
        } catch (\Throwable) {
            try {Storage::disk('idrive_test')->delete($key);} catch (\Throwable) {}
            return $this->failure();
        }
    }

    public function download(Request $request, string $id)
    {
        $this->authorize($request);
        $this->requireConfigured();
        $file = $this->files($request)[$id] ?? null;
        abort_unless($file && str_starts_with($file['key'], $this->prefix($request)), 404);
        try {
            $bytes = Storage::disk('idrive_test')->get($file['key']);
            $name = preg_replace('/[^A-Za-z0-9_.-]/', '_', $file['name']) ?: 'test-file';
            return response($bytes, 200, ['Content-Type' => $file['mime'],
                'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"',
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'", 'Referrer-Policy' => 'no-referrer']);
        } catch (\Throwable) {return $this->failure();}
    }

    public function delete(Request $request, string $id)
    {
        $this->authorize($request);
        $this->requireConfigured();
        $files = $this->files($request);
        $file = $files[$id] ?? null;
        abort_unless($file && str_starts_with($file['key'], $this->prefix($request)), 404);
        try {
            $disk = Storage::disk('idrive_test');
            if (!$disk->delete($file['key']) || $disk->exists($file['key'])) throw new \RuntimeException('Delete failed');
            unset($files[$id]);
            Cache::put($this->cacheKey($request), $files, now()->addDays(30));
            return response()->json(['message' => 'Test file deleted from IDrive.']);
        } catch (\Throwable) {return $this->failure();}
    }

    private function configured(): bool
    {
        foreach (['key', 'secret', 'bucket', 'region', 'endpoint'] as $key) if (blank(config('filesystems.disks.idrive_test.'.$key))) return false;
        return true;
    }
    private function requireConfigured(): void {abort_unless($this->configured(), 422, 'IDrive credentials are missing. Update the server .env and refresh the configuration cache.');}
    private function prefix(Request $request): string {return 'wis-sis-connection-tests/'.$request->user()->getAuthIdentifier().'/';}
    private function cacheKey(Request $request): string {return 'idrive-test:'.hash('sha256', config('filesystems.disks.idrive_test.endpoint').'|'.config('filesystems.disks.idrive_test.bucket').'|'.$request->user()->getAuthIdentifier());}
    private function files(Request $request): array {return Cache::get($this->cacheKey($request), []);}
    private function failure() {return response()->json(['message' => 'IDrive request failed. Check the installed S3 adapter, credentials, endpoint and bucket permissions. Existing system uploads were not changed. Test objects may need manual removal from wis-sis-connection-tests in IDrive if cleanup could not connect.'], 502);}
    private function authorize(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('settings.manage')), 403);
    }
}
