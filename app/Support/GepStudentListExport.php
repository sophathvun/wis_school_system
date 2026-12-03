<?php

namespace App\Support;

use Mpdf\{Mpdf, HTMLParserMode};
use Mpdf\Config\{ConfigVariables, FontVariables};
use Mpdf\Output\Destination;

class GepStudentListExport
{
    public function xlsx(array $data): string
    {
        $headers = ['No.','Student ID','Khmer Name','English Name','Gender','Date of Birth','Campus','Level','Class','Class Type','Group','Status'];
        $rows = $data['records']->values()->map(fn($e,$i) => [$i+1,$e->gepStudent->student_identifier,
            $e->gepStudent->profile['full_name_kh']??'', $e->gepStudent->profile['full_name_en']??'',
            $e->gepStudent->profile['gender']??'', $e->gepStudent->profile['date_of_birth']??'',
            $e->campus?->campus_name_en,$e->level?->level_name,$e->schoolClass?->class_name,$e->classType?->type_name,$e->group?->session_name,ucfirst($e->enrollment_status)])->all();
        $subtitle = $data['termLabel'].' | '.($data['scopeLabel']?:'All permitted campuses').' | '.ucfirst($data['filters']['enrollment_status']??'All statuses')."\nTotal: ".$data['total'].' | M: '.$data['male'].' | F: '.$data['female'];
        $widths=[7,18,28,30,10,18,14,14,14,18,14,16];
        if($data['contactList']??false){
            array_push($headers,'Home Phone','Mother Phone','Father Phone');
            foreach($data['records']->values() as $index=>$record)array_push($rows[$index],...array_values($record->contact_phones??['home'=>'','mother'=>'','father'=>'']));
            array_push($widths,20,20,20);
        }
        return app(AttendanceRecordExport::class)->tableXlsx('GEP '.($data['reportLabel']??'Student List'),$subtitle,$headers,$rows,$widths,$data['logo']??null);
    }

    public function pdf(array $data): string
    {
        $temp = storage_path('app/private/gep-student-list-pdf');
        if (!is_dir($temp)) mkdir($temp,0755,true);
        $pdf = new Mpdf(['mode'=>'utf-8','format'=>'A4-L','tempDir'=>$temp,'margin_left'=>10,'margin_right'=>10,'margin_top'=>12,'margin_bottom'=>12,
            'fontDir'=>[...(new ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
            'fontdata'=>(new FontVariables)->getDefaults()['fontdata']+['gepattendancekhmer'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF]],
            'default_font'=>'dejavusans','default_font_size'=>9]);
        $pdf->SetTitle('GEP '.($data['reportLabel']??'Student List'));
        $pdf->SetHTMLFooter('<div style="text-align:right;font-size:8pt">Page {PAGENO} of {nbpg}</div>');
        $pdf->WriteHTML(file_get_contents(resource_path('css/pages/gep-attendance-report-print.css')),HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(view('gep.student-list-print',$data+['pdfExport'=>true])->render());
        return $pdf->Output('',Destination::STRING_RETURN);
    }
}
