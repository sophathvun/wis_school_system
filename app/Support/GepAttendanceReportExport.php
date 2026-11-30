<?php
namespace App\Support;

use Carbon\CarbonImmutable;
use Mpdf\{Mpdf,HTMLParserMode};
use Mpdf\Config\{ConfigVariables,FontVariables};
use Mpdf\Output\Destination;

class GepAttendanceReportExport
{
    public function xlsx(array $data): string
    {
        $statistics=$data['report']==='statistics';
        if($statistics){
            $headers=['No.','Student ID','Student Name Khmer','Student Name English','Gender','Campus','Level / Class / Type','Group','Present','Tardy','Excused','Unexcused','Total Absent'];
            $rows=$data['statistics']->values()->map(fn($r,$i)=>[$i+1,$r['code'],$r['name_kh'],$r['name_en'],$r['gender'],$r['campus'],$r['level'].' / '.$r['class'].' / '.$r['class_type'],$r['group'],$r['P'],$r['T'],$r['E'],$r['U'],$r['absent']])->all();
            $widths=[7,18,28,30,10,14,30,16,12,12,12,12,15];
        }else{
            $headers=['No.','Student ID','Student Name Khmer','Student Name English','Date','Campus','Level / Class / Type','Group','Status','Missed Sessions','Reason'];
            $rows=$data['studentRecords']->values()->map(fn($r,$i)=>[$i+1,$data['student']['code'],$data['student']['name_kh'],$data['student']['name_en'],CarbonImmutable::parse($r->attendance_date)->format('d-M-Y'),$r->campus_name_en,$r->level_name.' / '.$r->class_name.' / '.$r->type_name,$r->session_name,$r->status,(int)$r->missed_sessions,$r->remarks])->all();
            $widths=[7,18,28,30,18,14,30,16,12,16,55];
        }
        $totals=$data['summary'];$subtitle=$data['termLabel'].' | '.$data['dateRange'].' | '.($data['scopeLabel']?:'All permitted campuses')."\n".
            'P: '.($totals['P']??0).' | T: '.($totals['T']??0).' | E: '.($totals['E']??0).' | U: '.($totals['U']??0).' | Total Absent: '.(($totals['E']??0)+($totals['U']??0));
        return app(AttendanceRecordExport::class)->tableXlsx($statistics?'GEP Attendance Statistics':'GEP Student Attendance Detail',$subtitle,$headers,$rows,$widths,$data['logo']??null);
    }
    public function pdf(array $data): string
    {
        $temp=storage_path('app/private/gep-attendance-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=new Mpdf(['mode'=>'utf-8','format'=>'A4-L','tempDir'=>$temp,'margin_left'=>10,'margin_right'=>10,'margin_top'=>12,'margin_bottom'=>12,
            'fontDir'=>[...(new ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
            'fontdata'=>(new FontVariables)->getDefaults()['fontdata']+['gepattendancekhmer'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF]],
            'default_font'=>'dejavusans','default_font_size'=>9]);
        $pdf->SetTitle($data['report']==='statistics'?'GEP Attendance Statistics':'GEP Student Attendance Detail');
        $pdf->SetHTMLFooter('<div style="text-align:right;font-size:8pt">Page {PAGENO} of {nbpg}</div>');
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/gep-attendance-report-print.css')),HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(view('gep.attendance-report-print',$data+['pdfExport'=>true])->render());
        return $pdf->Output('',Destination::STRING_RETURN);
    }
}
