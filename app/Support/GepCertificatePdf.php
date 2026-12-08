<?php
namespace App\Support;

class GepCertificatePdf
{
    public function render($certificates,array $layout,bool $frame,bool $showQr=false): string
    {
        $fonts=(new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'];
        $map=['arial'=>'dejavusans','times'=>'dejavuserif'];
        foreach(GepCertificateTypography::fonts() as $key=>$font)if(isset($font['file'])){$map[$key]='gep'.$key;$fonts['gep'.$key]=['R'=>$font['file'],'B'=>$font['file'],'useOTL'=>str_contains($font['file'],'Khmer')?0xFF:0];}
        $temp=storage_path('app/private/gep-certificates-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4','orientation'=>'P','margin_left'=>0,'margin_right'=>0,'margin_top'=>0,'margin_bottom'=>0,'tempDir'=>$temp,
            'fontDir'=>[...(new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'],public_path('fonts/certificates'),public_path('fonts/khmer')],'fontdata'=>$fonts,'default_font'=>'dejavusans']);
        $pdf->SetTitle('GEP Certificate of Completion');$pdf->SetAuthor('Western International School');$pdf->SetAutoPageBreak(false);
        foreach($certificates as $certificate){
            $pdf->AddPage();if($frame)$pdf->Image(public_path('images/report-templates/gep-certificate/frame.jpg'),0,0,210,297,'jpg','',true,false);
            foreach($layout['fields'] as $key=>$field){
                $x=$field['x']*2.1;$y=$field['y']*2.97;$w=$field['width']*2.1;
                if($key==='photo'){$pdf->SetDrawColor(85,85,85);$pdf->SetLineWidth(.17);$pdf->SetDash(1,1);$pdf->Rect($x,$y,$w,$field['height']*2.97);$pdf->SetDash();continue;}
                if($key==='qr'){
                    if($showQr&&($certificate->certificate_qr_image??null)){
                        $pdf->Image($certificate->certificate_qr_image,$x,$y,$w,$w,'png');
                        $note='Verify: '.$certificate->certificate_verification_site;
                        $pdf->SetFont('dejavusans','',4.5);$size=4.5*min(1,($w-3)/max(.1,$pdf->GetStringWidth($note)));
                        $pdf->SetFont('dejavusans','',$size);$pdf->SetTextColor(51,65,85);
                        $noteWidth=$pdf->GetStringWidth($note);$noteY=$y+$w*.885;
                        $pdf->Image(public_path('images/report-templates/g9-certificate/verified.svg'),$x+($w-$noteWidth)/2-1.8,$noteY+.2,1.5,1.5,'svg');
                        $pdf->SetXY($x,$noteY);$pdf->Cell($w,2,$note,0,0,'C',false,$certificate->certificate_verification_url);
                        $pdf->SetFont('dejavusans','',6);$pdf->SetXY($x,$y+$w+.3);$pdf->Cell($w,3,'Scan to Verify.',0,0,'C');
                    }
                    continue;
                }
                $font=$map[$field['font']];$size=(float)$field['size'];$text=GepCertificateLayout::text($field['text']??'',$certificate->values);$lines=explode("\n",$text);
                $width=0;foreach($lines as $i=>$line){$pdf->SetFont($font,($field['bold']||($field['bold_first_line']&&$i===0))?'B':'',$size);$width=max($width,$pdf->GetStringWidth($line));}
                $size*=min(1,($w-1)/max(.1,$width));$size=max(6,$size);
                foreach($lines as $i=>$line){
                    $bold=$field['bold']||($field['bold_first_line']&&$i===0);$pdf->SetFont($font,$bold?'B':'',$size);$color=sscanf($field['color'],'#%02x%02x%02x');$pdf->SetTextColor(...$color);$lineY=$y+$i*$size*25.4/72*1.2;
                    if($key==='title'&&($field['curve']??0)>0){
                        $chars=mb_str_split($line);$widths=array_map(fn($c)=>$pdf->GetStringWidth($c),$chars);$positions=G9CertificateTitle::arc($widths,$w,(float)$field['curve']);
                        foreach($chars as $j=>$char){$pos=$positions[$j];$cx=$x+$pos['left'];$cy=$lineY+$pos['top'];$pdf->StartTransform();$pdf->Rotate(-$pos['rotation'],$cx+$pos['width']/2,$cy+$size*25.4/72*.8);$pdf->SetXY($cx,$cy);$pdf->Cell($pos['width'],$size*25.4/72*1.2,$char,0,0,'C');$pdf->StopTransform();}
                    }else{
                        $html='<div style="margin:0;padding:0;font-family:'.$font.';font-size:'.$size.'pt;font-weight:'.($bold?'bold':'normal').';color:'.$field['color'].';text-align:'.$field['align'].';line-height:1.2">'.e($line).'</div>';
                        $pdf->WriteFixedPosHTML($html,$x,$lineY,$w,$size*25.4/72*1.5,'hidden');
                    }
                }
            }
        }
        return $pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN);
    }
}
