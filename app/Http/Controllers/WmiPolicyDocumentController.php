<?php
namespace App\Http\Controllers;
use App\Models\{WmiPolicyDocument,WmiYear,WmiExamCenter,WmiExamCommittee};
use App\Services\{WmiPolicyDocuments,WmiCommitteeNotifications,WmiExamCommittees};
use App\Support\WmiPermissions;
use Illuminate\Http\Request;

class WmiPolicyDocumentController
{
    private function authorize(string $action=''): void{abort_unless(WmiPermissions::current('settings.schedule-policies'.($action?'.'.$action:'')),403);}
    public function pageData(Request $request): array
    {
        $this->authorize();$request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','kind'=>'nullable|in:schedule,candidate,invigilator,controller','document_id'=>'nullable|integer']);
        $policyYears=WmiYear::orderByDesc('year')->get();$policyYear=$request->filled('wmi_year_id')?$policyYears->firstWhere('id',$request->integer('wmi_year_id')):$policyYears->first();
        $policyCenters=WmiExamCenter::where('wmi_year_id',$policyYear?->id??0)->orderBy('name')->get();
        $policyKind=$request->input('kind','schedule');$policyCenter=$request->filled('wmi_exam_center_id')?$policyCenters->firstWhere('id',$request->integer('wmi_exam_center_id')):$policyCenters->first();
        abort_if($request->filled('wmi_exam_center_id')&&!$policyCenter,422,'Select an exam center in the selected year.');
        $service=app(WmiPolicyDocuments::class);$policyHistory=WmiPolicyDocument::where('wmi_year_id',$policyYear?->id??0)->where('scope',$service->scope($policyKind,$policyCenter?->id))->orderByDesc('revision')->get();
        $policyDocument=$request->filled('document_id')?$policyHistory->firstWhere('id',$request->integer('document_id')):$policyHistory->first();abort_if($request->filled('document_id')&&!$policyDocument,404);
        $policyContent=$policyDocument?->content??($policyYear?$service->defaults($policyKind,$policyYear):[]);
        return compact('policyYears','policyYear','policyCenters','policyCenter','policyKind','policyHistory','policyDocument','policyContent');
    }
    private function url(WmiPolicyDocument $document): string{return route('wmi-management.section',['section'=>'settings','tab'=>'schedule-policies','wmi_year_id'=>$document->wmi_year_id,'wmi_exam_center_id'=>$document->wmi_exam_center_id,'kind'=>$document->kind,'document_id'=>$document->id]);}
    public function save(Request $request,WmiPolicyDocuments $service)
    {
        $this->authorize('manage');$data=$request->validate(['wmi_year_id'=>'required|integer|exists:wmi_years,id','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','kind'=>'required|in:schedule,candidate,invigilator,controller','document_id'=>'nullable|integer','version'=>'required|integer|min:0']);
        $record=$service->save(WmiYear::findOrFail($data['wmi_year_id']),isset($data['wmi_exam_center_id'])?WmiExamCenter::findOrFail($data['wmi_exam_center_id']):null,$data['kind'],$request->all(),$data['document_id']??null,(int)$data['version'],$request->user()->id);
        return redirect($this->url($record))->with('success','Document draft saved.');
    }
    public function transition(Request $request,WmiPolicyDocument $document,string $action,WmiPolicyDocuments $service)
    {
        $this->authorize($action==='approve'?'approve':'manage');$data=$request->validate(['version'=>'required|integer|min:0']);
        $record=$service->transition($document,$action,(int)$data['version'],$request->user()->id);
        return redirect($this->url($record))->with('success',$action==='approve'?'Document approved. Its revision is preserved.':'New draft revision created.');
    }
    public function report(WmiPolicyDocument $document,string $format,WmiPolicyDocuments $service)
    {
        $this->authorize($format);return $this->output($service->snapshot($document),$format,$service);
    }
    public function assignmentReport(Request $request,WmiExamCommittee $committee,int $policy,string $format,WmiPolicyDocuments $service,WmiCommitteeNotifications $notifications,WmiExamCommittees $committees)
    {
        if($request->boolean('preview')){
            abort_unless(WmiPermissions::current('preliminary-round.exam-committees.approve'),403);
            $document=$committee->snapshot??$notifications->linkAssignments($committees->material($committee),$committee->content);
            // The preview uses the same member selection as the assignment preview page.
            $assignments=$notifications->assignments($document,(int)$request->user()->id);
            if(!$assignments){$first=collect($document['groups'])->flatMap(fn($group)=>$group['members'])->first(fn($member)=>!empty($member['user_id']));if($first)$assignments=$notifications->assignments($document,(int)$first['user_id']);}
            if(!$assignments)foreach($document['groups'] as $key=>$group)if($group['members']){$assignments=[['group'=>$key,...$group['members'][0]]];break;}
        }else{
            abort_unless(in_array($committee->status,['approved','issued'])&&$committee->snapshot,404);$document=$committee->snapshot;
            $assignments=$notifications->assignments($document,(int)$request->user()->id);abort_unless($assignments,403);
        }
        $selected=collect($service->visible($document,$assignments))->firstWhere('id',$policy);abort_unless($selected,404);
        return $this->output($selected,$format,$service);
    }
    private function output(array $policy,string $format,WmiPolicyDocuments $service)
    {
        abort_unless(in_array($format,['print','pdf']),404);
        if($policy['status']==='draft'){$policy['content']['school_logo']=$service->schoolLogo();$policy['content']['wmi_logo']=$service->wmiLogo();}
        $html=view('wmi.policy-print',['policy'=>$policy,'pdfMode'=>$format==='pdf'])->render();
        if($format==='print')return response($html)->header('Cache-Control','private, no-store');
        $bytes=app(\App\Support\WmiPolicyPdf::class)->render($policy);
        return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="WMI-'.$policy['year'].'-'.$policy['kind'].'-R'.$policy['revision'].'.pdf"','Cache-Control'=>'private, no-store']);
    }
}
