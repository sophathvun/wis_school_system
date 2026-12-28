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
        $service=app(WmiExamCommittees::class);$committeeContent=$committee?->content??$service->defaults();
        $committeeRooms=$committeeCenter?$service->rooms($committeeYear->id,$committeeCenter->id):[];
        $committeeInvigilators=$committeeCenter?$service->invigilators($committeeYear->id,$committeeCenter->id):[];
        if($committee?->snapshot){$committeeRooms=$committee->snapshot['rooms'];$committeeInvigilators=array_values(array_filter($committee->snapshot['groups']['invigilating']['members'],fn($member)=>isset($member['slot'])));}
        $committeeStaff=collect();
        if(WmiPermissions::current('preliminary-round.exam-committees.manage')&&Schema::hasTable('hrm_staff'))$committeeStaff=Staff::with(['position','primaryCampus'])->where('status',true)->orderBy('name_en')->get()->map(fn($p)=>[
            'id'=>$p->id,'name'=>$p->name_en?:$p->name_kh,'position'=>$p->position?->name??$p->position?->name_en??'','campus'=>$p->primaryCampus?->campus_name_en??'','phone'=>$p->phone??'',
        ]);
        return compact('committeeYears','committeeYear','committeeCenters','committeeCenter','committeeHistory','committee','committeeContent','committeeRooms','committeeInvigilators','committeeStaff');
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
