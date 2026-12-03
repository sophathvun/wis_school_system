<?php

namespace App\Services;

class G12ExamRepeaterMoeysReport extends G12ExamLanguageMoeysReport
{
    protected bool $repeaterList = true;

    protected function workbook($rows, string $year, string $language): string
    {
        return app(G12ExamRepeaterMoeysWorkbook::class)->export($rows, $year, $language);
    }

    public function pages($rows, string $year, string $language): array
    {
        return array_map(function ($page) {
            $page['report_title'] = 'បញ្ជីសិស្សត្រួតថ្នាក់ជាតិទី១២ (MoEYS)';
            return $page;
        }, parent::pages($rows, $year, $language));
    }
}
