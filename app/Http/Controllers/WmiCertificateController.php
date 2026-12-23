<?php

namespace App\Http\Controllers;

use App\Models\{WmiYear,WmiRegistration,WmiCertificateTemplate};
use App\Support\WmiCertificates;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class WmiCertificateController
{
    private function records(Request $request): array
    {
        $request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','award_type'=>['nullable',Rule::in(array_keys(WmiCertificateTemplate::TYPES))],
            'grade_contest'=>['nullable',Rule::in(WmiRegistrationController::GRADES)],'campus_study'=>'nullable|string|max:255','q'=>'nullable|string|max:100','per_page'=>'nullable|in:all,25,50,75,100']);
        $certificateYears=WmiYear::orderByDesc('year')->get();
        $certificateYear=$request->filled('wmi_year_id')?$certificateYears->firstWhere('id',$request->integer('wmi_year_id')):$certificateYears->first();
        if($certificateYear)$request->query->set('wmi_year_id',(string)$certificateYear->id);
        $query=WmiRegistration::with(['year','school','center'])->where('wmi_year_id',$certificateYear?->id??0)
            ->leftJoin('wmi_scores','wmi_scores.registration_id','=','wmi_registrations.id')
            ->where(fn($q)=>$q->whereNull('wmi_scores.attendance')->orWhere('wmi_scores.attendance','!=','absent'))
            ->select('wmi_registrations.*','wmi_scores.award','wmi_scores.attendance');
        $certificateCampuses=(clone $query)->reorder()->distinct()->pluck('campus_study')->filter()->sort()->values();
        if($request->filled('campus_study'))$query->where('campus_study',$request->input('campus_study'));
        if($request->filled('grade_contest'))$query->where('grade_contest',$request->input('grade_contest'));
        if($request->filled('q'))$query->where(fn($q)=>$q->where('student_name','like','%'.$request->input('q').'%')->orWhere('reference','like','%'.$request->input('q').'%')->orWhere('student_code','like','%'.$request->input('q').'%'));
        abort_if((clone $query)->count()>5000,422,'Narrow the filters to prepare up to 5,000 certificates.');
        $records=$query->orderByRaw("CASE WHEN grade_contest = 'K' THEN 0 ELSE CAST(grade_contest AS SIGNED) END")
            ->orderBy('student_name')->orderBy('wmi_registrations.id')->get();
        if($request->filled('award_type'))$records=$records->filter(fn($r)=>WmiCertificates::awardType($r->award)===$request->input('award_type'))->values();
        return compact('records','certificateYears','certificateYear','certificateCampuses');
    }

    public function pageData(Request $request): array
    {
        $data=$this->records($request);$records=$data['records'];unset($data['records']);
        $size=$request->input('per_page','25');$perPage=$size==='all'?max(1,$records->count()):(int)$size;
        $page=$size==='all'?1:max(1,min($request->integer('page',1),max(1,(int)ceil($records->count()/$perPage))));
        $certificateRows=new LengthAwarePaginator($records->forPage($page,$perPage)->values(),$records->count(),$perPage,$page,['path'=>$request->url(),'query'=>$request->query()]);
        $certificateTemplates=$data['certificateYear']?WmiCertificateTemplate::where('wmi_year_id',$data['certificateYear']->id)->get()->keyBy('award_type'):collect();
        return $data+compact('certificateRows','certificateTemplates');
    }

    public function export(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','pdf'],true),404);
        $data=$this->records($request);
        $bytes=app(WmiCertificates::class)->pdf($data['records']);
        return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>($format==='print'?'inline':'attachment').'; filename="WMI-'.$data['certificateYear']?->year.'-Certificates.pdf"','Cache-Control'=>'private, no-store']);
    }

    public function candidate(WmiRegistration $registration,string $format)
    {
        abort_unless(in_array($format,['preview','print','pdf'],true),404);
        $registration->load(['year','school']);
        $score=\Illuminate\Support\Facades\DB::table('wmi_scores')->where('registration_id',$registration->id)->first();
        $registration->setAttribute('award',$score?->award);
        $registration->setAttribute('attendance',$score?->attendance);
        $bytes=app(WmiCertificates::class)->pdf(collect([$registration]));
        return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>($format==='pdf'?'attachment':'inline').'; filename="WMI-Certificate-'.$registration->id.'.pdf"','Cache-Control'=>'private, no-store']);
    }
}
