<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StudentDocumentReferenceAudit
{
    /** Application metadata is still reported, but does not establish a live reader. */
    private const METADATA = ['tb_student_document', 'idrive_upload_receipts', 'student_photo_cloud_copies'];
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'personal_access_tokens'];

    public function search(array $paths, ?callable $progress = null, int $seconds = 60): array
    {
        $paths = array_values(array_unique($paths));
        $matches = []; $scanned = 0; $deadline = microtime(true) + $seconds;
        $tables = Schema::getTables();
        $stopped = null;
        foreach ($tables as $index => $table) {
            $name = $table['name'];
            if (in_array($name, self::SKIP, true)) continue;
            if (microtime(true) >= $deadline) { $stopped = $name; break; }
            if ($progress) $progress('Checking table '.($index + 1).'/'.count($tables).': '.$name);
            $columns = array_values(array_filter(Schema::getColumns($name), function ($column) {
                $type = strtolower($column['type_name'] ?? $column['type'] ?? '');
                return (bool) preg_match('/char|text|json|clob/', $type);
            }));
            if (!$columns || !$paths) continue;
            $needles = array_map(fn ($path) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], basename($path)).'%', $paths);
            // Most tables have no references. Test all candidate basenames/columns
            // in one table scan before issuing detailed counts for actual matches.
            $possible = DB::table($name)->where(function ($query) use ($columns, $needles) {
                foreach ($columns as $column) {
                    $wrapped = DB::connection()->getQueryGrammar()->wrap($column['name']);
                    foreach ($needles as $needle) $query->orWhereRaw($wrapped." LIKE ? ESCAPE '!'", [$needle]);
                }
            })->exists();
            if (!$possible) { $scanned += count($columns); continue; }
            foreach ($columns as $column) {
                if (microtime(true) >= $deadline) { $stopped = $name; break 2; }
                $scanned++;
                // Only counts leave the database. Basename search also catches escaped
                // JSON paths, absolute URLs and paths stored with Windows separators.
                $wrapped = DB::connection()->getQueryGrammar()->wrap($column['name']);
                foreach ($paths as $path) {
                    if (microtime(true) >= $deadline) { $stopped = $name; break 3; }
                    $needle = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], basename($path));
                    $count = DB::table($name)->whereRaw($wrapped." LIKE ? ESCAPE '!'", ['%'.$needle.'%'])->count();
                    if ($count) $matches[] = ['path' => $path, 'table' => $name, 'column' => $column['name'], 'count' => $count,
                        'kind' => in_array($name, self::METADATA, true) ? 'tracking metadata; review separately' : 'possible reference; retain file'];
                }
                $scanned++;
            }
        }
        return ['columns_scanned' => $scanned, 'matches' => $matches, 'complete' => $stopped === null, 'stopped_table' => $stopped];
    }
}
