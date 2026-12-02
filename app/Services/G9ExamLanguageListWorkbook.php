<?php

namespace App\Services;

use App\Models\G9ExamLanguageSelection;
use App\Support\G9CandidateReport;
use DOMDocument;
use DOMXPath;
use ZipArchive;

/** Fill the supplied four-sheet template without replacing its layout/styles. */
class G9ExamLanguageListWorkbook
{
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private function addCampusColumn($doc,$xp): void
    {
        // Insert R after exam language (Q), moving the template's remarks to S.
        foreach($xp->query('//s:sheetData/s:row') as $row){
            $rn=$row->getAttribute('r');$row->setAttribute('spans','2:19');
            $remarks=$xp->query('s:c[@r="R'.$rn.'"]',$row)->item(0);
            if($remarks)$remarks->setAttribute('r','S'.$rn);
            $source=$xp->query('s:c[@r="Q'.$rn.'"]',$row)->item(0);
            if($source){$campus=$source->cloneNode(true);$campus->setAttribute('r','R'.$rn);$row->insertBefore($campus,$remarks);}
        }
        foreach($xp->query('//s:col') as $col)if($col->getAttribute('min')==='18'){$col->setAttribute('min','19');$col->setAttribute('max','19');$new=$col->cloneNode(true);$new->setAttribute('min','18');$new->setAttribute('max','18');$new->setAttribute('width','12');$col->parentNode->insertBefore($new,$col);}
        foreach($xp->query('//s:mergeCell') as $merge)$merge->setAttribute('ref',preg_replace('/:R(\d+)$/',':S$1',$merge->getAttribute('ref')));
        $this->put($doc,$xp,'R4','សាខា');
    }
    private function xml(string $xml): array{$doc=new DOMDocument;$doc->loadXML($xml);$xp=new DOMXPath($doc);$xp->registerNamespace('s',self::NS);return [$doc,$xp];}
    private function put($doc,$xp,string $ref,$value): void
    {
        $cell=$xp->query('//s:c[@r="'.$ref.'"]')->item(0);
        if(!$cell){
            preg_match('/^([A-Z]+)(\d+)$/',$ref,$match);$rn=$match[2];$row=$xp->query('//s:row[@r="'.$rn.'"]')->item(0);
            if(!$row)return;
            $cell=$doc->createElementNS(self::NS,'c');$cell->setAttribute('r',$ref);
            // Excel requires cells in ascending column order. Row 19 in the
            // supplied template begins at D, so B19 must be inserted before D19.
            $columnNumber=static function(string $address): int{$column=0;foreach(str_split(preg_replace('/\d+$/','',$address)) as $letter)$column=$column*26+ord($letter)-64;return $column;};
            $before=null;
            foreach($row->childNodes as $existing)if($existing instanceof \DOMElement&&$existing->localName==='c'&&$columnNumber($existing->getAttribute('r'))>$columnNumber($ref)){$before=$existing;break;}
            $row->insertBefore($cell,$before);
        }
        while($cell->firstChild)$cell->removeChild($cell->firstChild);
        $cell->removeAttribute('t');
        if(is_int($value)||is_float($value)){$node=$doc->createElementNS(self::NS,'v');$node->appendChild($doc->createTextNode((string)$value));$cell->appendChild($node);}
        else{$cell->setAttribute('t','inlineStr');$is=$doc->createElementNS(self::NS,'is');$text=$doc->createElementNS(self::NS,'t');$text->appendChild($doc->createTextNode((string)$value));$is->appendChild($text);$cell->appendChild($is);}
    }
    public function generate($rows,string $year): string
    {
        $rows->loadMissing(['student.nationalityCountry','student.familyMembers.occupationRecord','student.addressVillage','student.addressCommune','student.addressDistrict','student.addressProvince','student.birthVillage','student.birthCommune','student.birthDistrict','student.birthProvince']);
        ExamLanguageFamilyMembers::load($rows);
        $choices=G9ExamLanguageSelection::where('academic_year_id',$rows->first()->academic_year_id)->whereIn('student_id',$rows->pluck('student_id'))->get()->keyBy('student_id');
        $groups=[1=>collect(),2=>collect(),3=>collect()];$unselected=0;
        foreach($rows as $row){$sheet=match($choices->get($row->student_id)?->exam_language){'khmer'=>1,'english'=>2,'not_exam'=>3,default=>null};if($sheet)$groups[$sheet]->push($row);else $unselected++;}
        $forms=app(G9ExamLanguageForms::class);$campuses=$rows->pluck('campus.campus_name_en')->filter()->unique()->implode(', ');
        $path=tempnam(sys_get_temp_dir(),'g9-language-list-');copy(resource_path('templates/g9-exam-language-list.xlsx'),$path);
        try{
            $zip=new ZipArchive;if($zip->open($path)!==true)throw new \RuntimeException('Cannot open G9 list template.');
            foreach($groups as $number=>$records){
                [$doc,$xp]=$this->xml($zip->getFromName('xl/worksheets/sheet'.$number.'.xml'));
                $this->addCampusColumn($doc,$xp);
                $data=$xp->query('//s:sheetData')->item(0);$prototype=$xp->query('//s:row[@r="5"]')->item(0)->cloneNode(true);
                foreach(iterator_to_array($xp->query('//s:sheetData/s:row[number(@r)>=5]')) as $r)$data->removeChild($r);
                $this->put($doc,$xp,'B2','ឆ្នាំសិក្សា៖ '.G9CandidateReport::digits($year).' (សាខា '.$campuses.')');
                if($records->isEmpty()){$data->appendChild($prototype);foreach(range('B','S') as $col)$this->put($doc,$xp,$col.'5','');}
                foreach($records->values() as $i=>$e){
                    $rn=$i+5;$r=$prototype->cloneNode(true);$r->setAttribute('r',(string)$rn);
                    foreach($r->childNodes as $c)if($c instanceof \DOMElement&&$c->localName==='c')$c->setAttribute('r',preg_replace('/\d+$/',(string)$rn,$c->getAttribute('r')));
                    $data->appendChild($r);$f=$forms->form($e);$choice=$choices->get($e->student_id);
                    $gender=match(mb_strtolower(trim((string)$e->student->gender))){'male','m','ប្រុស'=>'ប្រុស','female','f','ស្រី'=>'ស្រី',default=>''};
                    $values=[$i+1,$f['name_kh'],$f['name_en'],$gender,$f['dob'],$f['nationality'],$f['birthplace'],G9ExamLanguageForms::currentAddress($e->student),(string)$f['student_code'],$f['grade'],\App\Support\PhoneNumber::formatCambodian($choice->phone_number),$f['father'],$f['father_occupation'],$f['mother'],$f['mother_occupation'],['khmer'=>'Khmer','english'=>'English','not_exam'=>'Not Exam'][$choice->exam_language],$e->campus?->campus_name_en??'',$choice->reason??''];
                    foreach($values as $ci=>$value)$this->put($doc,$xp,chr(66+$ci).$rn,$value??'');
                }
                $xp->query('//s:dimension')->item(0)->setAttribute('ref','B1:S'.max(5,$records->count()+4));
                $zip->addFromString('xl/worksheets/sheet'.$number.'.xml',$doc->saveXML());
            }
            [$doc,$xp]=$this->xml($zip->getFromName('xl/worksheets/sheet4.xml'));
            // The sample has two unrelated comparison tables containing broken
            // formulas to the right. Retain the main A:E statistics layout.
            foreach(iterator_to_array($xp->query('//s:c')) as $cell)if(preg_match('/^([A-Z]+)/',$cell->getAttribute('r'),$m)&& (strlen($m[1])>1||strcmp($m[1],'E')>0))$cell->parentNode->removeChild($cell);
            $merges=$xp->query('//s:mergeCells')->item(0);
            foreach(iterator_to_array($xp->query('//s:mergeCell')) as $merge)if(preg_match('/^([A-Z]+)/',$merge->getAttribute('ref'),$m)&&strcmp($m[1],'E')>0)$merges->removeChild($merge);
            $merges?->setAttribute('count',(string)$xp->query('//s:mergeCell')->length);
            foreach(iterator_to_array($xp->query('//s:col')) as $col){if((int)$col->getAttribute('min')>5)$col->parentNode->removeChild($col);elseif((int)$col->getAttribute('max')>5)$col->setAttribute('max','5');}
            $xp->query('//s:dimension')->item(0)->setAttribute('ref','A2:E29');
            $this->put($doc,$xp,'A10','ឆ្នាំសិក្សា៖ '.G9CandidateReport::digits($year));$this->put($doc,$xp,'A11','សាខា '.$campuses);
            foreach([13=>2,14=>1,15=>3,16=>null] as $rn=>$sheet){$set=$sheet?$groups[$sheet]:$rows;$male=$set->filter(fn($e)=>in_array(mb_strtolower(trim((string)$e->student->gender)),['male','m','ប្រុស'],true))->count();$female=$set->filter(fn($e)=>in_array(mb_strtolower(trim((string)$e->student->gender)),['female','f','ស្រី'],true))->count();foreach(['B'=>$set->count(),'C'=>$male,'D'=>$female] as $col=>$n)$this->put($doc,$xp,$col.$rn,$n);}
            $this->put($doc,$xp,'A17','មិនទាន់ជ្រើសរើស៖ '.$unselected);
            foreach(['A18','D18'] as $ref)$this->put($doc,$xp,$ref,'ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........');
            foreach(['A23','D23'] as $ref)$this->put($doc,$xp,$ref,'');$this->put($doc,$xp,'D24','នាយកសាខា');
            if($rows->pluck('campus_id')->unique()->count()===1){$s=app(ExamLanguageSignoffs::class)->get('g9',(int)$rows->first()->academic_year_id,(int)$rows->first()->campus_id);foreach(['prepared'=>['A18','A23','A24'],'approved'=>['D18','D23','D24']] as $role=>[$date,$name,$position]){if(!empty($s[$role.'_date']))$this->put($doc,$xp,$date,G9CandidateReport::khmerDate($s[$role.'_date']));if(!empty($s[$role.'_name']))$this->put($doc,$xp,$name,$s[$role.'_name']);if(!empty($s[$role.'_position']))$this->put($doc,$xp,$position,$s[$role.'_position']);}}
            $zip->addFromString('xl/worksheets/sheet4.xml',$doc->saveXML());
            $zip->deleteName('xl/calcChain.xml');[$doc,$xp]=$this->xml($zip->getFromName('xl/workbook.xml'));
            foreach(iterator_to_array($xp->query('//s:definedNames')) as $node)$node->parentNode->removeChild($node);
            foreach($xp->query('//s:workbookView') as $node)$node->setAttribute('activeTab','0');$zip->addFromString('xl/workbook.xml',$doc->saveXML());
            foreach(['xl/_rels/workbook.xml.rels','[Content_Types].xml'] as $part){$d=new DOMDocument;$d->loadXML($zip->getFromName($part));foreach(iterator_to_array($d->documentElement->childNodes) as $node)if($node instanceof \DOMElement&&(str_contains($node->getAttribute('Type'),'calcChain')||str_contains($node->getAttribute('PartName'),'calcChain')))$node->parentNode->removeChild($node);$zip->addFromString($part,$d->saveXML());}
            $zip->close();return file_get_contents($path);
        }finally{unlink($path);}
    }
}
