<?php
namespace App\Support;

use Mpdf\Config\{ConfigVariables,FontVariables};
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class WmiExamCommitteePdf
{
    public function render(array $data): string
    {
        $temp=storage_path('app/private/wmi-committee-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=new Mpdf(['mode'=>'utf-8','format'=>'A4','tempDir'=>$temp,'margin_left'=>14,'margin_right'=>14,'margin_top'=>13,'margin_bottom'=>18,
            'fontDir'=>[...(new ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
            'fontdata'=>(new FontVariables)->getDefaults()['fontdata']+['committeekhmer'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF],'committeemuol'=>['R'=>'KhmerOSmuollight.ttf','useOTL'=>0xFF]],
            'default_font'=>'dejavusans','default_font_size'=>9]);
        $pdf->SetTitle('WMI '.$data['document']['year'].' - '.$data['document']['center'].' - Exam Committee');
        $pdf->shrink_tables_to_fit=1;
        if($data['committee']->status!=='issued'){$pdf->SetWatermarkText(strtoupper($data['committee']->status),.07);$pdf->showWatermarkText=true;}
        $footer=e($data['document']['footer']??'Western International School');
        $pdf->SetHTMLFooter('<table width="100%" style="font-size:8pt;color:#526278;border-top:1px solid #ced6df"><tr><td>'.$footer.'</td><td align="right">Page {PAGENO} of {nbpg}</td></tr></table>');
        // Browser layout rules (fixed overlays, media queries and box sizing)
        // are deliberately separate from mPDF's supported table layout rules.
        $html=preg_replace('/<style>.*?<\/style>/s','',view('wmi.committee-print',$data)->render());
        $pdf->WriteHTML('<style>'.file_get_contents(resource_path('css/pages/wmi-committee-pdf.css')).'</style>'.$html);
        return $pdf->Output('',Destination::STRING_RETURN);
    }
}
