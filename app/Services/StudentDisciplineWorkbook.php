<?php
namespace App\Services;

class StudentDisciplineWorkbook
{
    public function create(array $report): string
    {
        return app(StudentDisciplineSummaryTemplate::class)->create($report);
    }
}