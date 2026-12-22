<?php

namespace App\Support;

/** Match the editable WMI workbooks to the A4 report palette and print area. */
class WmiReportSpreadsheet
{
    public static function worksheet(string $xml, float $marginMm): string
    {
        $margin=number_format($marginMm/25.4,4,'.','');
        $xml=preg_replace('~<pageMargins\b[^>]*/>~','<pageMargins left="'.$margin.'" right="'.$margin.'" top="'.$margin.'" bottom="'.$margin.'" header="0" footer="0"/>',$xml);
        // These reports already contain their own headers on each explicit page.
        return preg_replace('~<pane\b[^>]*/>~','',$xml);
    }

    public static function styles(string $xml, bool $statistics=false,bool $latinBody=false): string
    {
        $doc=new \DOMDocument;$doc->loadXML($xml);
        foreach($doc->getElementsByTagName('font') as $index=>$font){
            $font->getElementsByTagName('sz')->item(0)->setAttribute('val',match($index){1=>'20',6=>'14',default=>'9'});
        }
        if($latinBody)$doc->getElementsByTagName('font')->item(3)->getElementsByTagName('name')->item(0)->setAttribute('val','Calibri');
        foreach([2=>$statistics?'DAE4F2':'DCE5F2',3=>'DEEBF7',6=>'FFF2CC'] as $index=>$color){
            $doc->getElementsByTagName('fills')->item(0)->childNodes->item($index)->getElementsByTagName('fgColor')->item(0)->setAttribute('rgb','FF'.$color);
        }
        foreach($doc->getElementsByTagName('borders')->item(0)->getElementsByTagName('color') as $color)$color->setAttribute('rgb','FF111111');
        $ns=$doc->documentElement->namespaceURI;
        $fills=$doc->getElementsByTagName('fills')->item(0);
        $fill=function(string $color)use($fills){
            $node=$fills->childNodes->item(2)->cloneNode(true);$node->getElementsByTagName('fgColor')->item(0)->setAttribute('rgb','FF'.$color);
            $index=$fills->childNodes->length;$fills->appendChild($node);$fills->setAttribute('count',$fills->childNodes->length);return $index;
        };
        $blue=$fill('4676C7');$stripe=$fill('F1F1F1');$summary=$fill('F6F8FC');
        $fonts=$doc->getElementsByTagName('fonts')->item(0);$white=$fonts->childNodes->item(2)->cloneNode(true);
        $color=$doc->createElementNS($ns,'color');$color->setAttribute('rgb','FFFFFFFF');$white->appendChild($color);
        $whiteId=$fonts->childNodes->length;$fonts->appendChild($white);$fonts->setAttribute('count',$fonts->childNodes->length);
        $xfs=$doc->getElementsByTagName('cellXfs')->item(0);
        // Stable WMI styles: 12 blue total, 13/14 striped cells, 15 summary, 16 column header.
        foreach([[2,$blue,$whiteId],[3,$stripe,null],[4,$stripe,null],[4,$summary,null],[3,2,null]] as [$base,$fillId,$fontId]){
            $xf=$xfs->childNodes->item($base)->cloneNode(true);$xf->setAttribute('fillId',$fillId);
            if($latinBody&&in_array($base,[3,4],true))$xf->getElementsByTagName('alignment')->item(0)->setAttribute('vertical','top');
            if($fontId!==null)$xf->setAttribute('fontId',$fontId);
            $xfs->appendChild($xf);
        }
        if($latinBody)foreach([3,4] as $index)$xfs->childNodes->item($index)->getElementsByTagName('alignment')->item(0)->setAttribute('vertical','top');
        $xfs->setAttribute('count',$xfs->childNodes->length);
        return $doc->saveXML();
    }
}
