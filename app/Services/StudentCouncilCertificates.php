<?php
namespace App\Services;

use App\Models\{AcademicYear,StudentCouncilCertificate,StudentCouncilCertificateSetting,StudentCouncilCertificateTemplate,StudentCouncilPosition};
use App\Support\{StudentCouncilAccess,StudentCouncilCertificateLayout,StudentCouncilMemberReport};
use Illuminate\Http\Request;

class StudentCouncilCertificates
{
    private $positions;
    public static function prefix(?string $year): string
    {
        preg_match_all('/\d{4}/',$year??'',$matches);return 'SCL'.implode('-',array_map(fn($year)=>substr($year,-2),$matches[0])).'-';
    }
    public function values($member,?StudentCouncilCertificateSetting $settings): array
    {
        $this->positions??=StudentCouncilPosition::withTrashed()->orderByDesc('id')->get()->unique('name_en');
        $date=$settings?->given_date;$row=$member?app(StudentCouncilMemberReport::class)->rows(collect([$member]),$this->positions)->first():null;
        return ['student_name'=>$row?mb_strtoupper($row['name_en']??''):'STUDENT NAME','student_name_kh'=>$row['name_kh']??'','student_id'=>$row['student_id']??'',
            'position'=>$row['position_en']??'[Leadership Position]','position_kh'=>$row['position_kh']??'','academic_year'=>$row['academic_year']??'[Academic Year]',
            'campus'=>$row['campus']??'','class'=>$row['grade_group']??'','service_from'=>$row['from']??'','service_to'=>$row['to']??'',
            'certificate_number'=>$member?->certificate?->certificate_number??'Not assigned','given_day'=>$date?->format('jS')??'[day]','given_month'=>$date?->format('F')??'[month]','given_year'=>$date?->format('Y')??'[year]',
            'given_date'=>$date?->format('d-M-Y')??'[Given Date]','given_location'=>$settings?->given_location??'the Institute of Technology of Cambodia, Phnom Penh, Cambodia'];
    }
    public function payload(Request $request,$query): array
    {
        $request->validate(['certificate_member_id'=>'nullable|integer|min:1','include_frame'=>'nullable|in:0,1']);
        $year=$request->integer('academic_year_id');$settings=$year?StudentCouncilCertificateSetting::where('academic_year_id',$year)->first():null;
        $template=StudentCouncilCertificateTemplate::find(1);
        $preview=null;if($year){$previewQuery=(clone $query)->with('certificate');if($request->filled('certificate_member_id'))$previewQuery->whereKey($request->integer('certificate_member_id'));$preview=$previewQuery->first();if($request->filled('certificate_member_id'))abort_unless($preview,404);}
        return ['settings'=>$settings,'layout'=>StudentCouncilCertificateLayout::resolve($template?->layout),'template_version'=>$template?->version??1,
            'values'=>$this->values($preview,$settings),'preview'=>$preview,'canManage'=>(bool)StudentCouncilAccess::campuses($request,'certificates'),'canEditTemplate'=>(bool)StudentCouncilAccess::campuses($request,'certificate-template'),
            'prefix'=>$settings?->number_prefix??self::prefix(AcademicYear::find($year)?->academic_year)];
    }
}
