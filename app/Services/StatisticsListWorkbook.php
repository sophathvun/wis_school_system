<?php

namespace App\Services;

use App\Support\StatisticsListTemplate as Template;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class StatisticsListWorkbook
{
    private const MAIN = '18-Dec-2026';

    public function create(array $data, string $mode): string
    {
        $directory = storage_path('app/private/report-exports');
        if (!is_dir($directory)) mkdir($directory, 0750, true);
        $path = $directory.'/'.bin2hex(random_bytes(16)).'.xlsx';
        try {
            $book = new Template(resource_path('report-templates/statistics-list/'.$mode.'.xlsx'), $path);
            $book->removeFooterPictures();
            return $mode === 'campus' ? $this->campus($book, $data) : $this->central($book, $data);
        } catch (\Throwable $e) {
            if (isset($book)) $book->zip->close();
            if (is_file($path)) unlink($path);
            throw $e;
        }
    }

    private function formula(string $expression): array { return ['formula' => $expression]; }

    private function rangeLabel(array $data): string
    {
        $end = CarbonImmutable::parse($data['date'])->format('d-M-Y');
        return !empty($data['dateFrom']) ? CarbonImmutable::parse($data['dateFrom'])->format('d-M-Y').' to '.$end : $end;
    }

    private function headerRows(Template $book, string $sheet, int $end): array
    {
        $rows = [];
        for ($r = 1; $r <= $end; $r++) if ($row = $book->row($sheet, $r)) $rows[] = $row->cloneNode(true);
        return $rows;
    }

    private function groupCounts(array $class): array
    {
        $counts = array_fill(0, 6, 0);
        foreach ($class['members'] as $member) {
            $group = strtoupper(trim($member->session?->session_short_name ?? ''));
            $offset = match ($group) { 'M' => 2, 'A' => 4, default => 0 };
            $counts[$offset]++;
            if (StatisticsListReportData::female($member->student)) $counts[$offset + 1]++;
        }
        return $counts;
    }

    private function campus(Template $book, array $data): string
    {
        $sheet = 'STATISTICS'; $campus = $data['campuses']->first();
        $book->standardValueColors($sheet, ['D', 'E', 'F', 'G', 'H', 'I', 'N', 'O']);
        $date = CarbonImmutable::parse($data['date'])->format('F d, Y');
        $book->set($sheet, 'A8', $campus->campus_name_en.' Campus');
        $book->set($sheet, 'D8', 'Student Statistics for '.$this->rangeLabel($data).' — '.$data['year']->academic_year);
        $book->setFontSize($sheet, 'D8', 18);
        if (!empty($data['dateFrom'])) $book->set($sheet, 'N9', 'Period Drop-Out');
        $book->set($sheet, 'D9', 'Group I–III / Other');
        $rows = $this->headerRows($book, $sheet, 10); $merges = $book->merges($sheet, 10);
        $r = 11; $subtotals = []; $number = 0;
        foreach ($data['classes']->groupBy(fn ($c) => in_array($c['grade'], ['N', 'K1', 'K2', 'K3']) ? 'Kindergarten' : ((int) $c['grade'] <= 6 && is_numeric($c['grade']) ? 'Grade 1–6' : 'Grade 7–12 / Other')) as $category => $classes) {
            $start = $r;
            foreach ($classes as $class) {
                $values = ['A' => ++$number, 'B' => 1, 'C' => $class['label']];
                foreach ($this->groupCounts($class) as $i => $count) $values[Template::col(4 + $i)] = $count ?: null;
                $values += ['J' => $this->formula("SUM(D$r,F$r,H$r)"), 'K' => $this->formula("SUM(E$r,G$r,I$r)"),
                    'L' => $this->formula("J$r-M$r"), 'M' => $class['new'], 'N' => $class['monthly'], 'O' => $class['cumulative']];
                $rows[] = $book->copyRow($sheet, 11, $r++, $values);
            }
            $values = ['A' => $category.' Total'];
            foreach (range(4, 15) as $c) { $col = Template::col($c); $values[$col] = $this->formula('SUM('.$col.$start.':'.$col.($r - 1).')'); }
            $merges[] = "A$r:C$r"; $subtotals[] = $r;
            $rows[] = $book->copyRow($sheet, 19, $r++, $values);
        }
        $values = ['A' => 'Grand Total'];
        foreach (range(4, 15) as $c) { $col = Template::col($c); $values[$col] = $this->formula($subtotals ? 'SUM('.implode(',', array_map(fn ($n) => $col.$n, $subtotals)).')' : '0'); }
        $merges[] = "A$r:C$r";
        $rows[] = $book->copyRow($sheet, 42, $r++, $values);
        $r++;
        foreach ([['A' => 'Date: '.$date], ['A' => 'Reported by', 'L' => 'Verified by'], [], [], ['A' => $data['preparedBy']], ['A' => "Registrar's Office", 'L' => 'School Principal']] as $i => $values) $rows[] = $book->copyRow($sheet, 44 + min($i, 7), $r++, $values);
        $book->replaceRows($sheet, $rows, $merges, 'P', $r);
        $listEnd = $this->studentLists($book, $data);
        $transferEnd = $this->movements($book, $data);
        return $book->finish(['STATISTICS' => '$O$'.$r, 'Students List' => '$G$'.$listEnd, 'TRANSFER|DROP' => '$T$'.$transferEnd], 'STATISTICS');
    }

    private function studentValues($enrollment, int $index): array
    {
        return ['A' => $index, 'B' => $enrollment->student?->full_name_en ?: $enrollment->student?->full_name_kh,
            'C' => (string) ($enrollment->student?->student_id ?: $enrollment->student?->student_no),
            'D' => StatisticsListReportData::female($enrollment->student) ? 'F' : 'M',
            'E' => $enrollment->session?->session_short_name, 'F' => StatisticsListReportData::classLabel($enrollment),
            'G' => $enrollment->student_type === 'new' ? 'New' : 'Old'];
    }

    private function studentLists(Template $book, array $data): int
    {
        $sheet = 'Students List';
        $book->set($sheet, 'A4', 'Student List ('.$data['campuses']->first()->campus_name_en.' Campus)');
        $book->set($sheet, 'A5', 'Academic Year '.$data['year']->academic_year.' · '.$this->rangeLabel($data));
        $rows = $this->headerRows($book, $sheet, 6); $r = 7;
        foreach ($data['students'] as $index => $student) $rows[] = $book->copyRow($sheet, 7, $r++, $this->studentValues($student, $index + 1));
        $book->replaceRows($sheet, $rows, $book->merges($sheet, 6), 'H', $r);
        $sheet = 'Sheet1'; $rows = $this->headerRows($book, $sheet, 1); $n = 2;
        foreach ($data['students'] as $student) {
            $v = $this->studentValues($student, 0);
            $rows[] = $book->copyRow($sheet, 2, $n++, ['A' => $v['B'], 'B' => $v['C'], 'C' => $v['D'], 'D' => $v['E'], 'E' => $v['F']]);
        }
        $book->replaceRows($sheet, $rows, [], 'E', $n);
        return max(7, $r - 1);
    }

    private function movements(Template $book, array $data): int
    {
        $sheet = 'TRANSFER|DROP';
        if (!empty($data['dateFrom'])) $book->set($sheet, 'M9', 'Period Drop Out List · '.$this->rangeLabel($data));
        $rows = $this->headerRows($book, $sheet, 11);
        $end = max(12, 11 + max($data['transfers']->count(), $data['monthlyWithdrawals']->count()));
        for ($r = 12; $r <= $end; $r++) {
            $v = []; $i = $r - 12;
            if ($i >= 0 && ($t = $data['transfers']->get($i))) {
                $v = ['A' => $this->formula('ROW()-11'), 'B' => $t->student?->full_name_en, 'C' => (string) ($t->student?->student_id ?: $t->student?->student_no),
                    'D' => StatisticsListReportData::female($t->student) ? 'F' : 'M', 'E' => StatisticsListReportData::classLabel($t, 'fromGrade', 'fromClass'),
                    'F' => $t->fromSession?->session_short_name, 'G' => $t->toClass?->class_name ?: $t->toGrade?->grade,
                    'H' => $t->toSession?->session_short_name, 'I' => $t->effective_on?->format('d-M-Y'), 'J' => $t->toCampus?->campus_name_en, 'K' => $t->notes];
            }
            if ($i >= 0 && ($w = $data['monthlyWithdrawals']->get($i))) {
                $v += ['M' => $this->formula('ROW()-11'), 'N' => $w->student?->full_name_en, 'O' => (string) ($w->student?->student_id ?: $w->student?->student_no),
                    'P' => StatisticsListReportData::female($w->student) ? 'F' : 'M', 'Q' => $w->schoolClass?->class_name ?: $w->grade?->grade,
                    'R' => $w->effective_on?->format('d-M-Y'), 'S' => $w->reason, 'T' => $w->notes];
            }
            $rows[] = $book->copyRow($sheet, 14, $r, $v);
        }
        $book->replaceRows($sheet, $rows, $book->merges($sheet, 11), 'T', $end);
        foreach ([1 => 'A11:K'.$end, 2 => 'M11:T'.$end] as $id => $range) {
            $path = 'xl/tables/table'.$id.'.xml'; $doc = Template::xml($book->zip->getFromName($path));
            $doc->documentElement->setAttribute('ref', $range);
            foreach ($doc->getElementsByTagName('autoFilter') as $filter) $filter->setAttribute('ref', $range);
            foreach (iterator_to_array($doc->getElementsByTagName('calculatedColumnFormula')) as $f) $f->parentNode->removeChild($f);
            $book->zip->addFromString($path, $doc->saveXML());
        }
        return $end;
    }

    private function central(Template $book, array $data): string
    {
        $sheet = self::MAIN;
        $book->standardValueColors($sheet, ['F', 'G', 'H', 'I', 'J', 'K', 'S', 'T']);
        $book->set($sheet, 'B8', 'Student Statistics for Academic Year '.$data['year']->academic_year);
        $book->set($sheet, 'B9', $this->rangeLabel($data));
        if (!empty($data['dateFrom'])) $book->set($sheet, 'S10', 'Period Drop-Out');
        $book->set($sheet, 'F10', 'Group I–III / Other');
        $rows = $this->headerRows($book, $sheet, 11); $merges = $book->merges($sheet, 11);
        $r = 12; $subtotals = []; $references = []; $categories = ['kindergarten' => [], 'primary' => [], 'secondary' => []];
        foreach ($data['campuses'] as $campus) {
            $first = $r; $classNumber = 0;
            $classes = $data['classes']->where('campus_id', $campus->id);
            foreach ($classes->groupBy('grade') as $grade => $group) {
                $gradeFirst = $r; $gradeLast = $r + $group->count() - 1;
                $references[$campus->id][(string) $grade] = [$gradeFirst, $gradeLast];
                foreach ($group as $class) {
                    $values = ['C' => ++$classNumber, 'D' => 1, 'E' => $class['label']];
                    if ($r === $first) $values['B'] = $campus->campus_name_en;
                    foreach ($this->groupCounts($class) as $i => $count) $values[Template::col(6 + $i)] = $count ?: null;
                    $values += ['L' => $this->formula("SUM(F$r,H$r,J$r)"), 'M' => $this->formula("SUM(G$r,I$r,K$r)"),
                        'P' => $this->formula("L$r-R$r"), 'R' => $class['new'], 'S' => $class['monthly'], 'T' => $class['cumulative']];
                    if ($r === $gradeFirst) foreach (['N' => 'L', 'O' => 'M', 'Q' => 'P'] as $target => $source) $values[$target] = $this->formula("SUM($source$gradeFirst:$source$gradeLast)");
                    $category = in_array((string) $grade, ['N', 'K1', 'K2', 'K3']) ? 'kindergarten' : (is_numeric($grade) && (int) $grade <= 6 ? 'primary' : 'secondary');
                    $categories[$category][] = $r;
                    $rows[] = $book->copyRow($sheet, 12, $r++, $values);
                }
                if ($gradeLast > $gradeFirst) foreach (['N', 'O', 'Q'] as $col) $merges[] = "$col$gradeFirst:$col$gradeLast";
            }
            if ($r === $first) $rows[] = $book->copyRow($sheet, 12, $r++, ['B' => $campus->campus_name_en, 'E' => null]);
            if ($r - 1 > $first) $merges[] = 'B'.$first.':B'.($r - 1);
            $values = ['C' => 'S Total']; $merges[] = "C$r:E$r";
            foreach (range(6, 20) as $c) { $col = Template::col($c); $values[$col] = $this->formula("SUM($col$first:$col".($r - 1).')'); }
            $subtotals[$campus->id] = $r;
            $rows[] = $book->copyRow($sheet, 43, $r++, $values);
        }
        $totalRow = $r; $values = ['B' => 'Grand Total']; $merges[] = "B$r:E$r";
        foreach (range(6, 20) as $c) { $col = Template::col($c); $values[$col] = $this->formula($subtotals ? 'SUM('.implode(',', array_map(fn ($n) => $col.$n, $subtotals)).')' : '0'); }
        $rows[] = $book->copyRow($sheet, 459, $r++, $values);
        foreach ([['B' => 'Phnom Penh, '.CarbonImmutable::parse($data['date'])->format('F d, Y')], ['B' => 'Prepared by', 'M' => 'Approved by'], [], [], ['B' => $data['preparedBy']], ['B' => "Registrar's Office"]] as $i => $values) $rows[] = $book->copyRow($sheet, 461 + $i, $r++, $values);
        $book->replaceRows($sheet, $rows, $merges, 'T', $r);
        $this->centralSummary($book, $data, $references, $subtotals, $totalRow);
        $this->centralHistory($book, $data, $categories, $totalRow);
        return $book->finish([self::MAIN => '$T$'.$r], self::MAIN, CarbonImmutable::parse($data['date'])->format('d-M-Y'));
    }

    private function mainSum(array $rows, string $column): array
    {
        return $this->formula($rows ? 'SUM('.implode(',', array_map(fn ($r) => "'".self::MAIN."'!$column$r", $rows)).')' : '0');
    }

    private function centralSummary(Template $book, array $data, array $references, array $subtotals, int $totalRow): void
    {
        // Keep the template's two grade panels and monthly comparison layout.
        $sheet = 'Report St.';
        $campuses = $data['campuses']->values();
        if ($campuses->count() > 15) {
            $this->expandedCentralSummary($book, $data, $references, $subtotals);
            return;
        }
        $oldCodes = []; $historical = [];
        for ($r = 7; $r <= 21; $r++) {
            $oldCodes[$r] = $book->value($sheet, 'C'.$r);
            foreach (['F', 'G', 'H', 'I', 'J', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'BV'] as $col) $historical[$oldCodes[$r]][$col] = $book->value($sheet, $col.$r);
        }
        $ordered = collect();
        foreach ($oldCodes as $code) { $campus = $campuses->first(fn ($c) => strtoupper(StatisticsListReportData::campusCode($c)) === strtoupper($code)); if ($campus) $ordered->push($campus); }
        foreach ($campuses as $campus) if (!$ordered->contains('id', $campus->id)) $ordered->push($campus);
        $monthColumn = [9 => 'F', 10 => 'G', 11 => 'H', 12 => 'I', 1 => 'J', 2 => 'M', 3 => 'N', 4 => 'O', 5 => 'P', 6 => 'Q', 7 => 'R', 8 => 'S'][(int) substr($data['date'], 5, 2)];
        foreach (range(7, 21) as $r) {
            $campus = $ordered->get($r - 7); $lower = $r + 19;
            $code = $campus ? StatisticsListReportData::campusCode($campus) : '';
            foreach (['B', 'C', 'D', 'E', 'K', 'L', 'V', 'W', 'BC', 'BD'] as $col) $book->set($sheet, $col.$r, null);
            foreach (['V', 'W'] as $col) $book->set($sheet, $col.$lower, null);
            // Historical monthly inputs are retained only for their original campus and year.
            foreach (['F', 'G', 'H', 'I', 'J', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'BV'] as $col) {
                $value = $data['year']->academic_year === '2026-2027' ? ($historical[$code][$col] ?? null) : null;
                $book->set($sheet, $col.$r, is_numeric($value) ? (int) $value : $value);
            }
            if ($campus) {
                foreach (['B', 'V', 'BC'] as $col) $book->set($sheet, $col.$r, $r - 6);
                foreach (['C', 'W'] as $col) $book->set($sheet, $col.$r, $code);
                $book->set($sheet, 'BD'.$r, $campus->campus_name_en);
                $book->set($sheet, 'V'.$lower, $r - 6); $book->set($sheet, 'W'.$lower, $code);
                $book->set($sheet, $monthColumn.$r, $this->formula("'".self::MAIN."'!L".$subtotals[$campus->id]));
                $book->set($sheet, ((int) substr($data['date'], 5, 2) >= 9 || (int) substr($data['date'], 5, 2) <= 1 ? 'E' : 'L').$r, $data['classes']->where('campus_id', $campus->id)->count());
                $grades = $data['classes']->where('campus_id', $campus->id)->pluck('grade')->unique()->values();
                $book->set($sheet, ((int) substr($data['date'], 5, 2) >= 9 || (int) substr($data['date'], 5, 2) <= 1 ? 'D' : 'K').$r, $grades->isNotEmpty() ? $grades->first().' to '.$grades->last() : null);
            }
            foreach (['N', 'K1', 'K2', 'K3', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'] as $index => $grade) {
                $range = $campus ? ($references[$campus->id][$grade] ?? null) : null;
                if ($index < 9) { $targetRow = $r; $col = 24 + $index * 3 + ($index >= 4 ? 3 : 0); }
                else { $targetRow = $lower; $col = $grade === '6' ? 24 : 30 + ((int) $grade - 7) * 3; }
                foreach (['L', 'M'] as $i => $source) $book->set($sheet, Template::col($col + $i).$targetRow, $range ? $this->formula("SUM('".self::MAIN."'!$source{$range[0]}:$source{$range[1]})") : 0);
                $book->set($sheet, Template::col($col + 2).$targetRow, $range ? $this->formula("COUNTA('".self::MAIN."'!E{$range[0]}:E{$range[1]})") : 0);
                $book->set($sheet, Template::col(57 + $index).$r, $range ? $this->formula("SUM('".self::MAIN."'!L{$range[0]}:L{$range[1]})") : 0);
            }
        }
        $book->set($sheet, 'B5', 'AY : '.$data['year']->academic_year.' · '.$data['date']);
        foreach (['BC2', 'V4'] as $cell) $book->set($sheet, $cell, 'Student Statistics by Grade All Campuses (AY: '.$data['year']->academic_year.')');
        $book->set($sheet, 'V44', $data['date']);
        // The template contains primary totals referring to grade 6 in its lower panel.
        foreach (range(7, 21) as $r) {
            $lower = $r + 19;
            foreach (['AA' => ['AM', 'AP', 'AS', 'AV', 'AY', 'X'], 'AB' => ['AN', 'AQ', 'AT', 'AW', 'AZ', 'Y'], 'AC' => ['AO', 'AR', 'AU', 'AX', 'BA', 'Z']] as $target => $sources) {
                $refs = []; foreach ($sources as $i => $col) $refs[] = $col.($i === 5 ? $lower : $r);
                $book->set($sheet, $target.$lower, $this->formula('SUM('.implode(',', $refs).')'));
            }
        }
    }

    private function expandedCentralSummary(Template $book, array $data, array $references, array $subtotals): void
    {
        $sheet = 'Report St.'; $campuses = $data['campuses']->values(); $count = $campuses->count();
        $topTotal = 7 + $count; $lowerStart = $topTotal + 4; $lowerTotal = $lowerStart + $count;
        $book->set($sheet, 'B5', 'AY : '.$data['year']->academic_year.' · '.$data['date']);
        foreach (['BC2', 'V4'] as $cell) $book->set($sheet, $cell, 'Student Statistics by Grade All Campuses (AY: '.$data['year']->academic_year.')');
        $rows = $this->headerRows($book, $sheet, 6); $merges = $book->merges($sheet, 6); $lowerRows = [];
        $month = (int) substr($data['date'], 5, 2);
        $monthColumn = [9 => 'F', 10 => 'G', 11 => 'H', 12 => 'I', 1 => 'J', 2 => 'M', 3 => 'N', 4 => 'O', 5 => 'P', 6 => 'Q', 7 => 'R', 8 => 'S'][$month];
        foreach ($campuses as $i => $campus) {
            $r = 7 + $i; $lower = $lowerStart + $i; $code = StatisticsListReportData::campusCode($campus);
            $v = ['B' => $i + 1, 'C' => $code, 'V' => $i + 1, 'W' => $code, 'BC' => $i + 1, 'BD' => $campus->campus_name_en];
            $lv = ['V' => $i + 1, 'W' => $code];
            $v[$monthColumn] = $this->formula("'".self::MAIN."'!L".$subtotals[$campus->id]);
            $v[$month >= 9 || $month <= 1 ? 'E' : 'L'] = $data['classes']->where('campus_id', $campus->id)->count();
            if ($data['year']->academic_year === '2026-2027') foreach (range(7, 21) as $sourceRow) {
                if ($book->value($sheet, 'C'.$sourceRow) !== $code) continue;
                foreach (['F', 'G', 'H', 'I', 'J', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'BV'] as $col) {
                    if ($col === $monthColumn) continue;
                    $value = $book->value($sheet, $col.$sourceRow);
                    if ($value !== null) $v[$col] = is_numeric($value) ? (int) $value : $value;
                }
            }
            foreach (['N', 'K1', 'K2', 'K3', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'] as $index => $grade) {
                $range = $references[$campus->id][$grade] ?? null;
                $col = $index < 9 ? 24 + $index * 3 + ($index >= 4 ? 3 : 0) : ($grade === '6' ? 24 : 30 + ((int) $grade - 7) * 3);
                $target = [];
                foreach (['L', 'M'] as $j => $source) $target[Template::col($col + $j)] = $range ? $this->formula("SUM('".self::MAIN."'!$source{$range[0]}:$source{$range[1]})") : 0;
                $target[Template::col($col + 2)] = $range ? $this->formula("COUNTA('".self::MAIN."'!E{$range[0]}:E{$range[1]})") : 0;
                if ($index < 9) $v += $target; else $lv += $target;
                $v[Template::col(57 + $index)] = $range ? $this->formula("SUM('".self::MAIN."'!L{$range[0]}:L{$range[1]})") : 0;
            }
            foreach (range(0, 2) as $offset) {
                $cells = []; foreach ([24, 27, 30, 33] as $col) $cells[] = Template::col($col + $offset).$r;
                $v[Template::col(36 + $offset)] = $this->formula('SUM('.implode(',', $cells).')');
                $cells = []; foreach ([39, 42, 45, 48, 51] as $col) $cells[] = Template::col($col + $offset).$r;
                $cells[] = Template::col(24 + $offset).$lower;
                $lv[Template::col(27 + $offset)] = $this->formula('SUM('.implode(',', $cells).')');
                $cells = []; foreach ([30, 33, 36, 39, 42, 45] as $col) $cells[] = Template::col($col + $offset).$lower;
                $lv[Template::col(48 + $offset)] = $this->formula('SUM('.implode(',', $cells).')');
                $lv[Template::col(51 + $offset)] = $this->formula('SUM('.Template::col(36 + $offset).$r.','.Template::col(27 + $offset).$lower.','.Template::col(48 + $offset).$lower.')');
            }
            $v['BU'] = $this->formula("SUM(BE$r:BT$r)"); $v['BW'] = $this->formula("BU$r-BV$r");
            $rows[] = $book->copyRow($sheet, 7, $r, $v);
            $lowerRows[] = $book->copyRow($sheet, 26, $lower, $lv);
        }
        $v = ['B' => 'Grand Total', 'V' => 'Grand Total', 'BC' => 'Grand Total'];
        foreach (array_merge(range(5, 19), range(24, 53), range(57, 75)) as $c) {
            if ($c === 11) continue;
            $col = Template::col($c); $v[$col] = $this->formula("SUM({$col}7:$col".($topTotal - 1).')');
        }
        $rows[] = $book->copyRow($sheet, 22, $topTotal, $v);
        foreach (['B' => 'C', 'V' => 'W', 'BC' => 'BD'] as $a => $b) $merges[] = "$a$topTotal:$b$topTotal";
        foreach ([24, 25] as $source) {
            $targetRow = $topTotal + $source - 22; $v = [];
            foreach ($book->row($sheet, $source)->childNodes as $cell) {
                if (!$cell instanceof \DOMElement) continue;
                $col = preg_replace('/\d/', '', $cell->getAttribute('r'));
                if ($cell->getElementsByTagName('f')->length === 0) $v[$col] = $book->value($sheet, $col.$source);
            }
            if ($source === 25) $v['B'] = $data['date'];
            $rows[] = $book->copyRow($sheet, $source, $targetRow, $v);
            foreach ($book->merges($sheet, $source) as $merge) if (preg_match('/^([A-Z]+)'.$source.':([A-Z]+)'.$source.'$/', $merge, $m)) $merges[] = $m[1].$targetRow.':'.$m[2].$targetRow;
        }
        $rows = array_merge($rows, $lowerRows); $v = ['V' => 'Grand Total'];
        foreach (range(24, 53) as $c) { $col = Template::col($c); $v[$col] = $this->formula("SUM($col$lowerStart:$col".($lowerTotal - 1).')'); }
        $rows[] = $book->copyRow($sheet, 41, $lowerTotal, $v); $merges[] = "V$lowerTotal:W$lowerTotal";
        $rows[] = $book->copyRow($sheet, 43, $lowerTotal + 2, ['V' => "Registrar's Office"]);
        $rows[] = $book->copyRow($sheet, 44, $lowerTotal + 3, ['V' => $data['date']]);
        $book->replaceRows($sheet, $rows, $merges, 'BW', $lowerTotal + 3);
    }

    private function centralHistory(Template $book, array $data, array $categories, int $totalRow): void
    {
        foreach (['Dropped Out', 'Dropped Out (2)'] as $sheet) {
            foreach (range(3, 10) as $c) {
                $col = Template::col($c);
                if ($book->value($sheet, $col.'2') !== $data['year']->academic_year) continue;
                $book->set($sheet, $col.'3', $this->formula("'".self::MAIN."'!L$totalRow"));
                $dropRow = $sheet === 'Dropped Out' ? 5 : 6;
                $book->set($sheet, $col.$dropRow, $this->formula("'".self::MAIN."'!T$totalRow"));
                if ($sheet === 'Dropped Out (2)') {
                    $book->set($sheet, $col.'5', $this->formula("'".self::MAIN."'!R$totalRow"));
                    $book->set($sheet, $col.'7', $data['students']->where('enrollment_status', 'graduated')->count());
                }
            }
        }
        $sheet = 'Report ST. BL.';
        // Update only the selected year's historical comparison column.
        foreach (range(1, 39) as $c) foreach ([4 => 6, 11 => 13, 18 => 20, 25 => 27, 32 => 34] as $header => $first) {
            $col = Template::col($c);
            if ($book->value($sheet, $col.$header) !== $data['year']->academic_year) continue;
            foreach (array_values($categories) as $i => $rows) $book->set($sheet, $col.($first + $i), $this->mainSum($rows, 'L'));
        }
        $monthCol = Template::col(((int) substr($data['date'], 5, 2) + 3) % 12 + 2);
        foreach (array_values($categories) as $i => $rows) $book->set($sheet, $monthCol.(45 + $i), $this->mainSum($rows, 'L'));
        $book->set($sheet, 'S41', $data['date']);
        $book->set($sheet, 'A43', 'Student Statistics (AY: '.$data['year']->academic_year.')');
    }
}
