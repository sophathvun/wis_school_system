<?php
namespace App\Http\Controllers;

use App\Models\{WmiYear,WmiExamCenter,WmiExamCommittee,Staff,BrandingSetting};
use App\Services\WmiExamCommittees;
use App\Support\{WmiPermissions,WmiExamCommitteePdf};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Schema,Storage};

class WmiExamCommitteeController
{
    private function authorize(string $action=''): void{abort_unless(WmiPermissions::current('preliminary-round.exam-committees'.($action?'.'.$action:'')),403);}
    public function pageData(Request $request): array
    {
        $this->authorize();$request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','committee_id'=>'nullable|integer']);
        $committeeYears=WmiYear::orderByDesc('year')->get();$committeeYear=$request->filled('wmi_year_id')?$committeeYears->firstWhere('id',$request->integer('wmi_year_id')):$committeeYears->first();
        $committeeCenters=WmiExamCenter::where('wmi_year_id',$committeeYear?->id??0)->orderBy('name')->get();
        $committeeCenter=$request->filled('wmi_exam_center_id')?$committeeCenters->firstWhere('id',$request->integer('wmi_exam_center_id')):$committeeCenters->first();
        abort_if($request->filled('wmi_exam_center_id')&&!$committeeCenter,422,'Select an exam center belonging to the selected WMI year.');
        $committeeHistory=WmiExamCommittee::where('wmi_year_id',$committeeYear?->id??0)->where('wmi_exam_center_id',$committeeCenter?->id??0)->orderByDesc('revision')->get();
        $committee=$request->filled('committee_id')?$committeeHistory->firstWhere('id',$request->integer('committee_id')):$committeeHistory->first();
        abort_if($request->filled('committee_id')&&!$committee,404);
        $committeeSchedule=$committee?->snapshot??(collect(app(\App\Services\WmiPolicyDocuments::class)->approvedForCenter($committeeYear?->id??0,$committeeCenter?->id??0))->firstWhere('kind','schedule')['content']??[]);
        $service=app(WmiExamCommittees::class);$committeeContent=$committee?->content??$service->defaults();
        $committeeRooms=$committeeCenter?$service->rooms($committeeYear->id,$committeeCenter->id):[];
        $committeeInvigilators=$committeeCenter?$service->invigilators($committeeYear->id,$committeeCenter->id):[];
        if($committee?->snapshot){$committeeRooms=$committee->snapshot['rooms'];$committeeInvigilators=array_values(array_filter($committee->snapshot['groups']['invigilating']['members'],fn($member)=>isset($member['slot'])));}
        $committeeStaff=collect();
        if(WmiPermissions::current('preliminary-round.exam-committees.manage')&&Schema::hasTable('hrm_staff'))$committeeStaff=Staff::with(['position','primaryCampus'])->where('status',true)->orderBy('name_en')->get()->map(fn($p)=>[
            'id'=>$p->id,'name'=>$p->name_en?:$p->name_kh,'position'=>$p->position?->name??$p->position?->name_en??'','campus'=>$p->primaryCampus?->campus_name_en??'','phone'=>$p->phone??'','photo'=>$p->photo_path?Storage::disk('public')->url($p->photo_path):null,
        ]);
        $committeeAccounts=WmiPermissions::current('preliminary-round.exam-committees.manage')?app(\App\Services\WmiCommitteeNotifications::class)->accounts():collect();
        $committeeSignatoryPhotos=[];
        if(Schema::hasTable('hrm_staff'))foreach(['prepared','approver'] as $role){
            $person=Staff::find($committeeContent['details'][$role.'_staff_id']??0);
            $committeeSignatoryPhotos[$role]=$person?->photo_path?Storage::disk('public')->url($person->photo_path):null;
        }
        return compact('committeeYears','committeeYear','committeeCenters','committeeCenter','committeeHistory','committee','committeeContent','committeeRooms','committeeInvigilators','committeeStaff','committeeAccounts','committeeSignatoryPhotos','committeeSchedule');
    }
    public function myAssignment(Request $request,WmiExamCommittee $committee,\App\Services\WmiCommitteeNotifications $notifications)
    {
        abort_unless(in_array($committee->status,['approved','issued'],true)&&$committee->snapshot,404);
        $document=$committee->snapshot;$assignments=$notifications->assignments($document,(int)$request->user()->id);
        abort_unless($assignments,403);
        $groups=array_unique(array_column($assignments,'group'));
        $meetings=array_filter($document['meetings'],fn($meeting)=>array_intersect($groups,$meeting['groups']));
        return response()->view('wmi.committee-assignment',compact('committee','document','assignments','meetings'))->header('Cache-Control','private, no-store');
    }
    public function testNotification(Request $request,WmiExamCommittee $committee)
    {
        $this->authorize('approve');
        $notification=\App\Models\UserNotification::create([
            'user_id'=>$request->user()->id,'type'=>'wmi-committee-test',
            'title'=>'WMI Committee — Test Notification',
            'message'=>e('This is a test for '.$committee->center->name.'. Your notification is working. The declaration has not been approved by this test.'),
            'action_url'=>route('wmi-management.committees.assignment-preview',$committee,false),
        ]);
        try{app(\App\Services\WebPushService::class)->sendToUsers([$request->user()->id],[
            'title'=>$notification->title,'body'=>'Your WMI committee test notification is ready.','url'=>route('notifications.open',$notification),'tag'=>'school-notification-'.$notification->id,
        ]);}catch(\Throwable $error){\Illuminate\Support\Facades\Log::warning('WMI test push failed',['notification_id'=>$notification->id]);}
        return response()->json(['message'=>'Test notification sent to your notification bell.','url'=>$this->url($committee)]);
    }
    public function assignmentPreview(Request $request,WmiExamCommittee $committee,\App\Services\WmiExamCommittees $service,\App\Services\WmiCommitteeNotifications $notifications)
    {
        $this->authorize('approve');
        $document=$committee->snapshot??$notifications->linkAssignments($service->material($committee),$committee->content);
        $assignments=$notifications->assignments($document,(int)$request->user()->id);
        if(!$assignments){
            $first=collect($document['groups'])->flatMap(fn($group)=>$group['members'])->first(fn($member)=>!empty($member['user_id']));
            if($first)$assignments=$notifications->assignments($document,(int)$first['user_id']);
        }
        if(!$assignments)foreach($document['groups'] as $key=>$group)if($group['members']){
            $assignments=[['group'=>$key,'label'=>$group['label'],'duty'=>$group['duty'],...$group['members'][0]]];break;
        }
        $groups=array_unique(array_column($assignments,'group'));
        $meetings=array_filter($document['meetings'],fn($meeting)=>array_intersect($groups,$meeting['groups']));
        $preview=true;
        return response()->view('wmi.committee-assignment',compact('committee','document','assignments','meetings','preview'))->header('Cache-Control','private, no-store');
    }
    public function save(Request $request,WmiExamCommittees $service)
    {
        $this->authorize('manage');$data=$request->validate(['wmi_year_id'=>'required|integer|exists:wmi_years,id','wmi_exam_center_id'=>'required|integer|exists:wmi_exam_centers,id','committee_id'=>'nullable|integer','version'=>'required|integer|min:0']);
        $record=$service->save(WmiYear::findOrFail($data['wmi_year_id']),WmiExamCenter::findOrFail($data['wmi_exam_center_id']),$request->all(),$data['committee_id']??null,(int)$data['version'],$request->user()->id);
        return response()->json(['message'=>'Exam committee draft saved.','url'=>$this->url($record)]);
    }
    public function transition(Request $request,WmiExamCommittee $committee,string $action,WmiExamCommittees $service)
    {
        $this->authorize(match($action){'approve'=>'approve','issue'=>'issue','draft','revise'=>'manage',default=>abort(404)});
        $data=$request->validate(['version'=>'required|integer|min:0']);$record=$service->transition($committee,$action,(int)$data['version'],$request->user()->id);
        return response()->json(['message'=>match($action){'approve'=>'Declaration approved.','issue'=>'Declaration issued. The issued copy is preserved.','draft'=>'Declaration returned to draft.','revise'=>'New draft revision created.'},'url'=>$this->url($record)]);
    }
    private function url(WmiExamCommittee $record): string
    {
        return route('wmi-management.section',['section'=>'preliminary-round','tab'=>'exam-committees','wmi_year_id'=>$record->wmi_year_id,'wmi_exam_center_id'=>$record->wmi_exam_center_id,'committee_id'=>$record->id]);
    }
    public function report(Request $request,WmiExamCommittee $committee,string $format,WmiExamCommittees $service)
    {
        abort_unless(in_array($format,['print','pdf'],true),404);$this->authorize($format);
        $document=$committee->snapshot??$service->material($committee);
        if(!$committee->snapshot){
            $branding=BrandingSetting::current();$document['footer']=strip_tags($branding->footer_text??'Western International School');$document['logo']=null;
            $path=$branding->report_logo_1_path;
            if($path&&Storage::disk('public')->exists($path)&&Storage::disk('public')->size($path)<=2*1024*1024){$mime=Storage::disk('public')->mimeType($path);if(in_array($mime,['image/png','image/jpeg','image/webp'],true))$document['logo']='data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));}
        }
        $data=['document'=>$document,'committee'=>$committee,'pdfMode'=>$format==='pdf'];
        if($format==='print')return response()->view('wmi.committee-print',$data)->header('Cache-Control','private, no-store');
        return response(app(WmiExamCommitteePdf::class)->render($data),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="WMI-'.$document['year'].'-Exam-Committee-'.$committee->id.'-R'.$committee->revision.'.pdf"','Cache-Control'=>'private, no-store']);
    }
}
