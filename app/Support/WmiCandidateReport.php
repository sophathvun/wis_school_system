<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class WmiCandidateReport
{
    public const TYPES = [
        'candidates' => 'List of Candidate',
        'attendance' => 'Attendance List',
        'attendance-cover' => 'Cover Attendance List',
        'envelope' => 'Cover Exam Envelop',
        'room-label' => 'Exam Room Label',
        'exam-card' => 'Exam Card',
        'seat-labels' => 'Seat Plan (Sticker)',
        'room-plan' => 'Seat Plan',
        'room-assignment' => 'Room Assignment',
    ];

    public function data(Collection $records, string $type): array
    {
        if(in_array($type,['seat-labels','room-plan'],true))return app(WmiSeatReports::class)->data($records,$type);
        if($type==='exam-card')return app(WmiExamCards::class)->data($records);
        $pages = [];
        $duties=\Illuminate\Support\Facades\Schema::hasTable('wmi_invigilator_assignments')
            ? \App\Models\WmiInvigilatorAssignment::with(['person','substitute'])->whereIn('wmi_year_id',$records->pluck('wmi_year_id')->unique())->get()->groupBy(fn($d)=>$d->wmi_year_id.':'.$d->wmi_exam_center_id.':'.$d->room_no)
            : collect();
        $groups = $records->groupBy(fn ($r) => $r->wmi_year_id.':'.$r->wmi_exam_center_id.':'.($r->room_no ?? 'unassigned'))
            ->sort(function ($a, $b) {
                $x = $a->first(); $y = $b->first();
                return ($y->year->year <=> $x->year->year) ?: strnatcasecmp($x->center->name, $y->center->name)
                    ?: (($x->room_no ?? PHP_INT_MAX) <=> ($y->room_no ?? PHP_INT_MAX));
            });
        foreach ($groups as $group) {
            $first = $group->first();
            $roomDuties=$duties->get($first->wmi_year_id.':'.$first->wmi_exam_center_id.':'.$first->room_no,collect())->keyBy('slot');
            $invigilators=[];
            foreach([1,2] as $slot){
                $duty=$roomDuties->get($slot);$person=$duty?->effectivePerson();
                $invigilators[]=['name'=>$person?->name??'','phone'=>$person?->phone??'','substitute'=>$duty?->attendance==='absent'];
            }
            $students = $group->sort(fn ($a, $b) => strcasecmp($a->student_name, $b->student_name) ?: ($a->id <=> $b->id))->values();
            $grades = $students->pluck('grade_contest')->unique()->sort(fn ($a, $b) => ($a === 'K' ? 0 : (int) $a) <=> ($b === 'K' ? 0 : (int) $b))->implode(', ');
            $base = ['year' => $first->year->year, 'center' => $first->center->name, 'room' => $first->room_no ?? 'Unassigned',
                'grades' => $grades, 'total' => $students->count(), 'unassigned' => !$first->room_no,'invigilators'=>$invigilators,
                'contestDate'=>$first->year->contest_date?->format('F d, Y') ?? '________________',
                'issueDate'=>$first->year->candidates_list_date?->format('F d, Y') ?? '________________',
                'examTime'=>$first->year->exam_start && $first->year->exam_end
                    ? CarbonImmutable::parse($first->year->exam_start)->format('h:i A').' - '.CarbonImmutable::parse($first->year->exam_end)->format('h:i A') : '________________'];
            $chunks = collect([$students]);
            if (in_array($type, ['candidates', 'attendance'], true)) {
                $chunks = collect(); $chunk = collect(); $used = 0;
                foreach ($students as $student) {
                    $school = $student->student_source === 'western' ? 'WESTERN INTERNATIONAL SCHOOL' : $student->school?->name_en;
                    $cost = max(1, (int) ceil(mb_strlen($student->student_name) / 32), $type === 'attendance' ? 1 : (int) ceil(mb_strlen($school ?? '') / 60));
                    if ($chunk->isNotEmpty() && ($chunk->count() >= 25 || $used + $cost > 30)) { $chunks->push($chunk); $chunk = collect(); $used = 0; }
                    $chunk->push($student); $used += $cost;
                }
                if ($chunk->isNotEmpty()) $chunks->push($chunk);
            }
            $offset = 0;
            foreach ($chunks as $index => $chunk) {
                $pages[] = $base + ['students' => $chunk->values(), 'offset' => $offset, 'part' => $index + 1, 'parts' => $chunks->count()];
                $offset += $chunk->count();
            }
        }
        return ['type' => $type, 'title' => self::TYPES[$type], 'pages' => $pages,
            'orientation' => in_array($type, ['attendance','attendance-cover','envelope'], true) ? 'portrait' : 'landscape',
            'schoolLogo' => app(ScholarshipExport::class)->reportLogo(2),
            'wmiLogo' => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')))];
    }

    public function pdf(array $data): string
    {
        if(in_array($data['type'],['seat-labels','room-plan'],true))return app(ScholarshipSeatReports::class)->pdf($data);
        $temp = storage_path('app/private/wmi-report-pdf');
        if (!is_dir($temp)) mkdir($temp, 0755, true);
        $pdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => $data['orientation'] === 'portrait' ? 'A4' : 'A4-L',
            'tempDir' => $temp, 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 8, 'margin_bottom' => 8,
            'default_font' => 'dejavusans', 'default_font_size' => 10]);
        $pdf->SetTitle('WMI - '.$data['title']);
        if ($data['type'] === 'exam-card' && count($data['pages'])) {
            foreach ($data['pages'] as $index => $page) {
                $pdf->AddPage();
                $name = 'examCardPage'.$index;
                $pdf->imageVars[$name] = app(WmiExamCards::class)->pageBytes($page);
                $pdf->Image('var:'.$name, 8, 8, 281, 194, 'png');
            }
            return $pdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
        }
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/wmi-candidate-report.css')), \Mpdf\HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(view('wmi.candidate-report-print', $data + ['pdfExport' => true])->render());
        return $pdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }
}
