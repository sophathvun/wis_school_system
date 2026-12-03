<?php

namespace App\Services;

use App\Models\G12ExamRecord;

class G12ExamRepeaters
{
    /** Only recorded national-exam failures qualify; enrollment repetition is unrelated. */
    public function forEnrollments($enrollments): array
    {
        if ($enrollments->isEmpty()) return [];
        $ids = $enrollments->pluck('student_id')->unique()->all();
        $codes = $enrollments->map(fn ($row) => trim((string) $row->student?->student_id))->filter()->unique()->all();
        $records = G12ExamRecord::where(function ($query) use ($ids, $codes) {
            $query->whereIn('student_id', $ids)->orWhere(fn ($q) => $q->whereNull('student_id')->whereIn('student_code', $codes));
        })->orderByDesc('academic_year')->orderByDesc('id')->get();
        $linked = $records->whereNotNull('student_id')->groupBy('student_id');
        $unlinked = $records->whereNull('student_id')->groupBy('student_code');
        $result = [];
        foreach ($enrollments as $enrollment) {
            $year = (string) $enrollment->academicYear?->academic_year;
            $prior = ($linked->get($enrollment->student_id) ?? collect())
                ->concat($unlinked->get(trim((string) $enrollment->student?->student_id)) ?? collect())
                ->filter(fn ($record) => preg_match('/^\d{4}-\d{4}$/', $record->academic_year)
                    && strcmp($record->academic_year, $year) < 0)
                ->sortByDesc(fn ($record) => $record->academic_year.'|'.str_pad((string) $record->id, 20, '0', STR_PAD_LEFT))->first();
            if (!$prior) continue;
            $grade = mb_strtoupper(trim((string) $prior->overall_grade));
            $status = mb_strtolower(trim((string) $prior->result_status));
            if (in_array($status, ['passed','absent','not_exam'], true)) continue;
            if (in_array($grade, ['A','B','C','D','E'], true)) continue;
            if ($status !== 'failed' && !in_array($grade, ['F','FAILED','ធ្លាក់'], true)) continue;
            $result[$enrollment->id] = ['record_id' => $prior->id, 'academic_year' => $prior->academic_year,
                'exam_date' => trim((string) ($prior->data['g12_exam_date'] ?? ''))];
        }
        return $result;
    }
}
