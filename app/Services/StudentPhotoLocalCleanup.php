<?php

namespace App\Services;

use App\Console\Commands\ReviewStudentPhotoCleanup;
use App\Models\Student;
use Illuminate\Support\Facades\{DB, File, Storage};
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use ZipArchive;

/** Bounded, independently backed cleanup. Recovery ZIPs and historical photos stay. */
class StudentPhotoLocalCleanup
{
    public function root(): string { return storage_path('idrive-student-photo-local-cleanup'); }

    public function remove(array $options, string $fingerprint, int $count, int $bytes, callable $progress): string
    {
        return $this->locked(fn () => $this->removeBatch($options, $fingerprint, $count, $bytes, $progress));
    }

    private function removeBatch(array $options, string $fingerprint, int $count, int $bytes, callable $progress): string
    {
            $review = app(ReviewStudentPhotoCleanup::class);
            $review->setLaravel(app());
            $output = new BufferedOutput();
            if ($review->run(new ArrayInput($options), $output) !== 0 || !$review->reviewedPlan) throw new RuntimeException('Fresh batch review failed. Run the read-only review again.');
            $plan = $review->reviewedPlan;
            if (!hash_equals($fingerprint, $plan['fingerprint']) || count($plan['photos']) !== $count
                || array_sum(array_column($plan['photos'], 'size')) !== $bytes || $count < 1 || $count > 25) throw new RuntimeException('Exact reviewed fingerprint, count and byte total must match; maximum 25 photos.');
            $run = (string) Str::uuid(); $directory = $this->root().'/'.$run;
            if (!mkdir($directory, 0700)) throw new RuntimeException('Cannot create cleanup journal.');
            $state = ['version' => 1, 'type' => 'student-photo-local-cleanup', 'plan' => $plan, 'removed' => [], 'pending' => null, 'status' => 'planned'];
            $this->save($directory, $state);
            $progress('Recovery journal: '.$directory);
            try {
                foreach ($plan['photos'] as $entry) {
                    DB::transaction(function () use ($entry, $plan, $review, &$state, $directory) {
                        $student = Student::whereKey($entry['id'])->lockForUpdate()->firstOrFail();
                        if ($student->student_id !== $entry['student_id'] || $student->photo_path !== $entry['photo_path']
                            || DB::table('tb_student')->where('photo_path', $entry['photo_path'])->count() !== 1
                            || isset($review->historyPaths($entry['photo_path'])[$entry['photo_path']]) || app(IdriveUploadSync::class)->scope() !== $plan['scope']) throw new RuntimeException('Photo identity, history or scope changed.');
                        $cloud = app(StudentPhotoCloud::class);
                        $this->checkBytes($cloud->review($student), $entry);
                        $this->checkResponse($cloud->image($student), $entry);
                        $path = $this->path($entry['photo_path']);
                        $this->checkFile($path, $entry);
                        $state['pending'] = $entry['id']; $this->save($directory, $state);
                        if (!unlink($path)) throw new RuntimeException('Local removal failed.');
                        clearstatcache(true, $path);
                        if (file_exists($path) || is_link($path)) throw new RuntimeException('Local path reappeared; review concurrent edits.');
                        $this->checkResponse($cloud->image($student->fresh()), $entry);
                        $state['removed'][] = $entry['id']; $state['pending'] = null;
                        $this->save($directory, $state);
                    });
                    $progress('Removed reviewed local photo for record '.$entry['id'].'.');
                }
                $state['status'] = 'completed'; $this->save($directory, $state);
                return $run;
            } catch (\Throwable) {
                throw new RuntimeException('Cleanup stopped. Keep the ZIP and journal. Restore this run before continuing: '.$run);
            }
    }

    public function removeRemaining(array $options, string $fingerprint, int $count, int $bytes, int $pause, callable $progress): string
    {
        return $this->locked(function () use ($options, $fingerprint, $count, $bytes, $pause, $progress) {
            if ($pause < 0 || $pause > 30 || $count < 1 || $count > 20000 || (int) ($options['--limit'] ?? 25) !== 25) throw new RuntimeException('Use 25-photo batches, --pause=0..30 and a complete remaining-range review.');
            $review = app(ReviewStudentPhotoCleanup::class); $review->setLaravel(app());
            $review->progress = \Closure::fromCallable($progress);
            $progress('Rechecking the complete approved remaining range. No photos removed during this full review.');
            try {
                $result = $review->run(new ArrayInput($options + ['--all' => true, '--pause' => $pause]), new BufferedOutput());
            } finally { $review->progress = null; }
            $plan = $review->reviewedPlan;
            if ($result !== 0 || !$plan) throw new RuntimeException('Full remaining-range recheck failed. No bulk removal started.');
            if (!hash_equals($fingerprint, $plan['fingerprint']) || count($plan['photos']) !== $count
                || array_sum(array_column($plan['photos'], 'size')) !== $bytes) throw new RuntimeException('Complete remaining-range fingerprint, count or bytes differ. Review again.');
            $run = 'bulk-'.Str::uuid(); $directory = $this->root().'/'.$run;
            if (!mkdir($directory, 0700)) throw new RuntimeException('Cannot create bulk journal.');
            $state = ['version' => 1, 'type' => 'student-photo-bulk-cleanup', 'plan' => $plan, 'batches' => [], 'status' => 'planned'];
            $this->save($directory, $state); $progress('Bulk journal: '.$directory);
            $cursor = (int) $options['--after-id']; $removed = 0;
            try {
                foreach (array_chunk($plan['photos'], 25) as $entries) {
                    $approved = ['backup_sha256' => $plan['backup_sha256'], 'scope' => $plan['scope'], 'database' => $plan['database'], 'photos' => $entries];
                    $batchFingerprint = hash('sha256', json_encode($approved, JSON_THROW_ON_ERROR));
                    $batchOptions = array_replace($options, ['--after-id' => $cursor, '--limit' => count($entries)]);
                    // The ordinary batch path rechecks this exact subset against
                    // the ZIP, live history and fresh IDrive before any unlink.
                    $batchRun = $this->removeBatch($batchOptions, $batchFingerprint, count($entries), array_sum(array_column($entries, 'size')), $progress);
                    $cursor = (int) end($entries)['id']; $removed += count($entries);
                    $state['batches'][] = ['run' => $batchRun, 'through_id' => $cursor, 'count' => count($entries)];
                    $this->save($directory, $state);
                    $progress('Batch complete through ID '.$cursor.'; total removed this run: '.$removed.'. Restore this batch: sudo -u www-data /usr/bin/php artisan student-photos:cleanup-reviewed-local --restore='.$batchRun);
                    if ($removed < $count && $pause > 0) sleep($pause);
                }
                $state['status'] = 'completed'; $this->save($directory, $state);
                $progress('Removed '.$removed.' approved current local photos; '.$bytes.' bytes. History and shared photos retained.');
                return $run;
            } catch (\Throwable $e) {
                $state['status'] = 'stopped'; $state['last_completed_id'] = $cursor;
                try { $this->save($directory, $state); } catch (\Throwable) { /* Preserve earlier durable journals. */ }
                $detail = $e instanceof RuntimeException && $e->getFile() === __FILE__ ? $e->getMessage() : 'Check the most recent batch recovery journal.';
                throw new RuntimeException('Automatic cleanup stopped; bulk journal '.$run.'. '.$detail);
            }
        });
    }

    public function restore(string $run): void
    {
        $this->locked(function () use ($run) {
            if (!Str::isUuid($run)) throw new RuntimeException('Invalid recovery run.');
            $directory = $this->root().'/'.$run; $manifest = $directory.'/manifest.json';
            if (is_link($directory) || !is_dir($directory) || is_link($manifest) || !is_file($manifest) || filesize($manifest) > 1048576) throw new RuntimeException('Invalid cleanup journal.');
            $state = json_decode(file_get_contents($manifest), true, 64, JSON_THROW_ON_ERROR);
            if (($state['version'] ?? null) !== 1 || ($state['type'] ?? '') !== 'student-photo-local-cleanup') throw new RuntimeException('Invalid recovery state.');
            $plan = $state['plan'];
            $approved = array_intersect_key($plan, array_flip(['backup_sha256', 'scope', 'database', 'photos']));
            if (hash('sha256', json_encode($approved, JSON_THROW_ON_ERROR)) !== $plan['fingerprint']
                || $plan['database'] !== hash('sha256', DB::connection()->getDatabaseName()) || count($plan['photos']) < 1 || count($plan['photos']) > 25) throw new RuntimeException('Recovery plan differs.');
            $backup = $plan['backup'];
            if (is_link($backup) || !is_file($backup) || realpath(dirname($backup)) !== realpath(app(ReviewStudentPhotoCleanup::class)->backupDirectory())
                || hash_file('sha256', $backup) !== $plan['backup_sha256']) throw new RuntimeException('Verified recovery ZIP is missing or changed.');
            $zip = new ZipArchive();
            if ($zip->open($backup, ZipArchive::RDONLY) !== true) throw new RuntimeException('Cannot open recovery ZIP.');
            try {
                // Preflight the complete batch before restoring any missing photo.
                $recovery = [];
                foreach ($plan['photos'] as $entry) {
                    $student = Student::findOrFail($entry['id']);
                    if ($student->student_id !== $entry['student_id'] || $student->photo_path !== $entry['photo_path']) throw new RuntimeException('Student photo changed; review recovery manually.');
                    $path = $this->path($entry['photo_path']);
                    if (file_exists($path)) { $this->checkFile($path, $entry); continue; }
                    $stream = $zip->getStream('files/'.$entry['photo_path']);
                    if (!is_resource($stream)) throw new RuntimeException('Recovery bytes missing.');
                    try { $contents = stream_get_contents($stream, StudentPhotoCloud::MAX_BYTES + 1); }
                    finally { fclose($stream); }
                    $this->checkBytes(['size' => strlen($contents), 'sha256' => hash('sha256', $contents)], $entry);
                    $recovery[$entry['id']] = $contents;
                }
                foreach ($plan['photos'] as $entry) {
                    if (!isset($recovery[$entry['id']])) continue;
                    DB::transaction(function () use ($entry, $recovery) {
                        $student = Student::whereKey($entry['id'])->lockForUpdate()->firstOrFail();
                        if ($student->photo_path !== $entry['photo_path'] || $student->student_id !== $entry['student_id']) throw new RuntimeException('Student changed during recovery.');
                        $path = $this->path($entry['photo_path']);
                        $temporary = tempnam(dirname($path), '.photo-restore-');
                        if (!$temporary) throw new RuntimeException('Cannot reserve recovery file.');
                        try {
                            if (file_put_contents($temporary, $recovery[$entry['id']]) !== $entry['size'] || !chmod($temporary, 0644)) throw new RuntimeException('Cannot write recovery photo.');
                            $stream = fopen($temporary, 'r+b');
                            if (!$stream) throw new RuntimeException('Cannot flush recovery photo.');
                            try { if (!fflush($stream) || !fsync($stream)) throw new RuntimeException('Cannot flush recovery photo.'); }
                            finally { fclose($stream); }
                            $this->checkFile($temporary, $entry);
                            if (!link($temporary, $path)) throw new RuntimeException('Destination exists or recovery interrupted; nothing overwritten.');
                        } finally { if (is_file($temporary)) unlink($temporary); }
                    });
                }
                $state['status'] = 'restored'; $this->save($directory, $state);
            } finally { $zip->close(); }
        });
    }

    private function checkResponse($response, array $entry): void
    {
        if ($response->headers->get('X-Student-Photo-Source') !== 'idrive') throw new RuntimeException('IDrive delivery required.');
        $this->checkBytes(['size' => strlen($response->getContent()), 'sha256' => hash('sha256', $response->getContent())], $entry);
    }

    private function checkBytes(array $digest, array $entry): void
    {
        if (!is_int($entry['size']) || $entry['size'] < 1 || $entry['size'] > StudentPhotoCloud::MAX_BYTES
            || $digest['size'] !== $entry['size'] || $digest['sha256'] !== $entry['sha256']) throw new RuntimeException('Photo bytes differ.');
    }

    private function checkFile(string $path, array $entry): void
    {
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path)) throw new RuntimeException('Photo missing or linked.');
        $this->checkBytes(app(IdriveUploadSync::class)->describe(['absolute' => $path, 'key' => 'public/review']), $entry);
    }

    private function path(string $path): string
    {
        StudentPhotoPaths::folderKey($path);
        $absolute = rtrim(Storage::disk('public')->path(''), '/\\');
        if (is_link($absolute) || !is_dir($absolute)) throw new RuntimeException('Unsafe public root.');
        $parts = explode('/', $path);
        foreach ($parts as $index => $part) {
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute) || ($index < count($parts) - 1 && !is_dir($absolute))) throw new RuntimeException('Photo directory missing or linked.');
        }
        return $absolute;
    }

    private function save(string $directory, array $state): void
    {
        if (is_link($directory.'/manifest.json')) throw new RuntimeException('Linked journal.');
        File::replace($directory.'/manifest.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
        $stream = fopen($directory.'/manifest.json', 'r+b');
        if (!$stream) throw new RuntimeException('Cannot flush journal.');
        try { if (!fflush($stream) || !fsync($stream)) throw new RuntimeException('Cannot flush journal.'); }
        finally { fclose($stream); }
    }

    private function locked(callable $operation): mixed
    {
        $root = $this->root();
        if (is_link(dirname($root)) || is_link($root)) throw new RuntimeException('Linked cleanup directory.');
        if (!is_dir($root) && !mkdir($root, 0700)) throw new RuntimeException('Cannot create cleanup directory.');
        $path = $root.'/operation.lock';
        if (is_link($path)) throw new RuntimeException('Linked cleanup lock.');
        $stream = fopen($path, 'c');
        if (!$stream) throw new RuntimeException('Cannot open cleanup lock.');
        try {
            if (!flock($stream, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another cleanup or recovery is running.');
            return $operation();
        } finally { flock($stream, LOCK_UN); fclose($stream); }
    }
}
