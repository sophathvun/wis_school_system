<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StudentDocumentReferenceAudit
{
    /** Application metadata is still reported, but does not establish a live reader. */
    private const METADATA = ['tb_student_document', 'idrive_upload_receipts', 'student_photo_cloud_copies'];
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'personal_access_tokens'];

    public function search(array $paths): array
    {
        $paths = array_values(array_unique($paths));
        $matches = []; $scanned = 0;
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            if (in_array($name, self::SKIP, true)) continue;
            foreach (Schema::getColumns($name) as $column) {
                $type = strtolower($column['type_name'] ?? $column['type'] ?? '');
                if (!preg_match('/char|text|json|clob/', $type)) continue;
                $scanned++;
                // Only counts leave the database. Basename search also catches escaped
                // JSON paths, absolute URLs and paths stored with Windows separators.
                $wrapped = DB::connection()->getQueryGrammar()->wrap($column['name']);
                foreach ($paths as $path) {
                    $needle = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], basename($path));
                    $count = DB::table($name)->whereRaw($wrapped." LIKE ? ESCAPE '!'", ['%'.$needle.'%'])->count();
                    if ($count) $matches[] = ['path' => $path, 'table' => $name, 'column' => $column['name'], 'count' => $count,
                        'kind' => in_array($name, self::METADATA, true) ? 'tracking metadata; review separately' : 'possible reference; retain file'];
                }
            }
        }
        return ['columns_scanned' => $scanned, 'matches' => $matches];
    }
}
