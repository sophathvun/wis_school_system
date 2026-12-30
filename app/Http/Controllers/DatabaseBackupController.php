<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DatabaseBackupController
{
    public function __construct(private readonly DatabaseBackupService $backups) {}

    public function index(Request $request)
    {
        $this->authorize($request, 'database-backups.view');
        $this->backups->normalizeMisplacedBackups();
        $disk = Storage::disk('local');
        $files = collect($disk->files('backups'))
            ->filter(fn ($path) => preg_match('/\.(sql|zip)$/', $path))
            ->map(fn ($path) => ['path' => $path, 'filename' => basename($path), 'size' => $disk->size($path), 'modified' => $disk->lastModified($path)])
            ->sortByDesc('modified')->values();
        $storageUsage = $this->backups->storageOverview();
        $storageUsage['backup_bytes'] = (int) $files->sum('size');
        $storageUsage['backup_files'] = $files->count();
        return view('database-backups', ['backups' => $files, 'storageUsage' => $storageUsage,
            'idriveStorage' => app(\App\Services\IdriveStorageUsage::class)->overview()]);
    }

    public function storageUsage(Request $request)
    {
        $this->authorize($request, 'database-backups.view');
        $this->backups->clearStorageUsageCache();
        return response()->json($this->backups->storageUsage())->header('Cache-Control', 'private, no-store');
    }

    public function idriveStorageUsage(Request $request)
    {
        $this->authorize($request, 'database-backups.view');
        $data = $request->validate(['scan' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{40}$/D']]);
        try {
            $usage = app(\App\Services\IdriveStorageUsage::class)->page((int) $request->user()->getAuthIdentifier(), $data['scan'] ?? null);
            return response()->json($usage)->header('Cache-Control', 'private, no-store');
        } catch (\InvalidArgumentException) {
            return response()->json(['message' => 'Calculation expired, is busy, or storage changed. Start again.'], 409)->header('Cache-Control', 'private, no-store');
        } catch (\Throwable) {
            return response()->json(['message' => 'Unable to calculate IDrive usage. Check cloud configuration and bucket-listing permissions, then try again.'], 503)->header('Cache-Control', 'private, no-store');
        }
    }

    public function create(Request $request)
    {
        $this->authorize($request, 'database-backups.create');
        try {
            $backup = $this->backups->create();
            return back()->with('success', "Backup created successfully: {$backup['filename']}");
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withErrors(['backup' => 'Backup failed: '.$exception->getMessage()]);
        }
    }

    public function download(Request $request, string $filename)
    {
        $this->authorize($request, 'database-backups.download');
        abort_unless(basename($filename) === $filename && preg_match('/^[A-Za-z0-9_.-]+\.(sql|zip)$/', $filename), 404);
        $path = 'backups/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);
        $request->validate(['format'=>'nullable|in:sql,zip']);
        if (str_ends_with($filename, '.zip')) {
            if ($request->input('format') !== 'sql') {
                return Storage::disk('local')->download($path, $filename, ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store']);
            }
            abort_unless(class_exists(\ZipArchive::class), 503, 'SQL downloads require the PHP ZIP extension.');
            $zip = new \ZipArchive;
            abort_unless($zip->open(Storage::disk('local')->path($path), \ZipArchive::CHECKCONS) === true, 422, 'Unable to read the backup archive.');
            $sqlName = pathinfo($filename, PATHINFO_FILENAME).'.sql';
            if ($zip->numFiles !== 1 || $zip->getNameIndex(0) !== $sqlName || ($stream = $zip->getStream($sqlName)) === false) {
                $zip->close();
                abort(422, 'This backup does not contain the expected SQL file.');
            }
            return response()->streamDownload(function () use ($zip, $stream) {
                try { fpassthru($stream); } finally { fclose($stream); $zip->close(); }
            }, $sqlName, ['Content-Type' => 'application/sql', 'Cache-Control' => 'private, no-store']);
        }
        if($request->input('format')==='zip'){
            try{
                $archive=$this->backups->zip(Storage::disk('local')->path($path));
            }catch(\Throwable $exception){
                report($exception);
                return back()->withErrors(['backup'=>'ZIP download failed: '.$exception->getMessage()]);
            }
            return response()->streamDownload(function()use($archive){
                try{
                    $stream=fopen($archive,'rb');
                    if($stream===false)throw new \RuntimeException('Unable to read the ZIP download.');
                    try{fpassthru($stream);}finally{fclose($stream);}
                }finally{
                    if(is_file($archive))unlink($archive);
                }
            },pathinfo($filename,PATHINFO_FILENAME).'.zip',['Content-Type'=>'application/zip','Cache-Control'=>'private, no-store']);
        }
        return Storage::disk('local')->download($path, $filename, ['Content-Type' => 'application/sql']);
    }

    public function delete(Request $request, string $filename)
    {
        $this->authorize($request, 'database-backups.delete');
        abort_unless(basename($filename) === $filename && preg_match('/^[A-Za-z0-9_.-]+\.(sql|zip)$/', $filename), 404);
        $path = 'backups/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);
        Storage::disk('local')->delete($path);
        $this->backups->clearStorageUsageCache();
        return back()->with('success', 'Backup deleted successfully.');
    }

    private function authorize(Request $request, string $permission): void
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('settings.manage') || $user->hasPermission($permission)), 403);
    }
}

