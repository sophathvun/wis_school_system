<?php

namespace App\Services;

class StudentDocumentPaths
{
    public static function validCloud(string $path): bool
    {
        return (bool) preg_match('/^(?:public\/)?(?:student-documents|student_documents)\/[a-zA-Z0-9_-]{1,180}\.(?:pdf|jpg|jpeg|png|doc|docx)$/D', $path);
    }

    public static function mirror(string $cloudPath): string
    {
        return 'idrive-student-documents/'.basename($cloudPath);
    }

    public static function backup(string $cloudPath): string
    {
        return str_starts_with($cloudPath, 'public/') ? $cloudPath : IdriveDocumentBackup::PREFIX.$cloudPath;
    }
}
