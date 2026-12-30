<?php
namespace App\Services;

use Illuminate\Support\Facades\Storage;

class StudentDisciplineIssuesWorkbook
{
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function create($issues,?string $logoPath=null): string
    {
        $path=tempnam(sys_get_temp_dir(),'specific-issues-');
        try{
            if(!copy(resource_path('templates/student-support/specific-issues.xlsx'),$path))throw new \RuntimeException('Unable to load the Specific Issues template.');
            $zip=new \ZipArchive;
            if($zip->open($path)!==true)throw new \RuntimeException('Unable to open the Specific Issues template.');
            try{
                $document=new \DOMDocument;$document->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));
                $xpath=new \DOMXPath($document);$xpath->registerNamespace('s',self::NS);
                $sheet=$document->documentElement;$data=$xpath->query('//s:sheetData')->item(0);
                foreach(iterator_to_array($data->childNodes) as $row)if((int)$row->getAttribute('r')>7)$data->removeChild($row);
                foreach(iterator_to_array($xpath->query('//s:mergeCells|//s:autoFilter|//s:rowBreaks|//s:headerFooter')) as $node)$sheet->removeChild($node);
                $merges=['A5:C5','A6:C6'];$rowNumber=8;$categoryNumber=0;
                foreach($issues->groupBy('parent_id') as $group){
                    $categoryNumber++;$first=$group->first();
                    $heading=$categoryNumber.' - '.implode(' | ',array_filter([$first->category_name_kh,$first->category_name_en]));
                    $this->row($document,$data,$rowNumber,28.05,[[$heading,12],['',12],['',12]]);
                    $merges[]='A'.$rowNumber.':C'.$rowNumber;$rowNumber++;
                    foreach($group->values() as $index=>$issue){
                        $this->row($document,$data,$rowNumber,$this->height($issue->name_kh,$issue->description_kh??''),[
                            [$categoryNumber.'.'.($index+1),6],[$issue->name_kh,4],[$issue->description_kh??'',3],
                        ]);
                        $this->row($document,$data,$rowNumber+1,$this->height($issue->name_en,$issue->description),[
                            ['',7],[$issue->name_en,5],[$issue->description,2],
                        ]);
                        $merges[]='A'.$rowNumber.':A'.($rowNumber+1);$rowNumber+=2;
                    }
                }
                if($issues->isEmpty()){
                    $this->row($document,$data,$rowNumber,28.05,[['No specific issues configured.',12],['',12],['',12]]);
                    $merges[]='A'.$rowNumber.':C'.$rowNumber;$rowNumber++;
                }
                $last=$rowNumber-1;
                $mergeCells=$document->createElementNS(self::NS,'mergeCells');$mergeCells->setAttribute('count',count($merges));
                foreach($merges as $ref){$merge=$document->createElementNS(self::NS,'mergeCell');$merge->setAttribute('ref',$ref);$mergeCells->appendChild($merge);}
                $sheet->insertBefore($mergeCells,$xpath->query('//s:pageMargins')->item(0));
                $xpath->query('//s:dimension')->item(0)->setAttribute('ref','A1:C'.$last);
                $pane=$xpath->query('//s:pane')->item(0);$pane->setAttribute('topLeftCell','A8');
                $selection=$xpath->query('//s:selection')->item(0);$selection->setAttribute('activeCell','A8');$selection->setAttribute('sqref','A8');
                $headerFooter=$document->createElementNS(self::NS,'headerFooter');
                $footer=$document->createElementNS(self::NS,'oddFooter');$footer->appendChild($document->createTextNode('&CPage &P of &N'));$headerFooter->appendChild($footer);
                $sheet->insertBefore($headerFooter,$xpath->query('//s:drawing')->item(0));
                $this->logo($zip,$document,$xpath,$logoPath);
                $zip->addFromString('xl/worksheets/sheet1.xml',$document->saveXML());

                // Only the five title/header strings remain shared; all live data is literal text.
                $strings=new \DOMDocument;$strings->loadXML($zip->getFromName('xl/sharedStrings.xml'));
                $items=iterator_to_array($strings->documentElement->childNodes);
                foreach(array_slice($items,5) as $item)$strings->documentElement->removeChild($item);
                $strings->documentElement->setAttribute('count','5');$strings->documentElement->setAttribute('uniqueCount','5');
                $zip->addFromString('xl/sharedStrings.xml',$strings->saveXML());
                $workbook=new \DOMDocument;$workbook->loadXML($zip->getFromName('xl/workbook.xml'));
                $workbookXpath=new \DOMXPath($workbook);$workbookXpath->registerNamespace('s',self::NS);
                foreach(iterator_to_array($workbookXpath->query('//s:definedNames')) as $node)$node->parentNode->removeChild($node);
                $names=$workbook->createElementNS(self::NS,'definedNames');
                foreach(['_xlnm.Print_Area'=>"'Specific Issue List'!\$A\$1:\$C\$".$last,'_xlnm.Print_Titles'=>"'Specific Issue List'!\$7:\$7"] as $key=>$value){
                    $name=$workbook->createElementNS(self::NS,'definedName');$name->setAttribute('name',$key);$name->setAttribute('localSheetId','0');$name->appendChild($workbook->createTextNode($value));$names->appendChild($name);
                }
                $workbook->documentElement->insertBefore($names,$workbookXpath->query('//s:calcPr')->item(0));
                $zip->addFromString('xl/workbook.xml',$workbook->saveXML());
            }finally{$zip->close();}
            return file_get_contents($path);
        }finally{if(is_file($path))unlink($path);}
    }

    private function row(\DOMDocument $document,\DOMElement $data,int $number,float $height,array $values): void
    {
        $row=$document->createElementNS(self::NS,'row');$row->setAttribute('r',$number);$row->setAttribute('ht',min(409,$height));$row->setAttribute('customHeight','1');
        foreach($values as $index=>[$value,$style]){
            $cell=$document->createElementNS(self::NS,'c');$cell->setAttribute('r',chr(65+$index).$number);$cell->setAttribute('s',$style);$cell->setAttribute('t','inlineStr');
            $inline=$document->createElementNS(self::NS,'is');$text=$document->createElementNS(self::NS,'t');$text->setAttributeNS('http://www.w3.org/XML/1998/namespace','xml:space','preserve');$text->appendChild($document->createTextNode($value??''));$inline->appendChild($text);$cell->appendChild($inline);$row->appendChild($cell);
        }
        $data->appendChild($row);
    }

    private function height(?string $name,?string $description): float
    {
        $lines=static fn($text,$width)=>array_sum(array_map(static fn($line)=>max(1,ceil(mb_strlen($line)/$width)),explode("\n",$text??'')));
        return max(30.6,max($lines($name,32),$lines($description,54))*17+8);
    }

    private function logo(\ZipArchive $zip,\DOMDocument $document,\DOMXPath $xpath,?string $path): void
    {
        $source=$path&&Storage::disk('public')->exists($path)?@imagecreatefromstring(Storage::disk('public')->get($path)):false;
        if(!$source){
            foreach(iterator_to_array($xpath->query('//s:drawing')) as $drawing)$drawing->parentNode->removeChild($drawing);
            return;
        }
        $scale=min(246/imagesx($source),87/imagesy($source));$cx=(int)round(imagesx($source)*$scale*9525);$cy=(int)round(imagesy($source)*$scale*9525);
        ob_start();imagepng($source);$png=ob_get_clean();imagedestroy($source);
        $zip->addFromString('xl/media/image1.png',$png);
        $drawing=preg_replace('/<((?:xdr|a):ext) cx="\d+" cy="\d+"\/>/','<$1 cx="'.$cx.'" cy="'.$cy.'"/>',$zip->getFromName('xl/drawings/drawing1.xml'));
        $zip->addFromString('xl/drawings/drawing1.xml',$drawing);
    }
}
