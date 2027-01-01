<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\{IdriveUploadSync, StudentPhotoCloud, StudentPhotoPaths};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

class ReviewStudentPhotoCleanup extends Command
{
    protected $signature = 'student-photos:review-local-cleanup {--backup= : Absolute path to the verified server ZIP} {--backup-sha256= : SHA-256 verified on the downloaded independent copy} {--limit=25 : Maximum current photos to review, 1..100} {--after-id=0 : Review current records after this ID} {--all : Review every remaining eligible current photo through the backup upper ID, maximum 20000} {--pause=3 : Seconds between groups of 25 during full review, 0..30}';
    protected $description = 'Read-only comparison of a small current-photo batch against recovery ZIP and fresh IDrive delivery; retains history';

    public function backupDirectory(): string { return storage_path('student-photo-backups'); }

    public ?array $reviewedPlan = null;
    public ?\Closure $progress = null;

    public function handle(StudentPhotoCloud $cloud, IdriveUploadSync $sync): int
    {
        $this->reviewedPlan = null;
        $zip = new ZipArchive(); $opened = false;
        $stage = 'arguments'; $recordId = null;
        $this->line('READ-ONLY review. No uploads, moves, deletions or database changes.');
        try {
            $limit = (string) $this->option('limit'); $after = (string) $this->option('after-id');
            if (!ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 100 || !ctype_digit($after) || strlen($after) > 15) throw new RuntimeException('Use --limit=1..100 and a nonnegative --after-id.');
            $all = (bool) $this->option('all'); $pause = (string) $this->option('pause');
            if (!ctype_digit($pause) || strlen($pause) > 2 || (int) $pause > 30) throw new RuntimeException('Use --pause=0..30.');
            $backup = (string) $this->option('backup'); $sha = strtolower((string) $this->option('backup-sha256'));
            if (!preg_match('/^[a-f0-9]{64}$/D', $sha) || !str_ends_with($backup, '.zip') || is_link($backup) || !is_file($backup)
                || is_link($this->backupDirectory()) || realpath(dirname($backup)) !== realpath($this->backupDirectory())) throw new RuntimeException('Use the verified ZIP in storage/student-photo-backups and its independent SHA-256.');
            $this->line('Checking backup SHA-256...');
            $stage = 'backup checksum';
            if (!hash_equals($sha, hash_file('sha256', $backup))) throw new RuntimeException('Backup SHA-256 differs.');
            $stage = 'recovery ZIP and manifest';
            if ($zip->open($backup, ZipArchive::RDONLY) !== true) throw new RuntimeException('Cannot open recovery ZIP.');
            $opened = true;
            $stat = $zip->statName('manifest.json');
            if (!$stat || $stat['size'] > 32 * 1048576) throw new RuntimeException('Invalid recovery manifest.');
            $manifest = json_decode($zip->getFromName('manifest.json'), true, 64, JSON_THROW_ON_ERROR);
            if (($manifest['type'] ?? '') !== 'student-photo-recovery' || ($manifest['version'] ?? null) !== 1
                || ($manifest['scope'] ?? null) !== $sync->scope() || !is_int($manifest['through_id'] ?? null)) throw new RuntimeException('Recovery scope differs.');
            $files = []; $records = [];
            foreach ($manifest['files'] as $entry) {
                StudentPhotoPaths::folderKey($entry['path']);
                if (isset($files[$entry['path']]) || $entry['entry'] !== 'files/'.$entry['path'] || !is_int($entry['size'])
                    || $entry['size'] < 1 || $entry['size'] > StudentPhotoCloud::MAX_BYTES || !preg_match('/^[a-f0-9]{64}$/D', $entry['sha256'])) throw new RuntimeException('Invalid recovery entry.');
                $files[$entry['path']] = $entry;
            }
            foreach ($manifest['records'] as $record) {
                if (isset($records[$record['id']])) throw new RuntimeException('Duplicate recovery record.');
                $records[$record['id']] = $record;
            }
            $stage = 'history scan';
            $history = $this->historyPaths();
            $counts = DB::table('tb_student')->whereNotNull('photo_path')->where('photo_path', '!=', '')->selectRaw('photo_path, COUNT(*) AS total')->groupBy('photo_path')->pluck('total', 'photo_path')->all();
            $rows = []; $plan = []; $skipped = 0; $last = (int) $after;
            foreach (Student::where('id', '>', (int) $after)->where('id', '<=', $manifest['through_id'])->whereNotNull('photo_path')->where('photo_path', '!=', '')->orderBy('id')->lazyById(100) as $student) {
                $last = (int) $student->id;
                if (isset($history[$student->photo_path]) || (int) ($counts[$student->photo_path] ?? 0) !== 1) { ++$skipped; continue; }
                $recordId = (int) $student->id; $stage = 'current local photo';
                $review = $cloud->review($student);
                $identity = ['id' => $student->id, 'student_id' => $student->student_id, 'photo_path' => $student->photo_path];
                if (($records[$student->id] ?? null) !== $identity) throw new RuntimeException('Current record differs from the recovery snapshot.');
                $entry = $files[$review['path']] ?? null;
                if (!$entry || $entry['size'] !== $review['size'] || $entry['sha256'] !== $review['sha256']) throw new RuntimeException('Local photo differs from recovery metadata.');
                $stage = 'archived recovery bytes';
                $stream = $zip->getStream($entry['entry']);
                if (!is_resource($stream)) throw new RuntimeException('Recovery bytes unavailable.');
                try {
                    $hash = hash_init('sha256'); $size = hash_update_stream($hash, $stream, $entry['size'] + 1);
                    if (!feof($stream) || $size !== $entry['size'] || !hash_equals($entry['sha256'], hash_final($hash))) throw new RuntimeException('Recovery bytes differ.');
                } finally { fclose($stream); }
                $stage = 'fresh IDrive delivery';
                $response = $cloud->image($student);
                if ($response->headers->get('X-Student-Photo-Source') !== 'idrive' || strlen($response->getContent()) !== $review['size']
                    || hash('sha256', $response->getContent()) !== $review['sha256']) throw new RuntimeException('Fresh IDrive delivery does not match.');
                $stage = 'local photo recheck';
                if ($cloud->review($student->fresh()) !== $review) throw new RuntimeException('Photo changed during review.');
                $plan[] = $identity + ['size' => $review['size'], 'sha256' => $review['sha256']];
                $rows[] = [$student->id, $review['path'], $review['size'], 'Local / ZIP / IDrive match'];
                if ($all && count($plan) > 20000) throw new RuntimeException('Full review exceeds 20000 photos; split the range.');
                if ($all && count($plan) % 25 === 0) {
                    $message = 'Freshly reviewed '.count($plan).' photos; scanned through record '.$last.'.';
                    $this->line($message);
                    if ($this->progress) ($this->progress)($message);
                    if ((int) $pause > 0) sleep((int) $pause);
                }
                if (!$all && count($plan) >= (int) $limit) break;
            }
            $stage = 'final history, backup and scope recheck'; $recordId = null;
            if ($history !== $this->historyPaths() || $sha !== hash_file('sha256', $backup) || $manifest['scope'] !== $sync->scope()) throw new RuntimeException('History, backup or storage changed during review.');
            $this->table(['Student Record ID', 'Exact path', 'Bytes', 'Review'], $rows);
            $this->info('Reviewed current photos: '.count($plan).'; bytes: '.array_sum(array_column($plan, 'size')).'; history/shared records skipped: '.$skipped.'.');
            $this->line('Last scanned ID: '.$last.'; bounded upper ID: '.$manifest['through_id'].'.');
            $approved = ['backup_sha256' => $sha, 'scope' => $manifest['scope'], 'database' => hash('sha256', DB::connection()->getDatabaseName()), 'photos' => $plan];
            $fingerprint = hash('sha256', json_encode($approved, JSON_THROW_ON_ERROR));
            $this->line('Review fingerprint: '.$fingerprint);
            if ($all) $this->info('Complete remaining-range review passed through backup upper ID '.$manifest['through_id'].'.');
            $this->line('No files changed. Retain history, shared photos, GEP files, backup ZIPs and quarantine copies. This review alone does not authorize deletion.');
            $this->reviewedPlan = $approved + ['backup' => $backup, 'fingerprint' => $fingerprint];
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e instanceof RuntimeException && $e->getFile() === __FILE__ ? $e->getMessage() : 'Review incomplete. Check backup, schema, local photos and IDrive access.');
            $this->line('Diagnostic stage: '.$stage.'; student record ID: '.($recordId ?? 'none').'.');
            $this->line('Failure location: '.class_basename($e).' in basename '.basename($e->getFile()).':'.$e->getLine().'.');
            $this->line('Keep all local photos. No cleanup approved.');
            return self::FAILURE;
        } finally { if ($opened) $zip->close(); }
    }

    public function historyPaths(?string $candidate = null): array
    {
        $paths = [];
        $extract = function (mixed $value, int $depth = 0) use (&$extract, &$paths): void {
            if ($depth > 20) throw new RuntimeException('History nesting needs review.');
            if (is_array($value)) { foreach ($value as $item) $extract($item, $depth + 1); return; }
            if (!is_string($value) || $value === '') return;
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || (is_string($decoded) && $decoded !== $value))) { $extract($decoded, $depth + 1); return; }
            if (str_starts_with($value, 'student_photos/') || str_starts_with($value, 'students/')) { StudentPhotoPaths::folderKey($value); $paths[$value] = true; }
            elseif (stripos($value, 'student_photos') !== false && !str_starts_with($value, 'gep_student_photos/')) throw new RuntimeException('Unresolved history path; retain all photos.');
        };
        foreach (['student_photo_rows' => ['before_path', 'after_path'], 'student_support_cases' => ['student_photo'], 'tb_gep_enrollment_history' => ['before_values', 'after_values']] as $table => $columns) {
            $query = DB::table($table)->select(['id', ...$columns]);
            if ($candidate !== null) {
                // A path's filename survives JSON slash escaping. Include all
                // Unicode-escaped rows as well: even ASCII can be encoded as
                // \uXXXX. Parse actual values below rather than trusting LIKE.
                $grammar = DB::connection()->getQueryGrammar();
                $query->where(function ($query) use ($columns, $candidate, $grammar) {
                    foreach ($columns as $column) {
                        $wrapped = $grammar->wrap($column);
                        $query->orWhereRaw('INSTR('.$wrapped.', ?) > 0', [basename($candidate)])
                            ->orWhereRaw('INSTR('.$wrapped.', ?) > 0', ['\\u']);
                    }
                });
            }
            foreach ($query->orderBy('id')->lazyById(500) as $row) foreach ($columns as $column) $extract($row->{$column});
        }
        ksort($paths, SORT_STRING);
        return $paths;
    }
}
