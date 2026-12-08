<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;

class CheckWmiReceiptOcr extends Command
{
    protected $signature='wmi:check-receipt-ocr {file? : Absolute path to a receipt image} {--fresh : Recheck this receipt without its cached result}';
    protected $description='Check local WMI receipt OCR runtime and optionally classify a receipt without exposing its text';

    public function handle(): int
    {
        $binary=config('services.wmi_receipt_ocr.binary','tesseract');
        $this->line('Receipt checker version: '.\App\Services\WmiReceiptCheck::VERSION);
        $this->line('OS: '.PHP_OS_FAMILY.' | PHP: '.PHP_VERSION);
        $this->line('Configured OCR: '.$binary.' | Languages: '.config('services.wmi_receipt_ocr.language','eng'));
        $ok=function_exists('imagecreatefromstring')&&function_exists('imagepng');
        $this->line('PHP GD: '.($ok?'OK':'MISSING'));
        foreach([['--version'],['--list-langs']] as $arguments){
            try{
                $process=new Process([$binary,...$arguments]);$process->setTimeout(10);$process->run();
                $this->line(trim(mb_substr($process->getOutput().$process->getErrorOutput(),0,2000)));
                if(!$process->isSuccessful())$ok=false;
            }catch(\Throwable $error){$this->error('Cannot execute OCR: '.$error->getMessage());$ok=false;}
        }
        $directory=storage_path('app/private/wmi-ocr-tmp');
        if(!is_dir($directory))@mkdir($directory,0700,true);
        $writable=is_dir($directory)&&is_writable($directory);$ok=$ok&&$writable;
        $this->line('Temporary storage: '.($writable?'WRITABLE':'NOT WRITABLE'));
        if($file=$this->argument('file')){
            $path=realpath($file);
            if(!$path||!is_file($path)||!is_readable($path)){$this->error('Receipt path is not readable.');return self::FAILURE;}
            $upload=new UploadedFile($path,basename($path),null,null,true);
            $result=app(\App\Services\WmiReceiptCheck::class)->inspect($upload,(bool)$this->option('fresh'));
            $this->line('Receipt result: '.$result['status'].' | Reason: '.$result['reason']);
            if($diagnostics=$result['diagnostics']??null){
                $this->line('Image size: '.$diagnostics['width'].' x '.$diagnostics['height']);
                foreach($diagnostics['passes'] as $pass=>$report){
                    $this->line('OCR pass: '.$pass.' | Executed: '.($report['readable']?'YES':'NO'));
                    foreach($report['signals'] as $name=>$found)$this->line('  '.$name.': '.($found?'FOUND':'MISSING'));
                }
            }
            $this->line('Receipt text and bank details are not printed.');
        }
        $this->line('Run this command as the PHP web-service user too (usually www-data on Ubuntu).');
        return $ok?self::SUCCESS:self::FAILURE;
    }
}
