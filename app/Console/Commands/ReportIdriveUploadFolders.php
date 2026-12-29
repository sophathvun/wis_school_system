<?php

namespace App\Console\Commands;

use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReportIdriveUploadFolders extends Command
{
    protected $signature = 'idrive:upload-folder-usage {--top=20 : Largest retained upload folders to display, 1..100}';
    protected $description = 'Read-only folder size inventory for planning the next cloud-only module; never deletes files';

    public function handle(IdriveUploadSync $sync): int
    {
        $top = (string) $this->option('top');
        if (!ctype_digit($top) || strlen($top) > 3 || (int) $top < 1 || (int) $top > 100) {
            $this->error('Use --top=1..100.'); return self::FAILURE;
        }
        $folders = []; $seen = 0;
        try {
            $scope = $sync->scope();
            $receipts = DB::table('idrive_upload_receipts')->where('scope', $scope)->get(['path_hash', 'object_key', 'size'])->keyBy('path_hash');
            foreach ($sync->files() as $file) {
                clearstatcache(true, $file['absolute']);
                $size = filesize($file['absolute']);
                if ($size === false) throw new \RuntimeException('Cannot measure upload.');
                $parts = explode('/', $file['key']);
                $folder = count($parts) > 2 ? $parts[0].'/'.$parts[1] : $parts[0].'/(root files)';
                $folders[$folder] ??= ['files' => 0, 'bytes' => 0, 'receipts' => 0, 'pending' => 0];
                $folders[$folder]['files']++;
                $folders[$folder]['bytes'] += $size;
                $receipt = $receipts->get(hash('sha256', $file['key']));
                if ($receipt && $receipt->object_key === $file['key'] && (int) $receipt->size === $size) $folders[$folder]['receipts']++;
                else $folders[$folder]['pending']++;
                if (++$seen % 5000 === 0) $this->line('Measured '.$seen.' retained files...');
            }
        } catch (\Throwable) {
            $this->error('Folder inventory incomplete. Check upload roots, permissions, links, receipts migration and cloud configuration. No changes made.');
            return self::FAILURE;
        }
        uasort($folders, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);
        $rows = [];
        foreach (array_slice($folders, 0, (int) $top, true) as $name => $folder) {
            $rows[] = [$name, $folder['files'], number_format($folder['bytes'] / 1048576, 2), $folder['receipts'], $folder['pending']];
        }
        $this->table(['Retained folder', 'Files', 'Local MiB', 'Receipt + same size', 'Missing receipt/size differs'], $rows);
        $this->info('Retained files measured: '.$seen.'; total MiB: '.number_format(array_sum(array_column($folders, 'bytes')) / 1048576, 2).'.');
        $this->line('READ-ONLY. Receipt/size matches are not fresh hash or cloud checks, and do not mean safe to delete.');
        $this->line('Runtime exclusions, quarantine outside storage/app and other server files are not included. Next module requires reader/editor/report review and fresh verification.');
        return self::SUCCESS;
    }
}
