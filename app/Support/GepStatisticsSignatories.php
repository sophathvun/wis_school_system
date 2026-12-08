<?php
namespace App\Support;

use Carbon\CarbonImmutable;

class GepStatisticsSignatories
{
    public static function reportDate(array $data): string
    {
        return $data['reportDate']??CarbonImmutable::parse($data['filters']['report_date']??now('Asia/Phnom_Penh')->toDateString())->format('d-M-Y');
    }

    public static function blocks(array $data): array
    {
        $assignments=$data['signatories']??collect();$blocks=[];
        foreach($data['campusRows'] as $campus){
            $campusId=$campus['rows'][0]['campus_id']??0;
            $assignment=$assignments->get($campusId);
            $school=collect($data['campuses']??[])->firstWhere('id',$campusId);
            $location=trim($school?->addressProvince?->province_name_en??'');
            if(preg_match('/^(?:preah\s+)?sihanouk(?:\s*ville)?$/i',$location))$location='Preah Sihanouk Ville';
            $date=CarbonImmutable::parse($data['filters']['report_date']??self::reportDate($data))->format('F d, Y');
            $dateLine=($location!==''?$location.', ':'').$date.'.';
            $blocks[]=['campus'=>$campus['name'],'date_line'=>$dateLine,'prepared_name'=>$assignment?->prepared_by_name?:'-',
                'prepared_position'=>$assignment?->prepared_by_position?:'-','approved_name'=>$assignment?->approved_by_name?:'-',
                'approved_position'=>$assignment?->approved_by_position?:'-'];
        }
        return $blocks;
    }

    public static function excelRows(array $data,int $columns): array
    {
        $rows=[];$half=(int)($columns/2);
        $add=function(string $left,string $right='',bool $full=false,int $height=22)use(&$rows,$columns,$half){
            $values=array_fill(0,$columns,'');$values[0]=$left;if(!$full)$values[$half]=$right;
            $rows[]=['values'=>$values,'merges'=>$full?[[0,$columns-1]]:[[0,$half-1],[$half,$columns-1]],'height'=>$height];
        };
        $add('','',true,12);
        if(($data['undatedWithdrawals']??0)>0)$add($data['undatedWithdrawals'].' withdrawn enrollment(s) have no Withdrawn Date. Included in Cumulative Drop-Out; Monthly Drop-Out requires the actual date.','',true,30);
        $blocks=self::blocks($data);
        foreach($blocks as $block){
            if(count($blocks)>1)$add($block['campus'],'',true);
            $add($block['date_line'],$block['date_line']);
            $add('Prepared By','Approved By');$add('','',false,36);
            $add($block['prepared_name'],$block['approved_name']);$add($block['prepared_position'],$block['approved_position']);
            $add('','',true,12);
        }
        return $rows;
    }
}
