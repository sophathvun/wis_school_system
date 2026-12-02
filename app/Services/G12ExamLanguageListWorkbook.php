<?php

namespace App\Services;

use App\Models\G12ExamLanguageSelection;
use App\Support\G9CandidateReport;
use DOMDocument;
use DOMXPath;
use ZipArchive;

/** Fill the supplied five-sheet template without replacing its layout/styles. */
class G12ExamLanguageListWorkbook
{
    private const NS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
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
        $rows->loadMissing(['academicTrack','student.nationalityCountry','student.familyMembers.occupationRecord','student.addressVillage','student.addressCommune','student.addressDistrict','student.addressProvince','student.birthVillage','student.birthCommune','student.birthDistrict','student.birthProvince']);
        ExamLanguageFamilyMembers::load($rows);
        $choices=G12ExamLanguageSelection::where('academic_year_id',$rows->first()->academic_year_id)->whereIn('student_id',$rows->pluck('student_id'))->get()->keyBy('student_id');
        $groups=[1=>collect(),2=>collect(),3=>collect(),4=>collect()];$unselected=0;
        foreach($rows as $row){$s=$choices->get($row->student_id);$sheet=match(true){$s?->exam_language==='not_exam'=>4,$s?->exam_language==='khmer'&&$s?->exam_stream==='science'=>1,$s?->exam_language==='khmer'&&$s?->exam_stream==='social_science'=>2,$s?->exam_language==='english'=>3,default=>null};if($sheet)$groups[$sheet]->push($row);else $unselected++;}
        $histories=app(G12G9ExamHistory::class)->forEnrollments($rows);$forms=app(G9ExamLanguageForms::class);
        $campuses=$rows->pluck('campus.campus_name_en')->filter()->unique()->implode(', ');
        $path=tempnam(sys_get_temp_dir(),'g12-language-list-');copy(resource_path('templates/g12-exam-language-list.xlsx'),$path);
        try{
            $zip=new ZipArchive;if($zip->open($path)!==true)throw new \RuntimeException('Cannot open G12 list template.');
            foreach($groups as $number=>$records){
                [$doc,$xp]=$this->xml($zip->getFromName('xl/worksheets/sheet'.$number.'.xml'));
                $data=$xp->query('//s:sheetData')->item(0);$prototype=$xp->query('//s:row[@r="6"]')->item(0)->cloneNode(true);
                foreach(iterator_to_array($xp->query('//s:sheetData/s:row[number(@r)>=6]')) as $r)$data->removeChild($r);
                $this->put($doc,$xp,'B2','ឆ្នាំសិក្សា៖ '.G9CandidateReport::digits($year).' (សាខា '.$campuses.')');
                if($records->isEmpty()){$data->appendChild($prototype);foreach(range('B','X') as $col)$this->put($doc,$xp,$col.'6','');}
                foreach($records->values() as $i=>$e){$rn=$i+6;$r=$prototype->cloneNode(true);$r->setAttribute('r',(string)$rn);foreach($r->childNodes as $c)if($c instanceof \DOMElement&&$c->localName==='c')$c->setAttribute('r',preg_replace('/\d+$/',(string)$rn,$c->getAttribute('r')));$data->appendChild($r);
                    $f=$forms->form($e);$s=$choices->get($e->student_id);$g9=$histories[$e->id];$gender=match(mb_strtolower(trim((string)$e->student->gender))){'male','m','ប្រុស'=>'ប្រុស','female','f','ស្រី'=>'ស្រី',default=>''};
                    $values=[$i+1,$f['name_kh'],$f['name_en'],$gender,(string)$f['student_code'],$f['dob'],$f['nationality'],$f['birthplace'],G12ExamLanguageChoices::currentAddress($e->student),G12ExamLanguageChoices::classLabel($e->schoolClass?->class_name),\App\Support\PhoneNumber::formatCambodian($s?->phone_number),$f['father'],$f['father_occupation'],$f['mother'],$f['mother_occupation'],['science'=>'វិទ្យាសាស្ត្រ','social_science'=>'វិទ្យាសាស្ត្រសង្គម'][$s?->exam_stream]??'',['khmer'=>'Khmer','english'=>'English','not_exam'=>'Not Exam'][$s?->exam_language]??'',filled($g9['exam_date'])?G9CandidateReport::khmerDate($g9['exam_date']):'',$g9['exam_center'],(string)$g9['room_number'],(string)$g9['seat_number'],$e->campus?->campus_name_en,$s?->reason??''];
                    foreach($values as $ci=>$value)$this->put($doc,$xp,chr(66+$ci).$rn,$value??'');
                }
                $xp->query('//s:dimension')->item(0)->setAttribute('ref','B1:X'.max(6,$records->count()+5));$zip->addFromString('xl/worksheets/sheet'.$number.'.xml',$doc->saveXML());
            }
            [$doc,$xp]=$this->xml($zip->getFromName('xl/worksheets/sheet5.xml'));
            $this->put($doc,$xp,'B10','ឆ្នាំសិក្សា៖ '.G9CandidateReport::digits($year));$this->put($doc,$xp,'B11',$campuses);
            foreach(['B20','F20'] as $ref)$this->put($doc,$xp,$ref,'ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........');foreach(['B25','F25'] as $ref)$this->put($doc,$xp,$ref,'');$this->put($doc,$xp,'F26','នាយកសាខា');
            $selected=$groups[1]->concat($groups[2])->concat($groups[3])->concat($groups[4]);
            foreach([14=>3,15=>1,16=>2,17=>4,18=>null] as $rn=>$sheet){$scope=$sheet?$groups[$sheet]:$selected;$col=68;foreach(['pt','full','all'] as $study){$set=$scope->filter(function($e)use($study){$g=strtoupper(str_replace('Ⅲ','III',G12ExamLanguageChoices::groupLabel($e)));return $study==='all'||($study==='pt'?in_array($g,['A','M'],true):$g==='III');});$male=$set->filter(fn($e)=>in_array(mb_strtolower(trim((string)$e->student->gender)),['male','m','ប្រុស'],true))->count();$female=$set->filter(fn($e)=>in_array(mb_strtolower(trim((string)$e->student->gender)),['female','f','ស្រី'],true))->count();foreach([$set->count(),$male,$female] as $n)$this->put($doc,$xp,chr($col++).$rn,$n);}}
            if($rows->pluck('campus_id')->unique()->count()===1){$s=app(ExamLanguageSignoffs::class)->get('g12',(int)$rows->first()->academic_year_id,(int)$rows->first()->campus_id);foreach(['prepared'=>['B20','B25','B26'],'approved'=>['F20','F25','F26']] as $role=>[$date,$name,$position]){if(!empty($s[$role.'_date']))$this->put($doc,$xp,$date,G9CandidateReport::khmerDate($s[$role.'_date']));if(!empty($s[$role.'_name']))$this->put($doc,$xp,$name,$s[$role.'_name']);if(!empty($s[$role.'_position']))$this->put($doc,$xp,$position,$s[$role.'_position']);}}
            $this->put($doc,$xp,'B19','មិនទាន់ជ្រើសរើស៖ '.$unselected);$zip->addFromString('xl/worksheets/sheet5.xml',$doc->saveXML());
            // Remove stale calculation caches and broken hidden names from the source.
            $zip->deleteName('xl/calcChain.xml');[$doc,$xp]=$this->xml($zip->getFromName('xl/workbook.xml'));foreach(iterator_to_array($xp->query('//s:definedNames')) as $node)$node->parentNode->removeChild($node);foreach($xp->query('//s:workbookView') as $node)$node->setAttribute('activeTab','0');$zip->addFromString('xl/workbook.xml',$doc->saveXML());
            foreach(['xl/_rels/workbook.xml.rels','[Content_Types].xml'] as $part){$d=new DOMDocument;$d->loadXML($zip->getFromName($part));foreach(iterator_to_array($d->documentElement->childNodes) as $node)if($node instanceof \DOMElement&&(str_contains($node->getAttribute('Type'),'calcChain')||str_contains($node->getAttribute('PartName'),'calcChain')))$node->parentNode->removeChild($node);$zip->addFromString($part,$d->saveXML());}
            \App\Support\ExcelTemplateCompatibility::clean($zip);
            $zip->close();return file_get_contents($path);
        }finally{unlink($path);}
    }
}
