<?php

namespace App\Console\Commands;

use App\Models\StudentDocument;
use App\Services\StudentDocumentStorage;
use Illuminate\Console\Command;

class RetryStudentDocumentCleanup extends Command
{
    protected $signature = 'student-documents:retry-cleanup';
    protected $description = 'Retry file removal for already-deleted IDrive student documents';

    public function handle(StudentDocumentStorage $storage): int
    {
        $cleaned = $failed = 0;
        StudentDocument::onlyTrashed()->where('storage_disk', 'idrive_documents')
            ->where('storage_cleanup_pending', true)->chunkById(100, function ($documents) use ($storage, &$cleaned, &$failed) {
                foreach ($documents as $document) {
                    try {
                        $storage->purge($document);
                        $document->storage_cleanup_pending = false;
                        $document->save();
                        $cleaned++;
                    } catch (\Throwable) {
                        $failed++;
                        $this->warn('Storage cleanup remains pending for document #'.$document->id.'.');
                    }
                }
            });
        $this->info("Cleaned: {$cleaned}. Pending: {$failed}.");
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
