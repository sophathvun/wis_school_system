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
        $request->validate(['per_page'=>'nullable|in:15,all,25,50,75,100']);
        $applications=null;
        if($tab==='online-applications'){
            $query=$this->applicationQuery($request)->latest('id');$size=(string)$request->input('per_page','25');
            $applications=$query->paginate($size==='all'?max(1,(clone $query)->count()):(int)$size,['*'],'page',$size==='all'?1:null)->withQueryString();
        }
        $result=['onlineYears'=>$years,'onlineYear'=>$year,'onlineSetting'=>$year?WmiOnlineSetting::where('wmi_year_id',$year->id)->first():null,
            'onlineStatuses'=>WmiOnlineRegistration::STATUSES,
            'applications'=>$applications];
        $result['onlineDuplicateMatches']=\App\Support\WmiOnlineDuplicateReview::matches($result['applications']?->getCollection()??collect());
        return $result;
    }
    public function applicationQuery(Request $request)
    {
        $request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','status'=>['nullable',Rule::in(array_keys(WmiOnlineRegistration::STATUSES))],'contact_status'=>'nullable|in:pending,completed','q'=>'nullable|string|max:100']);
        $year=$request->filled('wmi_year_id')?$request->integer('wmi_year_id'):WmiYear::orderByDesc('year')->value('id');
        return WmiOnlineApplication::with(['year','contactRecorder'])->where('wmi_year_id',$year)
            ->when($request->input('contact_status')==='pending',fn($q)=>$q->where('status','confirmed')->whereNull('confirmation_contact'))
            ->when($request->input('contact_status')==='completed',fn($q)=>$q->where('status','confirmed')->whereIn('confirmation_contact',array_keys(WmiOnlineApplication::CONTACT_METHODS)))
            ->when($request->filled('status'),fn($q)=>$q->where('status',$request->query('status')))
            ->when($request->filled('q'),fn($q)=>$q->where(fn($q)=>$q->where('reference','like','%'.$request->query('q').'%')->orWhere('information->student_name','like','%'.$request->query('q').'%')));
    }
    public function export(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','excel','pdf'],true),404);
        $query=$this->applicationQuery($request);
        abort_if((clone $query)->count()>5000,422,'Select filters to export up to 5,000 online applications.');
        $data=app(\App\Support\WmiOnlineApplicationReport::class)->data($query->get());
        $report=app(\App\Support\WmiRegistrationReport::class);
        if($format==='print')return response()->view('wmi.registration-report-print',$data)->header('Cache-Control','private, no-store');
        return response($format==='pdf'?$report->pdf($data):$report->xlsx($data),200,[
            'Content-Type'=>$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition'=>'attachment; filename="WMI-Online-Application-List.'.($format==='pdf'?'pdf':'xlsx').'"','Cache-Control'=>'private, no-store']);
    }
    public function settings(Request $request,WmiYear $year)
    {
        abort_unless(WmiPermissions::current('settings.online-registration.update'),403);
        $data=$request->validate(['enabled'=>['required','boolean'],'opens_at'=>['nullable','date'],'closes_at'=>['nullable','date','after:opens_at'],'instructions'=>['nullable','string','max:5000'],'payment_instructions'=>['nullable','string','max:5000'],'payment_qr'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:5120']]);
        $telegram=$request->validate(['telegram_group_url'=>['nullable','string','max:255','regex:~^https://t\.me/(?:\+[A-Za-z0-9_-]+|joinchat/[A-Za-z0-9_-]+|[A-Za-z0-9_]{5,})/?$~']]);
        $data=array_merge($data,$telegram);
        foreach(['opens_at','closes_at'] as $field)$data[$field]=filled($data[$field]??null)?\Carbon\Carbon::parse($data[$field],'Asia/Phnom_Penh')->utc():null;
        $file=$request->file('payment_qr');unset($data['payment_qr']);$newPath=null;$oldPath=null;
        try{
            if($file){
                $bytes=\App\Services\WmiPaymentQrImage::webp($file->getContent());
                $newPath='wmi-online-payment-qr/'.Str::uuid().'.webp';
                abort_unless(Storage::disk('local')->put($newPath,$bytes),500,'Unable to save the payment QR image.');
                $data['payment_qr_path']=$newPath;
            }
            DB::transaction(function()use($year,$data,&$oldPath){
                WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
                $setting=WmiOnlineSetting::firstOrCreate(['wmi_year_id'=>$year->id],['public_token'=>Str::random(48)]);
                $oldPath=$setting->payment_qr_path;$setting->update($data);
            });
        }catch(\Throwable $error){if($newPath)Storage::disk('local')->delete($newPath);throw $error;}
        if($newPath&&$oldPath&&$oldPath!==$newPath)Storage::disk('local')->delete($oldPath);
        return back()->with('success','Online registration settings saved.');
    }
    public function qr(WmiOnlineSetting $setting)
    {
        abort_unless(WmiPermissions::current('settings.online-registration'),403);
        $renderer=new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(360),new \BaconQrCode\Renderer\Image\SvgImageBackEnd());
        return response((new \BaconQrCode\Writer($renderer))->writeString(route('wmi-public.form',$setting->public_token)),200,
            ['Content-Type'=>'image/svg+xml','Content-Disposition'=>'inline; filename="wmi-'.$setting->year->year.'-registration-qr.svg"','Cache-Control'=>'private, no-store']);
    }
    public function paymentQr(Request $request,string $token)
    {
        $setting=WmiOnlineSetting::where('public_token',$token)->firstOrFail();
        $path=$setting->payment_qr_path;
        abort_unless($path&&Storage::disk('local')->exists($path),404);
        $name='WMI-'.$setting->year->year.'-Payment-QR.'.pathinfo($path,PATHINFO_EXTENSION);
        $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
        if($request->boolean('download')){
            $bytes=\App\Services\WmiPaymentQrImage::jpg(Storage::disk('local')->get($path));
            return response($bytes,200,$headers+['Content-Type'=>'image/jpeg','Content-Disposition'=>'attachment; filename="WMI-'.$setting->year->year.'-Payment-QR.jpg"']);
        }
        return Storage::disk('local')->response($path,$name,$headers);
    }
    public function form(string $token)
    {
        $setting=WmiOnlineSetting::where('public_token',$token)->firstOrFail();
        return $this->publicView($setting,null,Str::random(64));
    }
    public function lookup(Request $request,string $token)
    {
        $setting=WmiOnlineSetting::where('public_token',$token)->firstOrFail();
        $correctionToken=(string)$request->input('private_token','');
        $canCorrect=preg_match('/^[A-Za-z0-9]{64}$/',$correctionToken)
            && WmiOnlineApplication::where('wmi_year_id',$setting->wmi_year_id)->where('token_hash',hash('sha256',$correctionToken))->where('status','needs_correction')->exists();
        abort_unless($setting->isOpen()||$canCorrect,403,'Online registration is closed.');
        $data=$request->validate(['student_code'=>['required','string','max:80','regex:/^[0-9]+$/']]);
        // Return only the identity fields needed for this registration form.
        $enrollment=\App\Support\WmiStudentPlacement::latest(\App\Models\StudentEnrollment::with(['student','campus','grade','schoolClass','academicYear','schoolGroup'])
            ->whereHas('student',fn($q)=>$q->where('student_id',$data['student_code']))
            ->whereHas('campus',fn($q)=>$q->where('status',1))
            ->whereNotIn('enrollment_status',['cancelled','promotion_cancelled'])
            )->first();
        if(!$enrollment)return response()->json(['message'=>'No matching student found. Please check your Student ID or contact the WMI team.'],422)
            ->header('Cache-Control','private, no-store');
        $profile=WmiRegistrationController::enrollmentData($enrollment);
        return response()->json(['student'=>collect($profile)->only(['student_code','student_name','student_name_kh','date_of_birth','gender','current_grade','campus_study'])->all()+['campus_id'=>$enrollment->campus_id,'academic_year'=>$profile['academic_year'],
                'grade_group'=>implode(' - ',array_filter([$profile['current_grade'],$enrollment->schoolGroup?->group_name])),
                'photo_url'=>$enrollment->student->photo_path && Storage::disk('public')->exists($enrollment->student->photo_path)?Storage::disk('public')->url($enrollment->student->photo_path):null]])
            ->header('Cache-Control','private, no-store');
    }
    public function checkReceipt(Request $request,string $token,\App\Services\WmiReceiptCheck $checker)
    {
        $setting=WmiOnlineSetting::where('public_token',$token)->firstOrFail();
        $private=(string)$request->input('private_token','');
        $correction=preg_match('/^[A-Za-z0-9]{64}$/',$private)&&WmiOnlineApplication::where('wmi_year_id',$setting->wmi_year_id)->where('token_hash',hash('sha256',$private))->where('status','needs_correction')->exists();
        abort_unless($setting->isOpen()||$correction,403,'Online registration is closed.');
        $request->validate(['receipt'=>['required','file','mimes:jpg,jpeg,png,webp,pdf','max:10240']]);
        $result=$checker->inspect($request->file('receipt'));
        return response()->json(collect($result)->only(['status','manual_review_required'])->all()+['message'=>\App\Services\WmiReceiptCheck::message($result)])
            ->header('Cache-Control','private, no-store');
    }
    private function receiptAssessment(Request $request,array $information): array
    {
        $checker=app(\App\Services\WmiReceiptCheck::class);$result=$checker->inspect($request->file('receipt'));
        if($result['status']==='blocked_personal_photo')throw \Illuminate\Validation\ValidationException::withMessages(['receipt'=>\App\Services\WmiReceiptCheck::message($result)]);
        if($result['manual_review_required']&&!$request->boolean('receipt_manual_review'))throw \Illuminate\Validation\ValidationException::withMessages(['receipt'=>'We could not recognize this receipt. Please upload a clearer bank receipt or choose Submit for accountant review.']);
        return $information+['receipt_check'=>$result+['manual_review_requested'=>$result['manual_review_required']&&$request->boolean('receipt_manual_review'),'checked_at'=>now()->toIso8601String()]];
    }
    private function publicView(WmiOnlineSetting $setting,?WmiOnlineApplication $application,string $token,bool $telegramInvitation=false)
    {
        $campuses=SchoolInfo::where('status',1)->orderBy('campus_name_en')->get();
        $centers=WmiExamCenter::where('wmi_year_id',$setting->wmi_year_id)->orderBy('location')->orderBy('name')->get();
        $normalize=fn($name)=>strtolower(preg_replace('/[^a-z0-9]/i','',preg_replace('/western international school|\bwis\b|campus/i','',(string)$name)));
        foreach($centers as $center){
            $key=$normalize($center->name);
            $code=match($key){'stadium'=>'std','preahsihanoukville','preahsihanouk','sihanoukville'=>'shv',default=>$key};
            $matches=$campuses->filter(fn($campus)=>$normalize($campus->campus_name_en)===$code);
            $center->setRelation('registrationCampus',$matches->count()===1?$matches->first():null);
        }
        return response()->view('wmi.online-public',['setting'=>$setting,'application'=>$application,'privateToken'=>$token,
            'centers'=>$centers,'schools'=>\App\Models\WmiSchool::whereIn('school_type',['Private','Public'])->orderBy('name_en')->get(['name_en','name_kh','school_type']),
            'campuses'=>$campuses,'statuses'=>WmiOnlineRegistration::STATUSES,
            'telegramInvitation'=>$telegramInvitation,
            'canSubmit'=>$application?$application->status==='needs_correction':$setting->isOpen()])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');
    }
    private function submission(Request $request,?WmiOnlineApplication $application=null): array
    {
        return $request->validate(['private_token'=>['required','regex:/^[A-Za-z0-9]{64}$/'],'payment_reference'=>['nullable','string','max:150'],
            'receipt'=>['required','file','mimes:jpg,jpeg,png,webp,pdf','max:10240'],'reference_documents'=>['exclude_unless:student_source,other',\Illuminate\Validation\Rule::requiredIf($request->input('student_source')==='other'&&empty($application?->information['reference_documents'])),'nullable','array','min:1','max:5'],'reference_documents.*'=>['file','mimes:jpg,jpeg,png,webp,pdf','max:10240'],'website'=>['nullable','max:0'],'consent'=>['accepted']]);
    }
    public function submit(Request $request,string $token,WmiOnlineRegistration $service)
    {
        $setting=WmiOnlineSetting::where('public_token',$token)->firstOrFail();abort_unless($setting->isOpen(),403,'Online registration is closed.');
        $data=$this->submission($request);
        $existing=WmiOnlineApplication::where('token_hash',hash('sha256',$data['private_token']))->where('wmi_year_id',$setting->wmi_year_id)->first();
        if(!$existing)$service->submit($setting,$this->receiptAssessment($request,$service->information($request->all(),$setting->wmi_year_id)),$request->file('receipt'),$data['payment_reference']??'',$data['private_token'],null,$request->file('reference_documents',[]));
        return redirect()->route($setting->telegram_group_url?'wmi-public.telegram':'wmi-public.status',$data['private_token']);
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
    public function telegram(string $token)
    {
        $application=$this->privateApplication($token);
        $setting=WmiOnlineSetting::where('wmi_year_id',$application->wmi_year_id)->firstOrFail();
        if(!$setting->telegram_group_url)return redirect()->route('wmi-public.status',$token);
        return $this->publicView($setting,$application,$token,true);
    }
    public function resubmit(Request $request,string $token,WmiOnlineRegistration $service)
    {
        $application=$this->privateApplication($token);$this->submission($request,$application);
        $setting=WmiOnlineSetting::where('wmi_year_id',$application->wmi_year_id)->firstOrFail();
        $service->submit($setting,$this->receiptAssessment($request,$service->information($request->all(),$application->wmi_year_id)),$request->file('receipt'),$request->input('payment_reference')??'',$token,$application,$request->file('reference_documents',[]));
        return redirect()->route('wmi-public.status',$token);
    }
    public function show(WmiOnlineApplication $application)
    {
        abort_unless(WmiPermissions::current('preliminary-round.online-applications'),403);
        return response()->view('wmi.online-review',['application'=>$application->load(['events.user','year','verifier','confirmer']),'statuses'=>WmiOnlineRegistration::STATUSES,
            'duplicateMatches'=>\App\Support\WmiOnlineDuplicateReview::matches(collect([$application]))[$application->id]??[],
            'center'=>WmiExamCenter::find($application->information['wmi_exam_center_id'])])->header('Cache-Control','private, no-store');
    }
    public function receipt(Request $request,WmiOnlineApplication $application)
    {
        abort_unless(WmiPermissions::current('preliminary-round.online-applications'),403);
        abort_unless(Storage::disk('local')->exists($application->receipt_path),404);
        return $this->reviewFile($request,$application->receipt_path,'payment-slip');
    }
    private function reviewFile(Request $request,string $storedPath,string $filename)
    {
        $headers=['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'];
        if($request->input('format')==='jpg'){
            $path=Storage::disk('local')->path($storedPath);$size=@getimagesize($path);
            abort_unless($size&&$size[0]*$size[1]<=24000000,422,'This payment slip cannot be converted to JPG. Download the original file instead.');
            $image=@imagecreatefromstring(file_get_contents($path));abort_unless($image,422,'The payment slip image could not be read.');
            $jpg=imagecreatetruecolor($size[0],$size[1]);imagefill($jpg,0,0,imagecolorallocate($jpg,255,255,255));imagecopy($jpg,$image,0,0,0,0,$size[0],$size[1]);
            ob_start();imagejpeg($jpg,null,92);$bytes=ob_get_clean();imagedestroy($jpg);imagedestroy($image);
            return response($bytes)->withHeaders($headers+['Content-Type'=>'image/jpeg','Content-Disposition'=>'attachment; filename="'.$filename.'.jpg"']);
        }
        if($request->boolean('preview'))return response()->file(Storage::disk('local')->path($storedPath),$headers)->setPrivate();
        return Storage::disk('local')->download($storedPath,$filename.'.'.pathinfo($storedPath,PATHINFO_EXTENSION),$headers);
    }
    public function referenceDocument(Request $request,WmiOnlineApplication $application,int $index)
    {
        abort_unless(WmiPermissions::current('preliminary-round.online-applications'),403);
        $document=$application->information['reference_documents'][$index]??null;
        abort_unless($document&&Storage::disk('local')->exists($document['path']),404);
        return $this->reviewFile($request,$document['path'],'reference-document-'.($index+1));
    }
    public function confirmationContact(Request $request,WmiOnlineApplication $application)
    {
        abort_unless(WmiPermissions::current('preliminary-round.online-applications.confirm'),403);
        $data=$request->validate(['method'=>['required',Rule::in(array_keys(WmiOnlineApplication::CONTACT_METHODS))]]);
        DB::transaction(function()use($request,$application,$data){
            $record=WmiOnlineApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->status==='confirmed',409,'IR must confirm this application before recording contact.');
            abort_if($record->confirmation_contact!==null,409,'A confirmation contact method has already been recorded. Refresh the list.');
            $record->update(['confirmation_contact'=>$data['method'],'confirmation_contact_by'=>$request->user()->id,'confirmation_contact_at'=>now()]);
            $record->events()->create(['action'=>'confirmation_contact','user_id'=>$request->user()->id,'note'=>WmiOnlineApplication::CONTACT_METHODS[$data['method']],'details'=>['method'=>$data['method']]]);
        });
        $application->refresh()->load('contactRecorder');
        return response()->json(['message'=>'Confirmation contact saved.','label'=>WmiOnlineApplication::CONTACT_METHODS[$data['method']],
            'recorded_by'=>$application->contactRecorder?->name??'Unknown user',
            'recorded_at'=>$application->confirmation_contact_at?->copy()->timezone('Asia/Phnom_Penh')->format('d-M-Y, g:i:sa')]);
    }
    public function review(Request $request,WmiOnlineApplication $application,WmiOnlineRegistration $service)
    {
        $data=$request->validate(['action'=>['required','in:verify,confirm,correction,reject'],'stage'=>['required','in:accountant,ir'],'note'=>['nullable','string','max:2000']]);
        $service->review($application,$request->user(),$data['action'],$data['stage'],$data['note']??null);
        return back()->with('success','Application review saved.');
    }
}
