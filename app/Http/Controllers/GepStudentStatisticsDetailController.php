<?php
namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepTermAssignment,SchoolInfo};
use App\Support\{GepReportPermissions,GepReportBranding,GepStudentStatisticsDetail};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Collection;
use Carbon\CarbonImmutable;

class GepStudentStatisticsDetailController
{
    public function payload(Request $request,bool $includeRoster=false,bool $includeMovements=false): array
    {
        abort_unless(GepReportPermissions::allows($request->user(),'student-statistics-detail'),403);
        $filters=$request->validate(['term_assignment_id'=>'nullable|integer|min:1','campus_id'=>'nullable|integer|min:1','month'=>'nullable|date_format:Y-m','report_date'=>'nullable|date_format:Y-m-d']);
        $campuses=SchoolInfo::with('addressProvince')->where('status',1)->orderBy('campus_name_en')->get()
            ->filter(fn($c)=>GepReportPermissions::allows($request->user(),'student-statistics-detail',(int)$c->id))->values();
        abort_unless($campuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>[$t->academicYear->academic_year,$t->sort_order])->values();
        $filters['term_assignment_id']??=$terms->firstWhere('lifecycle_status','started')?->id??$terms->first()?->id;
        $term=$terms->firstWhere('id',(int)($filters['term_assignment_id']??0));
        abort_unless($term,422,'Select an available GEP term.');
        $termCampusIds=GepEnrollment::where('term_assignment_id',$term->id)->whereIn('campus_id',$campuses->pluck('id'))
            ->distinct()->pluck('campus_id');
        $historyCampusIds=DB::table('tb_gep_enrollment_history')->where('action','withdrawn')
            ->where('after_values->term_assignment_id',$term->id)->whereIn('after_values->campus_id',$campuses->pluck('id'))
            ->distinct()->pluck('after_values->campus_id as report_campus_id');
        $transferCampusIds=DB::table('tb_gep_enrollment_history')->where('action','transferred')
            ->where('before_values->term_assignment_id',$term->id)->whereIn('before_values->campus_id',$campuses->pluck('id'))
            ->distinct()->pluck('before_values->campus_id as report_campus_id');
        $historyCampusIds=$historyCampusIds->merge($transferCampusIds);
        $campuses=$campuses->whereIn('id',$termCampusIds->merge($historyCampusIds)->map(fn($id)=>(int)$id)->unique())->values();
        if(!empty($filters['campus_id'])&&!$campuses->contains('id',(int)$filters['campus_id']))unset($filters['campus_id']);
        $filters['month']??=now('Asia/Bangkok')->format('Y-m');
        $filters['report_date']??=now('Asia/Phnom_Penh')->toDateString();
        $ids=!empty($filters['campus_id'])?[(int)$filters['campus_id']]:$campuses->pluck('id')->all();
        $records=GepEnrollment::with(['gepStudent','campus','level','schoolClass','classType','group'])
            ->where('term_assignment_id',$term->id)->whereIn('campus_id',$ids)->get();
        // Approved history remains available even after a student re-enrolls.
        $events=DB::table('tb_gep_enrollment_history')->where('action','withdrawn')
            ->where('after_values->term_assignment_id',$term->id)->whereIn('after_values->campus_id',$ids)->get();
        $withdrawals=new Collection;
        foreach($events as $event){
            $data=json_decode($event->after_values,true)??[];
            $withdrawals->push((new GepEnrollment)->forceFill([...$data,'id'=>$event->enrollment_id]));
        }
        $withdrawals->load(['campus','level','schoolClass','classType']);
        // Include current withdrawals too: older history may lack a date that was
        // subsequently supplied on the enrollment. Prefer its dated version.
        foreach($records as $record)if($record->enrollment_status==='withdrawn')$withdrawals->push($record);
        $placementKey=fn($record)=>implode(':',[$record->campus_id,$record->level_id,$record->class_id,$record->class_type_id,$record->id]);
        $datedPlacements=$withdrawals->filter(fn($record)=>$record->withdrawn_on)->map($placementKey)->flip();
        $withdrawals=new Collection($withdrawals->reject(fn($record)=>!$record->withdrawn_on&&$datedPlacements->has($placementKey($record)))
            ->unique(fn($record)=>$placementKey($record).':'.$record->withdrawn_on?->toDateString())->values()->all());
        // A returned student is not a current dropout as of the selected month end.
        // Use all campuses here so a return at another campus retires the old withdrawal too.
        $monthEnd=CarbonImmutable::parse($filters['month'].'-01')->endOfMonth()->toDateString();
        $superseded=GepEnrollment::where('term_assignment_id',$term->id)->where('enrollment_status','withdrawn')->pluck('id')
            ->diff(GepEnrollment::withoutSupersededWithdrawals($monthEnd)->where('term_assignment_id',$term->id)->pluck('id'))->flip();
        $withdrawals=new Collection($withdrawals->reject(fn($record)=>$superseded->has($record->id))->values()->all());
        $undatedWithdrawals=$withdrawals->filter(fn($record)=>!$record->withdrawn_on&&$record->enrollment_status==='withdrawn'
            &&(!$record->enrolled_on||$record->enrolled_on->toDateString()<=CarbonImmutable::parse($filters['month'].'-01')->endOfMonth()->toDateString()))->count();
        $summary=app(GepStudentStatisticsDetail::class)->summarize($records,$withdrawals,$filters['month']);
        $title='Student Statistics for '.CarbonImmutable::parse($filters['month'].'-01')->format('F Y');
        $termLabel=$term->academicYear->academic_year.' / '.$term->term->term_name;
        $logo=app(GepReportBranding::class)->logo();
        $reportDate=CarbonImmutable::parse($filters['report_date'])->format('d-M-Y');
        $signatories=\App\Models\GepReportSignatory::whereIn('campus_id',$ids)->get()->keyBy('campus_id');
        $data=compact('filters','campuses','terms','term','title','termLabel','logo','reportDate','signatories','undatedWithdrawals')+$summary;
        if($includeRoster){
            $end=CarbonImmutable::parse($filters['month'].'-01')->endOfMonth()->toDateString();
            $data['listRecords']=$records->filter(fn($record)=>GepStudentStatisticsDetail::includedAt($record,$end))->values();
        }
        if($includeMovements){
            $start=$filters['month'].'-01';
            $end=CarbonImmutable::parse($start)->endOfMonth()->toDateString();
            $withdrawals->load(['gepStudent','group']);
            // This list covers withdrawals in the selected term, independent
            // of the report month used by the statistics and transfer list.
            $data['dropRecords']=$withdrawals
                ->unique(fn($r)=>implode(':',[$r->campus_id,$r->level_id,$r->class_id,$r->class_type_id,$r->id,$r->withdrawn_on?->toDateString()]))->values();
            $history=DB::table('tb_gep_enrollment_history')->where('action','transferred')
                ->where('before_values->term_assignment_id',$term->id)->whereIn('before_values->campus_id',$ids)->orderBy('id')->get();
            $snapshots=new Collection;$transfers=collect();
            foreach($history as $event){
                $before=json_decode($event->before_values,true)??[];$after=json_decode($event->after_values,true)??[];
                $date=$after['effective_on']??null;
                if(!$date || $date<$start || $date>$end)continue;
                $source=(new GepEnrollment)->forceFill([...$before,'id'=>$event->enrollment_id]);
                $destination=(new GepEnrollment)->forceFill([...$after,'id'=>$event->enrollment_id]);
                $snapshots->push($source,$destination);
                $transfers->push(['before'=>$source,'after'=>$destination,'date'=>$date,'reason'=>$after['reason']??'','notes'=>$after['transfer_notes']??'']);
            }
            $snapshots->load(['gepStudent','campus','level','schoolClass','group']);
            $data['transferRecords']=$transfers;
            $data['exportCampuses']=$campuses->whereIn('id',$ids)->values();
        }
        return $data;
    }

    public function index(Request $request)
    {
        return response()->view('gep.student-statistics-detail',$this->payload($request))->header('Cache-Control','private, no-store');
    }

    public function download(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','pdf','xlsx','xlsx-cen','xlsx-campus']),404);
        $data=$this->payload($request,in_array($format,['xlsx-cen','xlsx-campus']),$format==='xlsx-campus');
        if($format==='xlsx-campus'){
            $campus=$data['exportCampuses']->count()===1?$data['exportCampuses']->first()->campus_name_en:'ALL_CAMPUSES';
            $filename=preg_replace('/[^A-Za-z0-9 _-]/','_',$campus.'_'.$data['term']->academicYear->academic_year.'-'.$data['term']->term->term_name).'_Statistics_List_Report.xlsx';
            return response(app(\App\Support\GepCampusStatisticsExport::class)->xlsx($data))
                ->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->header('Content-Disposition','attachment; filename="'.$filename.'"')->header('Cache-Control','private, no-store');
        }
        if($format==='xlsx-cen'){
            $filename=strtoupper(CarbonImmutable::parse($data['filters']['month'].'-01')->format('F_Y')).'_GEP Student_Statistics.xlsx';
            return response(app(\App\Support\GepCenStatisticsExport::class)->xlsx($data))
            ->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition','attachment; filename="'.$filename.'"')->header('Cache-Control','private, no-store');
        }
        if($format==='print')return response()->view('gep.student-statistics-detail-print',$data)->header('Cache-Control','private, no-store');
        if($format==='xlsx')return response(app(\App\Support\GepStatisticsDetailExport::class)->xlsx($data))
            ->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition','attachment; filename="gep-student-statistics-detail.xlsx"')->header('Cache-Control','private, no-store');
        $temp=storage_path('app/private/gep-statistics-detail-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$temp,'margin_left'=>6,'margin_right'=>6,'margin_top'=>6,'margin_bottom'=>8,'default_font'=>'dejavusans','default_font_size'=>8]);
        $pdf->SetTitle($data['title']);
        $pdf->SetHTMLFooter('<div style="text-align:right;font-size:7pt">Page {PAGENO} of {nbpg}</div>');
        $pdf->WriteHTML(view('gep.student-statistics-detail-pdf',$data)->render());
        return response($pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN))->header('Content-Type','application/pdf')
            ->header('Content-Disposition','attachment; filename="gep-student-statistics-detail.pdf"')->header('Cache-Control','private, no-store');
    }
}
