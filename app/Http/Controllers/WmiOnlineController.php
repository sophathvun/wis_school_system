<?php
namespace App\Http\Controllers;

use App\Models\{WmiOnlineSetting,WmiOnlineApplication,WmiYear,WmiExamCenter,SchoolInfo};
use App\Services\WmiOnlineRegistration;
use App\Support\WmiPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Storage,DB};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WmiOnlineController
{
    public function pageData(Request $request,string $tab): array
    {
        $request->validate(['wmi_year_id'=>['nullable','integer','exists:wmi_years,id'],'status'=>['nullable',Rule::in(array_keys(WmiOnlineRegistration::STATUSES))],'q'=>['nullable','string','max:100']]);
        $years=WmiYear::orderByDesc('year')->get();$year=$request->filled('wmi_year_id')?$years->firstWhere('id',$request->integer('wmi_year_id')):$years->first();
        return ['onlineYears'=>$years,'onlineYear'=>$year,'onlineSetting'=>$year?WmiOnlineSetting::where('wmi_year_id',$year->id)->first():null,
            'onlineStatuses'=>WmiOnlineRegistration::STATUSES,
            'applications'=>$tab==='online-applications'?WmiOnlineApplication::with('year')->when($year,fn($q)=>$q->where('wmi_year_id',$year->id))->when(!$year,fn($q)=>$q->whereRaw('1=0'))
                ->when($request->filled('status'),fn($q)=>$q->where('status',$request->query('status')))
                ->when($request->filled('q'),fn($q)=>$q->where(fn($q)=>$q->where('reference','like','%'.$request->query('q').'%')->orWhere('information->student_name','like','%'.$request->query('q').'%')))
                ->latest('id')->paginate(20)->withQueryString():null];
    }
    public function settings(Request $request,WmiYear $year)
    {
        abort_unless(WmiPermissions::current('settings.online-registration.update'),403);
        $data=$request->validate(['enabled'=>['required','boolean'],'opens_at'=>['nullable','date'],'closes_at'=>['nullable','date','after:opens_at'],'instructions'=>['nullable','string','max:5000'],'payment_instructions'=>['nullable','string','max:5000']]);
        foreach(['opens_at','closes_at'] as $field)$data[$field]=filled($data[$field]??null)?\Carbon\Carbon::parse($data[$field],'Asia/Phnom_Penh')->utc():null;
        DB::transaction(function()use($year,$data){
            WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
            $setting=WmiOnlineSetting::firstOrCreate(['wmi_year_id'=>$year->id],['public_token'=>Str::random(48)]);$setting->update($data);
        });
        return back()->with('success','Online registration settings saved.');
    }
    public function qr(WmiOnlineSetting $setting)
    {
        abort_unless(WmiPermissions::current('settings.online-registration'),403);
        $renderer=new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(360),new \BaconQrCode\Renderer\Image\SvgImageBackEnd());
        return response((new \BaconQrCode\Writer($renderer))->writeString(route('wmi-public.form',$setting->public_token)),200,
            ['Content-Type'=>'image/svg+xml','Content-Disposition'=>'inline; filename="wmi-'.$setting->year->year.'-registration-qr.svg"','Cache-Control'=>'private, no-store']);
    }
    public function form(string $token)
    {
        $setting=WmiOnlineSetting::where('public_token',$token)->firstOrFail();
        return $this->publicView($setting,null,Str::random(64));
    }
    private function publicView(WmiOnlineSetting $setting,?WmiOnlineApplication $application,string $token)
    {
        return response()->view('wmi.online-public',['setting'=>$setting,'application'=>$application,'privateToken'=>$token,
            'centers'=>WmiExamCenter::where('wmi_year_id',$setting->wmi_year_id)->orderBy('location')->orderBy('name')->get(),
            'campuses'=>SchoolInfo::where('status',1)->orderBy('campus_name_en')->get(),'statuses'=>WmiOnlineRegistration::STATUSES,
            'canSubmit'=>$application?$application->status==='needs_correction':$setting->isOpen()])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');
    }
    private function submission(Request $request): array
    {
        return $request->validate(['private_token'=>['required','regex:/^[A-Za-z0-9]{64}$/'],'payment_reference'=>['required','string','max:150'],
            'receipt'=>['required','file','mimes:jpg,jpeg,png,pdf','max:10240'],'website'=>['nullable','max:0'],'consent'=>['accepted']]);
    }
    public function submit(Request $request,string $token,WmiOnlineRegistration $service)
    {
        $setting=WmiOnlineSetting::where('public_token',$token)->firstOrFail();abort_unless($setting->isOpen(),403,'Online registration is closed.');
        $data=$this->submission($request);
        $existing=WmiOnlineApplication::where('token_hash',hash('sha256',$data['private_token']))->where('wmi_year_id',$setting->wmi_year_id)->first();
        if(!$existing)$service->submit($setting,$service->information($request->all(),$setting->wmi_year_id),$request->file('receipt'),$data['payment_reference'],$data['private_token']);
        return redirect()->route('wmi-public.status',$data['private_token']);
    }
    private function privateApplication(string $token): WmiOnlineApplication
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/',$token),404);
        return WmiOnlineApplication::where('token_hash',hash('sha256',$token))->firstOrFail();
    }
    public function status(string $token)
    {
        $application=$this->privateApplication($token);$setting=WmiOnlineSetting::where('wmi_year_id',$application->wmi_year_id)->firstOrFail();
        return $this->publicView($setting,$application,$token);
    }
    public function resubmit(Request $request,string $token,WmiOnlineRegistration $service)
    {
        $application=$this->privateApplication($token);$this->submission($request);
        $setting=WmiOnlineSetting::where('wmi_year_id',$application->wmi_year_id)->firstOrFail();
        $service->submit($setting,$service->information($request->all(),$application->wmi_year_id),$request->file('receipt'),$request->input('payment_reference'),$token,$application);
        return redirect()->route('wmi-public.status',$token);
    }
    public function show(WmiOnlineApplication $application)
    {
        abort_unless(WmiPermissions::current('preliminary-round.online-applications'),403);
        return response()->view('wmi.online-review',['application'=>$application->load(['events.user','year','verifier','confirmer']),'statuses'=>WmiOnlineRegistration::STATUSES,
            'center'=>WmiExamCenter::find($application->information['wmi_exam_center_id'])])->header('Cache-Control','private, no-store');
    }
    public function receipt(WmiOnlineApplication $application)
    {
        abort_unless(WmiPermissions::current('preliminary-round.online-applications'),403);
        abort_unless(Storage::disk('local')->exists($application->receipt_path),404);
        return Storage::disk('local')->download($application->receipt_path,'payment-slip.'.pathinfo($application->receipt_path,PATHINFO_EXTENSION),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function review(Request $request,WmiOnlineApplication $application,WmiOnlineRegistration $service)
    {
        $data=$request->validate(['action'=>['required','in:verify,confirm,correction,reject'],'stage'=>['required','in:accountant,ir'],'note'=>['nullable','string','max:2000']]);
        $service->review($application,$request->user(),$data['action'],$data['stage'],$data['note']??null);
        return back()->with('success','Application review saved.');
    }
}
