<?php

namespace App\Console\Commands;

use App\Services\IdriveStorageStaging;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class StageIdriveStorage extends Command
{
    protected $signature = 'idrive:stage-storage {disk : Existing public or local source disk}
        {--path=* : Relative file or folder; repeat for multiple selections}
        {--copy : Copy and verify the selected files; default is a read-only preview}
        {--json : Emit the preview or successful verification report as JSON}';

    protected $description = 'Preview or copy a small upload batch privately to IDrive, retaining all originals';

    public function handle(IdriveStorageStaging $staging): int
    {
        try {
            $plan = $staging->plan((string) $this->argument('disk'), $this->option('path'));
            $result = null;
            if (!$this->option('json')) {
                $this->table(['Source path', 'Bytes', 'SHA-256'], array_map(
                    fn ($file) => [$file['path'], $file['bytes'], $file['sha256']], $plan['files']));
                $this->info(count($plan['files']).' file(s), '.$plan['total_bytes'].' bytes selected.');
            }
            if ($this->option('copy')) {
                $result = $staging->copy($plan);
                if (!$this->option('json')) $this->info("Verified: {$result['copied']} copied, {$result['already_verified']} already staged.");
            }
            if ($this->option('json')) {
                $this->line(json_encode(['mode' => $this->option('copy') ? 'copy' : 'preview',
                    'plan' => $plan, 'result' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            } else {
                $this->info('Original files and application storage settings are unchanged.');
                if (!$this->option('copy')) $this->comment('Preview only. No IDrive requests were made. Add --copy to stage this selection.');
            }
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            // Provider exceptions can contain signed URLs. Never echo or log their text.
            Log::warning('IDrive staging stopped.', ['exception_type' => get_class($exception)]);
            $this->error('Staging stopped. Check selected paths, the 250 MiB/1,000-file limit, permissions and IDrive connectivity. Originals remain unchanged.');
            $this->comment('Some objects may already be staged. Retry the same selection to verify and resume; no staged objects are automatically deleted.');
            return self::FAILURE;
        }
    }
}
