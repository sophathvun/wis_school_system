<?php

namespace App\Console\Commands;

use App\Models\G9ExamCertificateFile;
use App\Services\{G9ExamDocumentReader, G12CertificateImage};
use Illuminate\Console\Command;

class CheckG9DocumentCloudReaders extends Command
{
    protected $signature = 'g9-exams:check-cloud-readers {--limit=3 : Document records to sample, 1..5}';
    protected $description = 'Read-only G9 deployment sample: require IDrive delivery for originals, thumbnails and JPG conversion';

    public function handle(G9ExamDocumentReader $reader): int
    {
        $limit = (string) $this->option('limit');
        if (!ctype_digit($limit) || strlen($limit) !== 1 || (int) $limit < 1 || (int) $limit > 5) {
            $this->error('Use --limit=1..5.'); return self::FAILURE;
        }
        $this->line('READ-ONLY deployment sample. No uploads, deletions or database changes.');
        if (!config('g9_exam_storage.cloud_serve')) {
            $this->error('Cloud serving is disabled. Check G9_EXAM_DOCUMENT_CLOUD_SERVE and clear config cache.');
            return self::FAILURE;
        }
        try {
            $files = G9ExamCertificateFile::orderBy('id')->limit((int) $limit)->get();
            if ($files->isEmpty()) { $this->error('No G9 documents to sample.'); return self::FAILURE; }
            $rows = []; $failed = 0;
            foreach ($files as $file) {
                $stage = 'original';
                try {
                    $master = $reader->read($file);
                    if ($master['source'] !== 'idrive') throw new \RuntimeException;
                    if ($file->thumbnail_path) {
                        $stage = 'thumbnail';
                        if ($reader->read($file, true)['source'] !== 'idrive') throw new \RuntimeException;
                    }
                    if (str_starts_with((string) $file->mime, 'image/')) {
                        $stage = 'JPG conversion';
                        $jpeg = app(G12CertificateImage::class)->jpeg($master['bytes'], 100);
                        if (substr($jpeg, 0, 2) !== "\xff\xd8") throw new \RuntimeException;
                    }
                    $status = 'PASS: IDrive original'.($file->thumbnail_path ? ', thumbnail' : '').(str_starts_with((string) $file->mime, 'image/') ? ', JPG conversion' : '');
                } catch (\Throwable) {
                    ++$failed; $status = 'FAIL: '.$stage.'; unavailable, unverified or local fallback';
                }
                $rows[] = [$file->id, $status];
            }
            $this->table(['File ID', 'Result'], $rows);
            $this->info('Records sampled: '.$files->count().'; passed: '.($files->count() - $failed).'; failures: '.$failed.'.');
            $this->line('This sample does not approve cleanup. Keep all remaining local files; new uploads still require verified syncing.');
            return $failed ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Check incomplete. Verify deployment, database and IDrive configuration. Keep local files.');
            return self::FAILURE;
        }
    }
}
