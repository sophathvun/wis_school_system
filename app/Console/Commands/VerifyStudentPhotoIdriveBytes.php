<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentPhotoCloud;
use App\Services\StudentPhotoPaths;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VerifyStudentPhotoIdriveBytes extends Command
{
    protected $signature = 'student-photos:verify-idrive {--limit=25 : Records per batch, 1..100} {--after-id=0 : Resume after this internal student record ID} {--through-id= : Keep the upper record ID printed by the first batch} {--remaining : Continue sequential batches, stopping after a batch with any issue} {--pause=3 : Seconds between automatic batches, 0..30}';
    protected $description = 'Read-only fresh comparison of current local student photos and IDrive bytes in small batches';

    public function handle(StudentPhotoCloud $cloud): int
    {
        foreach (['limit', 'after-id', 'through-id', 'pause'] as $name) {
            $value = $this->option($name);
            if ($name === 'through-id' && $value === null) continue;
            if (!ctype_digit((string) $value) || strlen((string) $value) > 18) {
                $this->error('Use nonnegative integer record IDs and --limit=1..100.');
                return self::FAILURE;
            }
        }
        $limit = (int) $this->option('limit');
        if ($limit < 1 || $limit > 100) { $this->error('Use --limit=1..100.'); return self::FAILURE; }
        $pause = (int) $this->option('pause');
        if ($pause > 30) { $this->error('Use --pause=0..30.'); return self::FAILURE; }
        foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $setting) {
            if (blank(config('filesystems.disks.idrive_documents.'.$setting))) {
                $this->error('IDrive configuration incomplete. No files changed.');
                return self::FAILURE;
            }
        }
        $this->line('READ-ONLY: downloads IDrive photos and compares SHA-256 and size. No uploads, deletions, database writes or fallback to local delivery.');
        try {
            $base = Student::whereNotNull('photo_path')->where('photo_path', '!=', '');
            $upper = $this->option('through-id') === null ? (int) (clone $base)->max('id') : (int) $this->option('through-id');
            $after = (int) $this->option('after-id');
            if ($after > $upper) { $this->error('after-id must not exceed through-id.'); return self::FAILURE; }
            $startedAfter = $after;
            $totalChecked = $totalFailed = 0;
            $automatic = (bool) $this->option('remaining');
            do {
            $batch = (clone $base)->where('id', '>', $after)->where('id', '<=', $upper)->orderBy('id')->limit($limit)->get(['id', 'student_id', 'photo_path']);
            $this->line('Upper record ID: '.$upper.'; after record ID: '.$after.'.');
            $failed = 0; $rows = []; $last = $after;
            foreach ($batch as $student) {
                $last = (int) $student->id;
                $stage = 'Local photo unreadable or unsupported';
                try {
                    $review = $cloud->review($student);
                    $stage = 'Current photo mapping missing or invalid';
                    $mapping = DB::table('student_photo_cloud_copies')
                        ->where('source_path_hash', hash('sha256', $review['path']))
                        ->where('source_path', $review['path'])->where('sha256', $review['sha256'])->first();
                    if (!$mapping || !StudentPhotoPaths::validKey($mapping)
                        || (int) $mapping->size !== $review['size'] || $mapping->mime_type !== $review['mime_type']) throw new \RuntimeException;
                    $stage = 'IDrive object missing or unreadable';
                    $stream = Storage::disk('idrive_documents')->readStream($mapping->object_key);
                    if (!is_resource($stream)) throw new \RuntimeException;
                    try {
                        $hash = hash_init('sha256');
                        $bytes = hash_update_stream($hash, $stream, $review['size'] + 1);
                        $stage = 'IDrive contents differ or download incomplete';
                        if (!feof($stream) || $bytes !== $review['size'] || !hash_equals($review['sha256'], hash_final($hash))) throw new \RuntimeException;
                    } finally { fclose($stream); }
                    $stage = 'Photo or mapping changed during verification; retry';
                    $current = Student::find($student->id);
                    $currentMapping = DB::table('student_photo_cloud_copies')->where('id', $mapping->id)->first();
                    if (!$current || $cloud->review($current) !== $review || !$currentMapping
                        || $currentMapping->object_key !== $mapping->object_key || $currentMapping->sha256 !== $mapping->sha256) throw new \RuntimeException;
                    $status = 'VERIFIED: IDrive bytes match';
                } catch (\Throwable) { $failed++; $status = $stage.'; retain local file'; }
                $rows[] = [$student->id, $student->student_id, $status];
            }
            $this->table(['Record ID', 'Student ID', 'Fresh verification'], $rows);
            $this->info('Checked: '.$batch->count().'; verified: '.($batch->count() - $failed).'; issues: '.$failed.'.');
            $totalChecked += $batch->count();
            $totalFailed += $failed;
            $more = (clone $base)->where('id', '>', $last)->where('id', '<=', $upper)->exists();
            if ($failed && $automatic) {
                $this->error('Automatic verification stopped. Review the issues; do not delete local copies.');
                $this->line('Retry this batch: sudo -u www-data /usr/bin/php artisan student-photos:verify-idrive --limit='.$limit.' --after-id='.$after.' --through-id='.$upper);
            } elseif ($more) $this->line('Next batch: sudo -u www-data /usr/bin/php artisan student-photos:verify-idrive --limit='.$limit.' --after-id='.$last.' --through-id='.$upper);
            else $this->line('End of selected record range. This batch alone does not establish that previous batches passed.');
            if (!$automatic || !$more || $failed) break;
            $after = $last;
            if ($pause) sleep($pause);
            } while (true);
            if ($automatic) $this->info('Automatic run: checked '.$totalChecked.'; verified '.($totalChecked - $totalFailed).'; issues '.$totalFailed.'; started after ID '.$startedAfter.'; last checked ID '.$last.'; upper ID '.$upper.'.');
            $this->line('Coverage: current WIS student photo records checked in this run only; excludes GEP photos, historical files and other documents. Keep local copies.');
            return $totalFailed ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Audit could not complete. Check database, storage configuration and access. No files changed.');
            return self::FAILURE;
        }
    }
}
