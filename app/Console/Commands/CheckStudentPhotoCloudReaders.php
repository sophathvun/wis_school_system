<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentCouncilReportImage;
use App\Services\StudentPhotoCloud;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

class CheckStudentPhotoCloudReaders extends Command
{
    protected $signature = 'student-photos:check-cloud-readers {--limit=3 : Current photos to sample, 1..5}';
    protected $description = 'Read-only deployment smoke check of cloud delivery, protected image routes and report image embedding';

    public function handle(StudentPhotoCloud $photos): int
    {
        $limit = (string) $this->option('limit');
        if (!ctype_digit($limit) || strlen($limit) > 1 || (int) $limit < 1 || (int) $limit > 5) {
            $this->error('Use --limit=1..5.'); return self::FAILURE;
        }
        $this->line('READ-ONLY: a small live sample; no uploads, removals, database changes or local-file restoration.');
        $rows = []; $issues = 0;
        foreach (['cloud_serve', 'cloud_copy'] as $flag) {
            $enabled = (bool) config('student_photos.'.$flag);
            $rows[] = [$flag, $enabled ? 'PASS: enabled' : 'FAIL: disabled'];
            if (!$enabled) $issues++;
        }
        foreach (['student-photos.image', 'student-photos.path-image'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $middleware = $route?->gatherMiddleware() ?? [];
            $protected = $route && in_array('auth', $middleware, true) && in_array('signed', $middleware, true);
            $rows[] = [$name, $protected ? 'PASS: authenticated and signed' : 'FAIL: missing route/protection; deploy update and clear route cache'];
            if (!$protected) $issues++;
        }
        if (!method_exists($photos, 'reportDataUri') || !method_exists($photos, 'pathUrl')) {
            $rows[] = ['Report readers', 'FAIL: deploy the phase 2 reader update']; $issues++;
        }
        $this->table(['Deployment check', 'Result'], $rows);
        if ($issues) { $this->error('Deployment checks failed; no photo requests started. Keep local copies.'); return self::FAILURE; }

        try {
            $students = Student::whereNotNull('photo_path')->where('photo_path', '!=', '')->orderBy('id')->limit((int) $limit)->get(['id', 'student_id', 'photo_path']);
            if ($students->isEmpty()) { $this->error('No current photos available to test; coverage is unconfirmed.'); return self::FAILURE; }
            $rows = [];
            foreach ($students as $student) {
                $stage = 'Current photo delivery';
                try {
                    $response = $photos->image($student);
                    if ($response->headers->get('X-Student-Photo-Source') !== 'idrive') throw new \RuntimeException;
                    $bytes = $response->getContent();
                    $stage = 'Signed current/history photo links';
                    foreach ([$student->photo_url, $photos->pathUrl($student->photo_path)] as $url) {
                        if (!$url || !URL::hasValidSignature(Request::create($url)) || str_contains($url, '/storage/')) throw new \RuntimeException;
                    }
                    $stage = 'Case/PDF image embedding';
                    $uri = $photos->reportDataUri($student->photo_path);
                    if (!$uri || !str_starts_with($uri, 'data:image/') || base64_decode(explode(',', $uri, 2)[1], true) !== $bytes) throw new \RuntimeException;
                    $stage = 'Council PDF/Excel image rendering';
                    $portrait = app(StudentCouncilReportImage::class)->read($student->photo_path, true, $student);
                    if (!$portrait || $portrait['width'] !== 64 || $portrait['height'] !== 85 || !$portrait['bytes']) throw new \RuntimeException;
                    $stage = 'ID Book Excel photo embedding';
                    $method = new \ReflectionMethod(\App\Http\Controllers\ReportsController::class, 'studentIdBookExcelPhotos');
                    $images = $method->invoke(app(\App\Http\Controllers\ReportsController::class), collect([(object) ['student' => $student]]));
                    if ($images->count() !== 1 || ($images[0]['bytes'] ?? null) !== $bytes) throw new \RuntimeException;
                    $status = 'PASS: IDrive delivery, signed links, PDF and Excel image readers';
                } catch (\Throwable) {
                    $issues++; $status = 'FAIL: '.$stage.'; keep local copy';
                }
                $rows[] = [$student->id, $status];
            }
            $this->table(['Student record ID', 'Reader check'], $rows);
            $this->info('Sampled: '.$students->count().'; passed: '.($students->count() - $issues).'; issues: '.$issues.'.');
            $this->line('This checks server-side reader functions, not browser layout, every file, public pages or all report types. Local files were not removed during this live test.');
            $this->line('Keep local copies until remaining modules, historical files and uploaded documents have completed their own checks.');
            return $issues ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Reader check incomplete. Check database and deployed code. No files removed.'); return self::FAILURE;
        }
    }
}
