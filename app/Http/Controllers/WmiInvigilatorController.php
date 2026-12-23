<?php
namespace App\Http\Controllers;

use App\Models\{WmiYear,WmiExamCenter,WmiRegistration,WmiInvigilator,WmiInvigilatorAssignment,Staff};
use App\Services\WmiInvigilators;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class WmiInvigilatorController
{
    public function pageData(Request $request): array
    {
        $request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','per_page'=>'nullable|in:all,25,50,75,100']);
        $invigilatorYears=WmiYear::orderByDesc('year')->get();
        $invigilatorYear=$request->filled('wmi_year_id')?$invigilatorYears->firstWhere('id',$request->integer('wmi_year_id')):$invigilatorYears->first();
        $invigilatorCenters=WmiExamCenter::where('wmi_year_id',$invigilatorYear?->id??0)->orderBy('name')->get();
        $invigilatorRooms=WmiRegistration::where('wmi_year_id',$invigilatorYear?->id??0)->whereNotNull('room_no')->select('wmi_exam_center_id','room_no')->distinct()->orderBy('wmi_exam_center_id')->orderBy('room_no')->get();
        $query=WmiInvigilatorAssignment::with(['center','person','substitute'])->where('wmi_year_id',$invigilatorYear?->id??0);
        if($request->filled('wmi_exam_center_id'))$query->where('wmi_exam_center_id',$request->integer('wmi_exam_center_id'));
        $query->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderBy('slot');
        $size=$request->input('per_page','25');$invigilatorAssignments=$query->paginate($size==='all'?max(1,(clone $query)->count()):(int)$size)->withQueryString();
        $invigilatorPeople=WmiInvigilator::where('wmi_year_id',$invigilatorYear?->id??0)->orderBy('name')->get();
        $invigilatorStaff=collect();
        if(\App\Support\WmiPermissions::current('settings.invigilators.update')&&Schema::hasTable('hrm_staff')){
            $invigilatorStaff=Staff::with(['position','primaryCampus'])->where('status',true)->orderBy('name_en')->get()->map(fn($p)=>[
                'code'=>'HRM-'.$p->id,'name'=>$p->name_en,'gender'=>strtoupper(substr($p->gender??'',0,1)),'phone'=>$p->phone,
                'position'=>$p->position?->name??$p->position?->name_en??'','campus'=>$p->primaryCampus?->campus_name_en??'',
            ]);
        }
        return compact('invigilatorYears','invigilatorYear','invigilatorCenters','invigilatorRooms','invigilatorAssignments','invigilatorPeople','invigilatorStaff');
    }

    public function save(Request $request,WmiYear $year,WmiInvigilators $service)
    {
        $values=$request->validate(['version'=>'required|integer|min:0']);
        $service->save($year,[$request->all()],(int)$values['version'],$request->user()->id);
        return response()->json(['message'=>'Invigilator and room assignment saved.']);
    }

    public function import(Request $request,WmiYear $year,WmiInvigilators $service)
    {
        $data=$request->validate(['file'=>'required|file|extensions:csv,txt|max:2048','version'=>'required|integer|min:0','confirm'=>'accepted']);
        $count=$service->save($year,$service->readCsv($request->file('file')->getRealPath()),(int)$data['version'],$request->user()->id);
        return response()->json(['message'=>$count.' room assignments imported. All rows were validated and saved together.']);
    }

    public function remove(Request $request,WmiYear $year,WmiInvigilatorAssignment $assignment,WmiInvigilators $service)
    {
        $data=$request->validate(['version'=>'required|integer|min:0']);
        $service->remove($year,$assignment,(int)$data['version']);return response()->json(['message'=>'Room assignment removed. Invigilator information retained.']);
    }

    public function download(Request $request,WmiYear $year)
    {
        $sample=$request->boolean('sample');$rows=[];
        if($sample){
            $room=WmiRegistration::with('center')->where('wmi_year_id',$year->id)->whereNotNull('room_no')->orderBy('wmi_exam_center_id')->orderBy('room_no')->first();
            $center=$room?->center?->name??WmiExamCenter::where('wmi_year_id',$year->id)->value('name')??'WIS-Stadium Campus';
            $rows=[[$center,$room?->room_no??1,1,'SAMPLE-001','SAMPLE INVIGILATOR ONE','M','012345678','Teacher','STD','Present','','','','','',''],
                [$center,$room?->room_no??1,2,'SAMPLE-002','SAMPLE INVIGILATOR TWO','F','098765432','Teacher','BCH','Absent','SAMPLE-003','SAMPLE SUBSTITUTE','F','077123456','Teacher','STD']];
        }else foreach(WmiInvigilatorAssignment::with(['center','person','substitute'])->where('wmi_year_id',$year->id)->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderBy('slot')->get() as $duty){
            $row=[$duty->center->name,$duty->room_no,$duty->slot];
            foreach(['code','name','gender','phone','position','campus'] as $field)$row[]=$duty->person->$field;
            $row[]=ucfirst($duty->attendance);
            foreach(['code','name','gender','phone','position','campus'] as $field)$row[]=$duty->substitute?->$field??'';
            $rows[]=$row;
        }
        return response()->streamDownload(function()use($rows){
            $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,WmiInvigilators::HEADERS,',','"','');
            foreach($rows as $row)fputcsv($out,array_map(fn($v)=>preg_match('/^[\s]*[=+@-]/u',(string)$v)?"'".$v:$v,$row),',','"','');fclose($out);
        },'WMI-'.$year->year.'-Invigilators'.($sample?'-Sample':'').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
