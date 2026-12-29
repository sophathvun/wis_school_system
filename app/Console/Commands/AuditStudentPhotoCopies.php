<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentPhotoCloud;
use App\Services\StudentPhotoPaths;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AuditStudentPhotoCopies extends Command
{
    protected $signature = 'student-photos:audit-idrive';
    protected $description = 'Read-only comparison of current student photo bytes, cloud mappings and local photo folders';

    public function handle(StudentPhotoCloud $cloud): int
    {
        $counts = ['Student records with a photo path' => 0, 'Distinct current photo paths' => 0,
            'Current records matching cloud mapping' => 0, 'Current records without matching cloud mapping' => 0,
            'Current records with unreadable/unsupported local photo' => 0];
        $paths = []; $issues = [];
        $issue = function ($student, string $status) use (&$issues) {
            if (count($issues) < 20) $issues[] = [$student->id, $student->student_id, $status];
        };
        $this->line('Reading local photos and mapping metadata. No IDrive requests, copies, deletions or checkpoint changes.');
        foreach (Student::whereNotNull('photo_path')->where('photo_path', '!=', '')->lazyById(100) as $student) {
            $counts['Student records with a photo path']++;
            $paths[$student->photo_path] = true;
            try { $review = $cloud->review($student); }
            catch (\Throwable) {
                $counts['Current records with unreadable/unsupported local photo']++;
                $issue($student, 'Local photo cannot be reviewed');
                continue;
            }
            $row = DB::table('student_photo_cloud_copies')->where('source_path_hash', hash('sha256', $review['path']))
                ->where('source_path', $review['path'])->where('sha256', $review['sha256'])->first();
            if ($row && StudentPhotoPaths::validKey($row) && (int) $row->size === $review['size'] && $row->mime_type === $review['mime_type']) {
                $counts['Current records matching cloud mapping']++;
            } else {
                $counts['Current records without matching cloud mapping']++;
                $issue($student, 'Current bytes have no valid mapping');
            }
        }
        $counts['Distinct current photo paths'] = count($paths);
        $counts['Cloud mapping rows (includes historical versions)'] = DB::table('student_photo_cloud_copies')->count();
        try {
            foreach (['student_photos', 'students'] as $folder) {
                $root = Storage::disk('public')->path($folder);
                $images = 0; $unreferenced = 0; $other = 0; $links = 0;
                if (is_link($root)) throw new \RuntimeException('Linked photo root');
                if (file_exists($root) && !is_dir($root)) throw new \RuntimeException('Invalid photo root');
                $walk = function (string $directory, string $prefix) use (&$walk, &$images, &$unreferenced, &$other, &$links, $paths) {
                    foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
                        $relative = $prefix.'/'.$entry->getFilename();
                        if ($entry->isLink()) { $links++; continue; }
                        if ($entry->isDir()) $walk($entry->getPathname(), $relative);
                        elseif ($entry->isFile()) {
                            if (preg_match('/\.(webp|png|jpe?g)$/iD', $relative)) {
                                $images++;
                                if (!isset($paths[$relative])) $unreferenced++;
                            } else $other++;
                        } else throw new \RuntimeException('Unsupported directory entry');
                    }
                };
                if (is_dir($root)) $walk($root, $folder);
                $counts[$folder.': local image files by extension'] = $images;
                $counts[$folder.': images not referenced by current WIS photo paths'] = $unreferenced;
                $counts[$folder.': other files'] = $other;
                $counts[$folder.': links excluded'] = $links;
            }
        } catch (\Throwable) {
            $this->error('Local folder inventory could not complete. Check directory access. No changes made.');
            return self::FAILURE;
        }
        $this->table(['Measure', 'Count'], array_map(fn ($label, $count) => [$label, $count], array_keys($counts), $counts));
        if ($issues) $this->table(['Record ID', 'Student ID', 'First 20 issues'], $issues);
        $this->line('Matching metadata does not re-verify IDrive availability. Local-only files may be older versions or used by other workflows; do not delete them based on this audit.');
        $this->line('Counts reflect a live scan. Avoid photo edits during the audit for a stable comparison.');
        return self::SUCCESS;
    }
}
