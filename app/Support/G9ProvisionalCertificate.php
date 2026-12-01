<?php

namespace App\Support;

use App\Models\{BrandingSetting, G9ExamCandidate};
use App\Services\G9CertificateTracking;
use Illuminate\Support\Facades\{DB, Storage};

class G9ProvisionalCertificate
{
    public static function locationHeading(?string $location): string
    {
        $location = trim(str_replace(["\u{200B}", "\u{FEFF}"], '', $location ?? ''));
        $name = trim(preg_replace('/^(?:រាជធានី|ខេត្ត)\s*[:៖]?\s*/u', '', $location));
        if ($name === '') return '';
        if (preg_match('/^(?:ភ្នំពេញ|phnom\s*penh)$/iu', $name)) return 'រាជធានីភ្នំពេញ';
        return 'ខេត្ត' . $name;
    }

    public function data(G9ExamCandidate $candidate, G9CertificateTracking $tracking): array
    {
        $candidate->loadMissing(['campus', 'academicYear', 'certificateTracking', 'certificateNumber']);
        $data = $candidate->data ?? [];
        $settings = json_decode(DB::table('tb_g9_exam_year_setting')->where('academic_year_id', $candidate->academic_year_id)->value('data') ?? '{}', true) ?: [];
        $center = trim((string) ($data['exam_center'] ?? ''));
        $config = collect($settings['report_centers'] ?? [])->first(fn ($row) => trim((string) ($row['exam_center'] ?? '')) === $center, []);
        $effective = G9ExamCenterSettings::resolve($settings, $center);
        $state = $tracking->state($candidate);
        // Empty center values must not hide the year default or campus province.
        $location = trim((string) ($config['location'] ?? ''));
        if ($location === '') $location = trim((string) ($settings['date_location'] ?? ''));
        if ($location === '' && $candidate->campus?->address_province_id) {
            $location = trim((string) $candidate->campus->addressProvince?->province_name_kh);
        }
        if ($location === '' && preg_match('/ភ្នំពេញ|phnom\s*penh/iu', $center)) {
            $location = 'ភ្នំពេញ';
        }
        $school = $candidate->campus?->school_name_kh ?: ($data['school_name'] ?? 'សាលាវេស្ទើនអន្តរជាតិ');
        $issueDate = $state['certificate_date'] ?? null;
        $historicalDate = filled($issueDate) && $issueDate !== ($effective['certDate_iso'] ?? null);
        $issueDate = $issueDate ?: ($effective['certDate_iso'] ?? '');
        $solar = $historicalDate ? '' : ($effective['certDate'] ?? '');
        if ($issueDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $issueDate)) {
            [$day, $month, $year] = explode(' ', G9CandidateReport::khmerDate($issueDate));
            $solar = trim($location . ' ថ្ងៃទី' . $day . ' ខែ' . $month . ' ឆ្នាំ' . $year);
        }
        // Read branding without creating a default settings row during printing.
        $branding = BrandingSetting::query()->first();
        $watermark = $this->image($branding?->report_logo_2_path ?: $branding?->report_logo_1_path ?: $candidate->campus?->logo_path);

        return [
            'student_code' => $candidate->student_code,
            'name' => $candidate->name_kh ?: $candidate->name_en,
            'number' => $state['number'] ?? '',
            'school' => $school,
            'location' => $location,
            'gender' => ['male'=>'ប្រុស', 'female'=>'ស្រី', 'm'=>'ប្រុស', 'f'=>'ស្រី'][mb_strtolower(trim($data['gender'] ?? ''))] ?? ($data['gender'] ?? ''),
            'dob' => $this->date($data['date_of_birth'] ?? ''),
            'birthplace' => $data['place_of_birth'] ?? '',
            'father' => $data['father_name'] ?? '',
            'mother' => $data['mother_name'] ?? '',
            'exam_date' => G9CandidateReport::khmerDate($data['exam_date'] ?? null),
            'exam_center' => $center,
            'room' => G9CandidateReport::roomHeading((string) ($data['room_number'] ?? '')),
            'seat' => G9CandidateReport::digits((string) ($data['seat_number'] ?? '')),
            'mention' => G9ScoreSummary::calculate($data)['grade'] ?? '',
            'photo' => $this->image($candidate->photo_path),
            'watermark' => $watermark,
            'solar' => $solar,
            'issue_date' => $issueDate,
            'lunar' => $historicalDate ? '' : ($effective['k_certDate'] ?? ''),
            'notes' => [
                'វិញ្ញាបនបត្រនេះប្រើបានល្គិកណា គ្មានការកោសលុប ឬសរសេរបន្ថែម។',
                'វិញ្ញាបនបត្រនេះពុំមានចេញជូនជាលើកទី ២ ទេ។',
            ],
        ];
    }

    private function date(?string $date): string
    {
        if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return $date ?? '';
        return G9CandidateReport::khmerDate($date);
    }

    private function image(?string $relative): ?string
    {
        if (!$relative) return null;
        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $path = realpath($disk->path($relative));
        if (!$root || !$path || !str_starts_with(strtolower($path), strtolower($root . DIRECTORY_SEPARATOR)) || !is_file($path)) return null;
        $mime = mime_content_type($path);
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/svg+xml'], true)) return null;
        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
    }
}
