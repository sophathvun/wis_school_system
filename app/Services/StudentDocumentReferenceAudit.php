<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StudentDocumentReferenceAudit
{
    /** Application metadata is still reported, but does not establish a live reader. */
    private const METADATA = ['tb_student_document', 'idrive_upload_receipts', 'student_photo_cloud_copies'];
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'personal_access_tokens'];

    public function search(array $paths, ?callable $progress = null, int $seconds = 30, ?string $startTable = null, int $startCursor = 0): array
    {
        $paths = array_values(array_unique($paths));
        $matches = []; $scanned = 0; $deadline = microtime(true) + $seconds;
        $tables = Schema::getTables();
        usort($tables, fn ($a, $b) => strcmp($a['name'], $b['name']));
        if ($startTable !== null && !in_array($startTable, array_column($tables, 'name'), true)) throw new \RuntimeException('Unknown resume table.');
        $stopped = null; $cursor = 0;
        foreach ($tables as $index => $table) {
            $name = $table['name'];
            if ($startTable !== null && strcmp($name, $startTable) < 0) continue;
            if (in_array($name, self::SKIP, true)) continue;
            $cursor = $name === $startTable ? $startCursor : 0;
            if (microtime(true) >= $deadline) { $stopped = $name; break; }
            if ($progress) $progress('Checking table '.($index + 1).'/'.count($tables).': '.$name);
            $allColumns = Schema::getColumns($name);
            $columns = array_values(array_filter($allColumns, function ($column) {
                $type = strtolower($column['type_name'] ?? $column['type'] ?? '');
                return (bool) preg_match('/char|text|json|clob/', $type);
            }));
            if (!$columns || !$paths) continue;
            $id = collect($allColumns)->first(fn ($column) => $column['name'] === 'id' && str_contains(strtolower($column['type_name'] ?? $column['type'] ?? ''), 'int'));
            $selected = array_column($columns, 'name');
            if ($id) $selected = array_values(array_unique([...$selected, 'id']));
            // Bounded reads replace whole-table LIKE scans. Values are inspected only
            // in process memory; console output still contains counts, never content.
            while (true) {
                if (microtime(true) >= $deadline) { $stopped = $name; break 2; }
                $query = DB::table($name)->select($selected)->limit(100);
                if ($id) $query->where('id', '>', $cursor)->orderBy('id');
                else $query->orderBy($allColumns[0]['name'])->offset($cursor);
                $batch = $query->get();
                foreach ($batch as $row) {
                    foreach ($columns as $column) {
                        $value = $row->{$column['name']};
                        if (!is_string($value)) continue;
                        foreach ($paths as $path) {
                            if (stripos($value, basename($path)) === false) continue;
                            $key = $name.'|'.$column['name'].'|'.$path;
                            $matches[$key] ??= ['path' => $path, 'table' => $name, 'column' => $column['name'], 'count' => 0,
                                'kind' => in_array($name, self::METADATA, true) ? 'tracking metadata; review separately' : 'possible reference; retain file'];
                            $matches[$key]['count']++;
                        }
                    }
                }
                $cursor = $id && $batch->isNotEmpty() ? (int) $batch->last()->id : $cursor + $batch->count();
                if ($progress && $batch->isNotEmpty()) $progress('  '.$name.': batch checked; resume cursor '.$cursor);
                if ($batch->count() < 100) break;
            }
            $scanned += count($columns);
        }
        return ['columns_scanned' => $scanned, 'matches' => array_values($matches), 'complete' => $stopped === null, 'stopped_table' => $stopped,
            'resume_cursor' => $cursor, 'resumed' => $startTable !== null];
    }
}
