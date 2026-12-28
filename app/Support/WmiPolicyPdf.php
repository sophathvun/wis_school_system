<?php
namespace App\Support;
use Mpdf\{Mpdf,Output\Destination};
use Mpdf\Config\{ConfigVariables,FontVariables};
class WmiPolicyPdf
{
    public function render(array $policy): string
    {
        $temp=storage_path('app/private/wmi-policy-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=new Mpdf(['mode'=>'utf-8','format'=>$policy['kind']==='schedule'?'A4-L':'A4','tempDir'=>$temp,'margin_left'=>17,'margin_right'=>17,'margin_top'=>15,'margin_bottom'=>17,
            'fontDir'=>[...(new ConfigVariables)->getDefaults()['fontDir'],public_path('fonts/khmer')],
            'fontdata'=>(new FontVariables)->getDefaults()['fontdata']+['policykhmer'=>['R'=>'KhmerOSsiemreap.ttf','useOTL'=>0xFF]],'default_font'=>'dejavusans','default_font_size'=>10]);
        $pdf->autoScriptToLang=true;$pdf->autoLangToFont=true;
        $pdf->SetTitle('WMI '.$policy['year'].' - '.$policy['content']['title']);
        $landscape=$policy['kind']==='schedule';
        $pdf->SetHTMLHeader('<div style="position:absolute;top:8mm;left:8mm;width:'.($landscape?'281':'194').'mm;height:'.($landscape?'194':'281').'mm;border:1.5mm solid #3177ad;"></div>');
        $pdf->SetHTMLFooter('<div style="text-align:right;font-size:8pt;color:#64748b">Revision '.$policy['revision'].' · Page {PAGENO} of {nbpg}</div>');
        if($policy['status']!=='approved'){$pdf->SetWatermarkText('DRAFT',.07);$pdf->showWatermarkText=true;}
        $html=view('wmi.policy-print',['policy'=>$policy,'pdfMode'=>true])->render();
        $html=preg_replace('/<style>.*?<\/style>/s','',$html);
        $pdf->WriteHTML('<style>'.file_get_contents(resource_path('css/pages/wmi-policy-pdf.css')).'</style>'.$html);
        return $pdf->Output('',Destination::STRING_RETURN);
    }
}
