<?php
namespace App\Services;

/** Grade 9 template using the same MoEYS formatting and date rules as Grade 12. */
class G9ExamLanguageMoeysWorkbook extends G12ExamLanguageMoeysWorkbook
{
    protected string $module='g9';
    protected bool $compactRows=true;

    public function generate($rows,string $year,string $stream,string $language='khmer'): string
    {
        $bytes=parent::generate($rows,$year,$stream,$language);
        $path=tempnam(sys_get_temp_dir(),'g9-moeys-stats-');file_put_contents($path,$bytes);
        $zip=new \ZipArchive;
        try{
            if($zip->open($path)!==true)throw new \RuntimeException('Cannot open G9 MoEYS workbook.');
            [$listDoc,$listXp]=$this->xml($zip->getFromName('xl/worksheets/sheet1.xml'));
            $listValue=fn($ref)=>$listXp->evaluate('string(//s:c[@r="'.$ref.'"]/s:is/s:t)');
            [$doc,$xp]=$this->xml($zip->getFromName('xl/worksheets/sheet2.xml'));
            $campus=$rows->first()->campus;
            $province=trim((string)$campus?->addressProvince?->province_name_kh);
            $location=$province===''||str_contains($province,'ភ្នំពេញ')?'រាជធានីភ្នំពេញ':'ខេត្ត'.preg_replace('/^ខេត្ត\s*/u','',$province);
            $this->put($doc,$xp,'A4','មន្ទីរអប់រំ យុវជន និងកីឡា '.$location);
            $this->put($doc,$xp,'A5',$listValue('A4'));
            $this->put($doc,$xp,'A7','សម្រាប់ឆ្នាំសិក្សា៖ '.\App\Support\G9CandidateReport::digits($year));
            $female=$rows->filter(fn($row)=>in_array(mb_strtolower(trim((string)$row->student->gender)),['female','f','ស្រី'],true))->count();
            foreach(range('A','J') as $column)$this->put($doc,$xp,$column.'12',0);
            foreach(['A'=>$rows->count(),'B'=>$female,'I'=>$rows->count(),'J'=>$female] as $column=>$count)$this->put($doc,$xp,$column.'12',$count);
            $this->put($doc,$xp,'K12','');
            $lastRow=(int)$listXp->query('//s:sheetData/s:row[last()]')->item(0)->getAttribute('r');
            $this->put($doc,$xp,'F14',$listValue('C'.($lastRow-2)));
            $this->put($doc,$xp,'F15',$listValue('C'.($lastRow-1)));
            $zip->addFromString('xl/worksheets/sheet2.xml',$doc->saveXML());
            \App\Support\ExcelTemplateCompatibility::clean($zip);$zip->close();
            return file_get_contents($path);
        }finally{unlink($path);}
    }
}
