<?php
namespace App\Http\Controllers;

use App\Models\{AcademicYear,StudentCouncilMember,StudentCouncilCertificate,StudentCouncilCertificateSetting,StudentCouncilCertificateTemplate};
use App\Services\StudentCouncilCertificates;
use App\Support\{StudentCouncilAccess,StudentCouncilCertificateLayout,G9CertificatePdfLayout};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\{Rule,ValidationException};

class StudentCouncilCertificateController
{
    private function query(Request $request,string $action,bool $filtered=true)
    {
        $ids=StudentCouncilAccess::campuses($request,$action);abort_unless($ids,403);
        $request->validate(['academic_year_id'=>['required','integer',Rule::exists('tb_academic_year','id')->where('period_type','regular')->whereNull('deleted_at')],'campus_id'=>'nullable|integer|min:1','leadership_position'=>'nullable|string|max:150','student_id'=>'nullable|integer|min:1','certificate_member_id'=>'nullable|integer|min:1','include_frame'=>'nullable|in:0,1']);
        if($request->filled('campus_id'))abort_unless(in_array($request->integer('campus_id'),$ids,true),403);
        return StudentCouncilMember::whereHas('enrollment',function($query)use($request,$ids,$filtered){$query->whereIn('campus_id',$ids)->where('academic_year_id',$request->integer('academic_year_id'));if($filtered&&$request->filled('campus_id'))$query->where('campus_id',$request->integer('campus_id'));if($filtered&&$request->filled('student_id'))$query->where('student_id',$request->integer('student_id'));})
            ->when($filtered&&$request->filled('leadership_position'),fn($query)=>$query->where('leadership_position',$request->input('leadership_position')))
            ->with(['certificate','enrollment.student','enrollment.campus','enrollment.academicYear','enrollment.grade','enrollment.schoolClass','enrollment.session','enrollment.schoolGroup'])->leadershipOrder();
    }
    private function redirect(Request $request)
    {
        return redirect()->route('student-council.index',['tab'=>'certificates']+$request->only(['academic_year_id','campus_id','leadership_position','student_id','certificate_member_id','include_frame']));
    }
    public function saveSettings(Request $request)
    {
        $query=$this->query($request,'certificates',false);
        $data=$request->validate(['action'=>'required|in:save,assign','settings_version'=>'required|integer|min:0','given_date'=>'required|date_format:Y-m-d','number_prefix'=>'required|string|max:20|regex:/^[A-Za-z0-9-]+$/','given_location'=>'required|string|max:250']);
        $count=DB::transaction(function()use($data,$query,$request){
            $year=AcademicYear::whereKey($request->integer('academic_year_id'))->lockForUpdate()->firstOrFail();
            $setting=StudentCouncilCertificateSetting::where('academic_year_id',$year->id)->lockForUpdate()->first();
            abort_unless(($setting?->version??0)===(int)$data['settings_version'],409,'Certificate settings changed. Reload before saving.');
            if($setting&&$setting->number_prefix!==$data['number_prefix']&&StudentCouncilCertificate::where('setting_id',$setting->id)->exists())throw ValidationException::withMessages(['number_prefix'=>'Keep the current prefix after certificate numbers have been assigned.']);
            if(StudentCouncilCertificateSetting::where('number_prefix',$data['number_prefix'])->where('academic_year_id','!=',$year->id)->exists())throw ValidationException::withMessages(['number_prefix'=>'This prefix is used by another academic year. Choose a different prefix.']);
            $setting??=new StudentCouncilCertificateSetting(['academic_year_id'=>$year->id]);$setting->fill(collect($data)->only('given_date','number_prefix','given_location')->all());$setting->version=(int)$data['settings_version']+1;$setting->save();
            if($data['action']==='save')return 0;
            $members=$query->get();if($members->isEmpty())throw ValidationException::withMessages(['academic_year_id'=>'No council members match the selected filters.']);
            if($members->contains(fn($member)=>blank($member->enrollment?->student?->full_name_en)))throw ValidationException::withMessages(['student_id'=>'Enter an English name for each member before assigning certificate numbers.']);
            // One sequence per academic year; screen filters must not give a later position 001.
            $sequence=(int)StudentCouncilCertificate::where('setting_id',$setting->id)->max('sequence');$count=0;
            foreach($members as $member){
                if($member->certificate)continue;
                $sequence++;StudentCouncilCertificate::create(['member_id'=>$member->id,'setting_id'=>$setting->id,'sequence'=>$sequence,'certificate_number'=>$setting->number_prefix.str_pad((string)$sequence,3,'0',STR_PAD_LEFT)]);$count++;
            }
            return $count;
        });
        return $this->redirect($request)->with('success',$data['action']==='assign'?"Assigned {$count} new certificate number(s).":'Certificate settings saved.');
    }
    public function saveTemplate(Request $request)
    {
        abort_unless(StudentCouncilAccess::campuses($request,'certificate-template'),403);
        $data=$request->validate(['template_data'=>'required|json|max:30000','template_version'=>'required|integer|min:1']);
        $layout=Validator::make(json_decode($data['template_data'],true)??[],StudentCouncilCertificateLayout::rules())->validate();
        DB::transaction(function()use($data,$layout){$template=StudentCouncilCertificateTemplate::whereKey(1)->lockForUpdate()->firstOrFail();abort_unless($template->version===(int)$data['template_version'],409,'The certificate template changed. Reload before saving.');$template->update(['layout'=>StudentCouncilCertificateLayout::resolve($layout),'version'=>$template->version+1]);});
        return $this->redirect($request)->with('success','Student Council certificate template saved.');
    }
    public function report(Request $request,StudentCouncilCertificates $service)
    {
        $request->validate(['format'=>'required|in:print,pdf']);$pdfMode=$request->input('format')==='pdf';
        $query=$this->query($request,$pdfMode?'export':'print');
        if($request->filled('certificate_member_id'))$query->whereKey($request->integer('certificate_member_id'));
        $members=$query->get();abort_if($members->isEmpty(),404,'No council members match these filters.');
        $settings=StudentCouncilCertificateSetting::where('academic_year_id',$request->integer('academic_year_id'))->first();
        if(!$settings?->given_date||$members->contains(fn($member)=>!$member->certificate))throw ValidationException::withMessages(['certificates'=>'Save the Given Date and assign certificate numbers before printing.']);
        $layout=StudentCouncilCertificateLayout::resolve(StudentCouncilCertificateTemplate::find(1)?->layout);
        $values=$members->map(fn($member)=>$service->values($member,$settings));$includeFrame=$request->boolean('include_frame');
        $data=compact('layout','values','includeFrame','pdfMode');
        if(!$pdfMode)return response()->view('student-council.certificate-print',$data)->header('Cache-Control','private, no-store');
        $html=view('student-council.certificate-print',$data)->render();
        $temp=storage_path('app/private/council-certificate-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=\Barryvdh\DomPDF\Facade\Pdf::loadHTML(G9CertificatePdfLayout::prepareHtml($html,210),'UTF-8')->setPaper('a4','portrait')->setOptions(['isRemoteEnabled'=>false,'isFontSubsettingEnabled'=>true,'tempDir'=>$temp,'fontDir'=>$temp,'fontCache'=>$temp,'chroot'=>[public_path(),resource_path('css'),$temp]]);
        G9CertificatePdfLayout::configure($pdf->getDomPDF());
        return response($pdf->output(),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="Student-Council-Certificates.pdf"','Cache-Control'=>'private, no-store']);
    }
}
