<?php

namespace App\Services;

use App\Models\G12ExamLanguageSelection;
use App\Support\ExcelTemplateCompatibility;
use App\Support\G9CandidateReport;
use ZipArchive;

class G12ExamRepeaterMoeysWorkbook extends G12ExamLanguageMoeysWorkbook
{
    protected bool $compactRows = true;
    protected ?int $listStartRow = 9;

    public function export($rows, string $year, string $language): string
    {
        $history = app(G12ExamRepeaters::class)->forEnrollments($rows);
        $rows = $rows->unique('student_id')->filter(fn ($row) => isset($history[$row->id]))->values();
        abort_if($rows->isEmpty(), 422, 'No students with a recorded prior G12 National Exam failure match the selected filters.');
        $this->templatePath = resource_path('templates/g12-exam-language-moeys-repeaters.xlsx');
        try {
            $bytes = parent::generate($rows, $year, 'science', $language);
        } finally {
            $this->templatePath = null;
        }
        $path = tempnam(sys_get_temp_dir(), 'g12-repeater-');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $opened = false;
        try {
            if ($zip->open($path) !== true) throw new \RuntimeException('Cannot open repeater workbook.');
            $opened = true;
            [$doc, $xp] = $this->xml($zip->getFromName('xl/worksheets/sheet1.xml'));
            $selections = G12ExamLanguageSelection::where('academic_year_id', $rows->first()->academic_year_id)
                ->whereIn('student_id', $rows->pluck('student_id'))->get()->keyBy('student_id');
            $streams = $rows->map(fn ($row) => $selections->get($row->student_id)?->exam_stream)->filter()->unique();
            $this->put($doc, $xp, 'A5', $streams->map(fn ($stream) => $stream === 'science' ? 'ថ្នាក់វិទ្យាសាស្ត្រ' : 'ថ្នាក់វិទ្យាសាស្ត្រសង្គម')->implode(' / '));
            $this->put($doc, $xp, 'A6', 'បញ្ជីឈ្មោះសិស្សថ្នាក់ទី១២ ចំណេះទូទៅ ដែលបានប្រឡងធ្លាក់សញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិ');
            $sessions = $rows->map(fn ($row) => $history[$row->id]['exam_date'])->unique()->sort()->map(function ($value) {
                if ($value === '') return '..........';
                // Legacy imports may retain a day-first numeric date.
                if (preg_match('/^(\d{2})[\/-](\d{2})[\/-](\d{4})$/', $value, $parts)) $value = "$parts[3]-$parts[2]-$parts[1]";
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)
                    && checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) return G9CandidateReport::khmerDate($value);
                return G9CandidateReport::digits($value);
            })->unique()->implode(' / ');
            $sessionLine = 'សម័យប្រឡង '.$sessions.' ហើយស្ម័គ្រចិត្តរៀនត្រួតថ្នាក់សម្រាប់ឆ្នាំសិក្សា '.G9CandidateReport::digits($year);
            $this->put($doc, $xp, 'A7', $sessionLine);
            $zip->addFromString('xl/worksheets/sheet1.xml', $doc->saveXML());

            [$stats, $statsXp] = $this->xml($zip->getFromName('xl/worksheets/sheet2.xml'));
            $campus = $rows->first()->campus;
            $province = trim((string) $campus?->addressProvince?->province_name_kh);
            $location = $province === '' || str_contains($province, 'ភ្នំពេញ') ? 'រាជធានីភ្នំពេញ' : 'ខេត្ត'.preg_replace('/^ខេត្ត\s*/u', '', $province);
            $this->put($stats, $statsXp, 'A4', 'មន្ទីរអប់រំ យុវជន និងកីឡា '.$location);
            $this->put($stats, $statsXp, 'A5', $xp->evaluate('string(//s:c[@r="A4"]/s:is/s:t)'));
            $this->put($stats, $statsXp, 'A7', $sessionLine);
            $science = $rows->filter(fn ($row) => $selections->get($row->student_id)?->exam_stream === 'science');
            $social = $rows->filter(fn ($row) => $selections->get($row->student_id)?->exam_stream === 'social_science');
            $female = fn ($group) => $group->filter(fn ($row) => in_array(mb_strtolower(trim((string) $row->student->gender)), ['female','f','ស្រី'], true))->count();
            foreach (range('A', 'V') as $column) $this->put($stats, $statsXp, $column.'13', 0);
            foreach (['A'=>$science->count(),'B'=>$female($science),'I'=>$science->count(),'J'=>$female($science),
                'K'=>$social->count(),'L'=>$female($social),'S'=>$social->count(),'T'=>$female($social),
                'U'=>$rows->count(),'V'=>$female($rows)] as $column=>$count) $this->put($stats, $statsXp, $column.'13', $count);
            // Use the same approved date and signature as the generated student list.
            $last = (int) $xp->query('//s:sheetData/s:row[last()]')->item(0)->getAttribute('r');
            foreach (range(0, 2) as $offset) $this->put($stats, $statsXp, 'O'.(15+$offset), $xp->evaluate('string(//s:c[@r="C'.($last-2+$offset).'"]/s:is/s:t)'));
            $zip->addFromString('xl/worksheets/sheet2.xml', $stats->saveXML());
            ExcelTemplateCompatibility::clean($zip);
            $zip->close();
            $opened = false;
            return file_get_contents($path);
        } finally {
            if ($opened) $zip->close();
            unlink($path);
        }
    }
}
