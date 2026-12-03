<?php
namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepTermAssignment,GepLevel,SchoolInfo};
use App\Support\{GepReportPermissions,GepReportBranding,AttendanceRecordExport};
use Illuminate\Http\Request;

class GepStudentStatisticsSummaryController
{
    public function payload(Request $request): array
    {
        abort_unless(GepReportPermissions::allows($request->user(),'student-statistics'),403);
        $filters=$request->validate(['term_assignment_id'=>'nullable|integer|min:1','campus_id'=>'nullable|integer|min:1']);
        $campuses=SchoolInfo::where('status',1)->orderBy('campus_name_en')->get()
            ->filter(fn($c)=>GepReportPermissions::allows($request->user(),'student-statistics',(int)$c->id))->values();
        abort_unless($campuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>[$t->academicYear->academic_year,$t->sort_order])->values();
        $filters['term_assignment_id']??=$terms->firstWhere('lifecycle_status','started')?->id??$terms->first()?->id;
        $term=$terms->firstWhere('id',(int)($filters['term_assignment_id']??0));
        abort_unless($term,422,'Select an available GEP term.');
        $query=GepEnrollment::where('term_assignment_id',$term->id)->whereIn('campus_id',$campuses->pluck('id'));
        $campuses=$campuses->whereIn('id',(clone $query)->distinct()->pluck('campus_id'))->values();
        if(!empty($filters['campus_id'])&&!$campuses->contains('id',(int)$filters['campus_id']))unset($filters['campus_id']);
        if(!empty($filters['campus_id']))$query->where('campus_id',$filters['campus_id']);
        $levels=GepLevel::where('status',1)->orderBy('sort_order')->orderBy('level_name')->orderBy('id')->get();
        $aggregates=$query->whereIn('enrollment_status',['active','completed','graduated'])->whereIn('level_id',$levels->pluck('id'))
            ->select('campus_id','level_id')->selectRaw('COUNT(DISTINCT gep_student_id) as total')
            ->selectRaw("COUNT(DISTINCT CASE WHEN student_type = 'new' THEN gep_student_id END) as new_total")
            ->groupBy('campus_id','level_id')->get()->groupBy('campus_id');
        $rows=[];
        foreach($campuses as $campus){
            $byLevel=$aggregates->get($campus->id,collect())->keyBy('level_id');
            if($byLevel->isEmpty())continue;
            $cells=$levels->map(fn($level)=>(int)($byLevel->get($level->id)?->total??0))->all();
            $newCells=$levels->map(fn($level)=>(int)($byLevel->get($level->id)?->new_total??0))->all();
            $rows[]=['campus'=>$campus->campus_name_en,'cells'=>$cells,'newCells'=>$newCells,'total'=>array_sum($cells),'new_total'=>array_sum($newCells)];
        }
        $columnTotals=$levels->values()->map(fn($level,$i)=>array_sum(array_column(array_column($rows,'cells'),$i)))->all();
        $columnNewTotals=$levels->values()->map(fn($level,$i)=>array_sum(array_column(array_column($rows,'newCells'),$i)))->all();
        $statistics=['rows'=>$rows,'columns'=>$levels->map(fn($level)=>trim((string)$level->short_name)?:$level->level_name)->all(),'columnTotals'=>$columnTotals,'columnNewTotals'=>$columnNewTotals,
            'grandTotal'=>array_sum($columnTotals),'grandNewTotal'=>array_sum($columnNewTotals)];
        $termLabel=$term->academicYear->academic_year.' / '.$term->term->term_name;
        $scopeLabel=$campuses->firstWhere('id',(int)($filters['campus_id']??0))?->campus_name_en??'All campuses';
        $title='Student Statistics Summary';$logo=app(GepReportBranding::class)->logo();
        return compact('filters','campuses','terms','term','levels','statistics','termLabel','scopeLabel','title','logo');
    }

    public function index(Request $request)
    {
        return response()->view('gep.student-statistics-summary',$this->payload($request))->header('Cache-Control','private, no-store');
    }

    public function download(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','xlsx','pdf']),404);$data=$this->payload($request);
        if($format==='print')return response()->view('gep.student-statistics-summary-print',$data)->header('Cache-Control','private, no-store');
        if($format==='xlsx'){
            $stats=$data['statistics'];$headers=['No.','Campus',...$stats['columns'],'Total'];$rows=[];
            foreach($stats['rows'] as $i=>$row)$rows[]=[$i+1,$row['campus'],...array_map(fn($count,$new)=>$count."\nNew: ".$new,$row['cells'],$row['newCells']),$row['total']."\nNew: ".$row['new_total']];
            $rows[]=['','Grand Total',...array_map(fn($count,$new)=>$count."\nNew: ".$new,$stats['columnTotals'],$stats['columnNewTotals']),$stats['grandTotal']."\nNew: ".$stats['grandNewTotal']];
            $bytes=app(AttendanceRecordExport::class)->tableXlsx($data['title'],$data['termLabel'].' | '.$data['scopeLabel'],$headers,$rows,[6,18,...array_fill(0,count($stats['columns'])+1,13)],$data['logo']);
        }else{
            $temp=storage_path('app/private/gep-statistics-summary-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
            $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$temp,'margin_left'=>7,'margin_right'=>7,'margin_top'=>7,'margin_bottom'=>10,'default_font'=>'dejavusans','default_font_size'=>8]);
            $pdf->SetTitle($data['title']);$pdf->SetHTMLFooter('<div style="text-align:right;font-size:7pt">Page {PAGENO} of {nbpg}</div>');
            $pdf->WriteHTML(view('gep.student-statistics-summary-print',$data+['pdfExport'=>true])->render());$bytes=$pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
        }
        return response($bytes)->header('Content-Type',$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition','attachment; filename="gep-student-statistics-summary.'.$format.'"')->header('Cache-Control','private, no-store');
    }
}
