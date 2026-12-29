<?php

namespace App\Services;

use RuntimeException;

class StudentPhotoPaths
{
    public static function folderKey(string $source): string
    {
        if (strlen($source) > 500 || !preg_match('/^(student_photos|students)\/.+\.(webp|png|jpe?g)$/iuD', $source)) throw new RuntimeException('Unsupported photo folder or filename.');
        foreach (explode('/', $source) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || preg_match('/[<>:"\\\\|?*\x00-\x1f\x7f]/u', $part)
                || preg_match('/[. ]$/u', $part) || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $part)) throw new RuntimeException('Unsafe photo folder or filename.');
        }
        return 'public/'.$source;
    }

    public static function validKey(object $row): bool
    {
        if (preg_match('/^student-photos\/[a-f0-9]{64}\/[a-f0-9]{64}\.(jpg|png|webp)$/D', $row->object_key ?? '')) return true;
        try { return ($row->object_key ?? '') === self::folderKey($row->source_path ?? ''); }
        catch (\Throwable) { return false; }
    }

    public static function backup(string $key): string
    {
        return str_starts_with($key, 'public/') ? $key : StudentPhotoCloud::PREFIX.$key;
    }
}
