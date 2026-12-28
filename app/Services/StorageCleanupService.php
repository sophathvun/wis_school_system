<?php

namespace App\Services;

class StorageCleanupService
{
    // Explicitly reviewed generated/test locations. Never infer safety from a folder name.
    private const TEMPORARY = [
        'report-pdf-temp', 'private/backup-downloads', 'private/mpdf',
        'private/attendance-pdf', 'private/g12-moeys-pdf', 'private/g9-report-pdf',
        'private/gep-attendance-pdf', 'private/wmi-certificate-pdf',
        'private/wmi-committee-pdf', 'private/wmi-policy-pdf', 'private/wmi-medal-pdf',
        'private/wmi-registration-pdf', 'private/wmi-report-pdf', 'private/wmi-result-pdf',
        'private/wmi-room-assignment-pdf', 'private/wmi-ocr-tmp',
    ];
    private const TESTING = [
        'testing', 'private/wmi-seat-check', 'private/wmi-template-inspection',
        'private/attendance-list-layout-chrome', 'private/attendance-month-chrome',
        'private/campus-year-chrome', 'private/campus-year-chrome-cdp',
        'private/dropdown-search-chrome', 'private/g9-provisional-chrome',
        'private/g9-report-qa', 'private/gep-cen-qa-tools',
        'private/gep-compact-filters-chrome', 'private/gep-dashboard-chrome-check',
        'private/gep-dropzone-chrome', 'private/gep-promotion-chrome',
        'private/gep-promotion-chrome-check2', 'private/gep-promotion-history-chrome',
        'private/gep-report-chrome', 'private/gep-report-chrome-check',
        'private/gep-runtime-chrome', 'private/gep-student-transfer-chrome',
        'private/gep-withdrawal-preview', 'private/id-book-range-chrome',
        'private/print-class-refresh-chrome', 'private/report-filter-visible-chrome',
        'private/score-list-layout-chrome', 'private/student-support-check',
        'private/withdrawal-tooltip-chrome', 'private/withdrawal-tooltip-chrome2',
        'private/withdrawal-tooltip-chrome3', 'private/wmi-other-student-chrome',
    ];

    public function root(): string { return storage_path('app'); }

    public function review(): array
    {
        if (function_exists('set_time_limit')) @set_time_limit(300);
        $groups = [];
        $cutoff = time() - 48 * 3600;
        $add = function (string $directory, string $category, bool $recursive = true) use (&$groups, $cutoff): void {
            $absolute = $this->safePath($directory);
            if (!$absolute || !is_dir($absolute)) return;
            try {
                $entries = new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS);
            } catch (\UnexpectedValueException) { return; }
            // Locked test/browser runtime directories are not candidates. Only individually
            // readable files captured below can be confirmed; no directory is ever deleted.
            $files = $recursive ? new \RecursiveIteratorIterator($entries, \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD) : $entries;
            $selected = [];
            $kept = $category === 'backups' ? $this->retainedBackups() : [];
            foreach ($files as $entry) {
                if (!$entry->isFile() || $entry->isLink() || $entry->getMTime() >= $cutoff) continue;
                $relative = $directory.'/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($absolute) + 1));
                if (isset($kept[$relative])) continue;
                if ($category === 'backups' && !preg_match('/\.(sql|zip|sql\.partial|zip\.partial)$/', $relative)) continue;
                $path = $this->safePath($relative);
                if (!$path || !is_file($path)) continue;
                $stat = stat($path);
                if ($stat === false) throw new \RuntimeException('A cleanup file could not be read. Please retry.');
                $selected[$relative] = $this->identity($stat);
                if (count($selected) > 100000) throw new \RuntimeException('This folder has too many files for one cleanup review. Ask the administrator to review it separately.');
            }
            if ($selected) $groups[$directory] = ['category' => $category, 'files' => $selected];
        };
        $add('private/backups', 'backups', false);
        foreach (self::TEMPORARY as $directory) $add($directory, 'temporary');
        foreach (self::TESTING as $directory) $add($directory, 'testing');
        return ['root' => realpath($this->root()), 'created_at' => time(), 'groups' => $groups];
    }

    public function summary(array $review): array
    {
        $groups = [];
        foreach ($review['groups'] as $directory => $group) {
            $groups[] = ['id' => $directory, 'category' => $group['category'],
                'count' => count($group['files']), 'bytes' => array_sum(array_column($group['files'], 'size')),
                'examples' => array_slice(array_keys($group['files']), 0, 10)];
        }
        return $groups;
    }

    public function clean(array $review, array $selected): array
    {
        if (function_exists('set_time_limit')) @set_time_limit(300);
        if ($review['root'] !== realpath($this->root()) || $review['created_at'] < time() - 900) throw new \RuntimeException('Cleanup review expired. Review storage again.');
        foreach ($selected as $directory) {
            if (!isset($review['groups'][$directory]) || !in_array($directory, array_merge(['private/backups'], self::TEMPORARY, self::TESTING), true)) {
                throw new \RuntimeException('Select only folders from the cleanup review.');
            }
        }
        $retained = $this->retainedBackups();
        $result = ['deleted' => 0, 'bytes' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($selected as $directory) {
            foreach ($review['groups'][$directory]['files'] as $relative => $expected) {
                // A cached review can never expand deletion scope or remove a directory tree.
                if (!str_starts_with($relative, $directory.'/') || isset($retained[$relative])) {$result['skipped']++; continue;}
                $absolute = $this->safePath($relative);
                clearstatcache(true, $absolute ?: $relative);
                $stat = $absolute && is_file($absolute) ? stat($absolute) : false;
                if (!$stat || $this->identity($stat) !== $expected || $stat['mtime'] >= time() - 48 * 3600) {$result['skipped']++; continue;}
                if (@unlink($absolute)) {$result['deleted']++; $result['bytes'] += $expected['size'];}
                else $result['failed']++;
            }
        }
        return $result;
    }

    private function retainedBackups(): array
    {
        $directory = $this->safePath('private/backups');
        if (!$directory || !is_dir($directory)) return [];
        $files = [];
        foreach (new \DirectoryIterator($directory) as $file) {
            if ($file->isFile() && !$file->isLink() && preg_match('/\.(sql|zip)$/', $file->getFilename())) {
                $files['private/backups/'.$file->getFilename()] = $file->getMTime();
            }
        }
        arsort($files);
        return array_slice($files, 0, 3, true);
    }

    private function identity(array $stat): array
    {
        return ['size' => $stat['size'], 'mtime' => $stat['mtime'], 'ctime' => $stat['ctime'], 'ino' => $stat['ino'], 'dev' => $stat['dev']];
    }

    private function safePath(string $relative): ?string
    {
        $root = realpath($this->root());
        if ($root === false) throw new \RuntimeException('Storage directory is unavailable.');
        $path = $root;
        foreach (explode('/', $relative) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || str_contains($part, '\\') || str_contains($part, ':')) return null;
            $path .= DIRECTORY_SEPARATOR.$part;
            clearstatcache(true, $path);
            if (is_link($path)) return null;
        }
        $resolved = realpath($path);
        if ($resolved === false || !str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)) return null;
        // Windows junctions may not be reported as links. Reject any redirect even
        // within storage, so a test folder cannot point into protected uploads.
        $same = DIRECTORY_SEPARATOR === '\\' ? strcasecmp($resolved, $path) === 0 : $resolved === $path;
        return $same ? $resolved : null;
    }
}
