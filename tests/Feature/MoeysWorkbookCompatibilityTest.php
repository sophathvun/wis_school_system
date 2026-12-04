<?php

it('commits replaced workbook styles before reading them for MoEYS titles',function(){
    // Reproduce libzip builds that return false for an entry changed but not committed.
    $zip=new class extends ZipArchive {
        public array $pending=[];
        public function addFromString(string $name,string $content,int $flags=ZipArchive::FL_OVERWRITE): bool
        {$result=parent::addFromString($name,$content,$flags);if($result)$this->pending[$name]=true;return $result;}
        public function getFromName(string $name,int $len=0,int $flags=0): string|false
        {return isset($this->pending[$name])?false:parent::getFromName($name,$len,$flags);}
        public function close(): bool{$result=parent::close();if($result)$this->pending=[];return $result;}
    };
    $file=tempnam(sys_get_temp_dir(),'moeys-compat-');
    copy(resource_path('templates/g9-exam-language-moeys.xlsx'),$file);
    try{
        expect($zip->open($file))->toBeTrue();
        $doc=new DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));
        $xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $styles=$zip->getFromName('xl/styles.xml');$zip->addFromString('xl/styles.xml',$styles);
        expect($zip->getFromName('xl/styles.xml'))->toBeFalse();
        $workbook=new class extends App\Services\G12ExamLanguageMoeysWorkbook {
            public function formatTitle(ZipArchive $zip,DOMXPath $xp):void{$this->styleTitle($zip,$xp,'A5');}
        };
        $workbook->formatTitle($zip,$xp);$zip->close();$zip->open($file);
        expect($zip->getFromName('xl/styles.xml'))->toContain('Khmer OS Muol Light');
    }finally{$zip->close();unlink($file);}
});
