<?php

namespace App\Console\Commands;

use App\Services\IdriveStorageStaging;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CopyIdriveStorageFolders extends Command
{
    protected $signature = 'idrive:copy-folders {folder : public or private, relative to storage/app}
        {--path=* : Selected relative file or subfolder; repeat for multiple selections}
        {--copy : Copy missing objects and verify existing copies; default previews only}
        {--json : Return the plan and completed verification totals as JSON}';

    protected $description = 'Copy selected storage files into matching private IDrive public/private folder paths';

    public function handle(IdriveStorageStaging $storage): int
    {
        try {
            $plan = $storage->folderPlan((string) $this->argument('folder'), $this->option('path'));
            if (!$this->option('json')) {
                $this->table(['Source path', 'IDrive object path', 'Bytes'], array_map(
                    fn ($file) => [$file['path'], $file['object_key'], $file['bytes']], $plan['files']));
                $this->info(count($plan['files']).' files; '.$plan['total_bytes'].' bytes.');
            }
            $result = $this->option('copy') ? $storage->copy($plan) : null;
            if ($this->option('json')) {
                $this->line(json_encode(['mode' => $this->option('copy') ? 'copy' : 'preview', 'plan' => $plan,
                    'result' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            } elseif ($result) {
                $this->info("Verified: {$result['copied']} copied, {$result['already_verified']} already present.");
                $this->comment('Objects are private, including those inside public/. Original files and active application links remain unchanged.');
            } else {
                $this->info('Preview only: no cloud requests or application changes. Add --copy after reviewing these paths.');
            }
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            Log::warning('IDrive folder copy stopped.', ['exception_type' => get_class($exception)]);
            $this->error('Folder copy stopped. Check selected paths, permissions, the 250 MiB/1,000-file limit and IDrive connectivity. An existing object with different contents is never overwritten.');
            $this->comment('Original server files and active links are unchanged. Some earlier copies may have completed; retrying verifies existing copies. No remote deletions are performed.');
            return self::FAILURE;
        }
    }
}
