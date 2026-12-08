<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Campus workbook using the supplied statistics, roster and movement layouts. */
class GepCampusStatisticsExport extends GepCenStatisticsExport
{
    public function xlsx(array $data): string
    {
        $this->layout=json_decode(file_get_contents(resource_path('report-templates/gep/campus-statistics-layout.json')),true,512,JSON_THROW_ON_ERROR);
        $sheets=[['name'=>'Statistics',...$this->campusStatistics($data)]];
        $used=['statistics'];
        foreach($data['exportCampuses'] as $campus){
            $name=$campus->campus_name_en;
            $records=$this->ordered($data['listRecords']->where('campus_id',$campus->id));
            foreach([
                ['Student List '.$name,$this->studentList($data,$name,$records,false)],
                ['Transfer Drop '.$name,$this->movements($data,$campus)],
                ['New Students '.$name,$this->studentList($data,$name,$records->where('student_type','new')->values(),true)],
            ] as [$label,$sheet]){
                $label=trim(str_replace(['\\','/',':','?','*','[',']'],' ',$label)," '\t\r\n");
                $base=mb_substr($label,0,31);$label=$base;$suffix=1;
                while(in_array(mb_strtolower($label),$used,true)){$tail=' '.++$suffix;$label=mb_substr($base,0,31-mb_strlen($tail)).$tail;}
                $used[]=mb_strtolower($label);$sheets[]=['name'=>$label,...$sheet];
            }
        }
        return $this->package($data,$sheets);
    }

    private function ordered($records)
    {
        return $records->sort(function($a,$b){
            if($order=($a->level?->sort_order??0)<=>($b->level?->sort_order??0))return $order;
            foreach([[$a->level?->level_name,$b->level?->level_name],[$a->schoolClass?->class_name,$b->schoolClass?->class_name],[$a->group?->group_code,$b->group?->group_code],[$a->gepStudent?->profile['full_name_en']??'',$b->gepStudent?->profile['full_name_en']??'']] as [$left,$right]){
                if($order=strnatcasecmp((string)$left,(string)$right))return $order;
            }
            return $a->id<=>$b->id;
        })->values();
    }

    private function campusStatistics(array $data): array
    {
        $layout=$this->layout['statistics'];$rows='';$rn=5;$merges=$layout['merges'];$subtotals=[];
        $keys=['m_total','m_female','a_total','a_female','e_total','e_female','total','female','old','new','monthly','cumulative','paid','unpaid'];
        foreach($data['exportCampuses'] as $campus){
            $section=collect($data['campusRows'])->first(fn($s)=>(int)$s['rows'][0]['campus_id']===(int)$campus->id)
                ??['name'=>$campus->campus_name_en,'rows'=>[],'counts'=>GepStudentStatisticsDetail::emptyCounts()];
            $rows.=$this->row(++$rn,[$section['name']],$layout['sectionStyles'],$layout['sectionHeight']);$merges[]='A'.$rn.':R'.$rn;$first=$rn+1;
            foreach($section['rows'] as $i=>$record){
                ++$rn;$counts=$record['counts'];$values=[$i+1,$record['level'],$record['class_type']];
                foreach($keys as $key)$values[]=$counts[$key];
                $values[]=$record['campus'];
                $values[9]=['formula'=>'SUM(D'.$rn.',F'.$rn.',H'.$rn.')','value'=>$counts['total']];
                $values[10]=['formula'=>'SUM(E'.$rn.',G'.$rn.',I'.$rn.')','value'=>$counts['female']];
                foreach(['m','a','e'] as $iGroup=>$group)if($counts[$group.'_total']===0){$values[3+$iGroup*2]='';$values[4+$iGroup*2]='';}
                $rows.=$this->row($rn,$values,$layout['bodyStyles'],$layout['bodyHeight']);
            }
            $last=$rn;++$rn;$values=['S. Total','',''];
            foreach($keys as $i=>$key){$col=chr(68+$i);$values[]=['formula'=>$last>=$first?'SUM('.$col.$first.':'.$col.$last.')':'SUM(0)','value'=>$section['counts'][$key]];}
            $values[]='';$rows.=$this->row($rn,$values,$layout['subtotalStyles'],$layout['subtotalHeight']);$merges[]='A'.$rn.':C'.$rn;$subtotals[]=$rn;
        }
        ++$rn;$values=['Grand Total','',''];
        foreach($keys as $i=>$key){$col=chr(68+$i);$values[]=['formula'=>$subtotals?'SUM('.implode(',',array_map(fn($r)=>$col.$r,$subtotals)).')':'SUM(0)','value'=>$data['grand'][$key]];}
        $values[]='';$rows.=$this->row($rn,$values,$layout['grandStyles'],$layout['grandHeight']);$merges[]='A'.$rn.':C'.$rn;
        $this->appendSignatories($data,$rows,$merges,$rn,18);
        return $this->sheet($layout,['A2'=>$data['title'],'A3'=>$data['termLabel']],$rows,$merges,'R',$rn,5,'landscape',(bool)$data['logo']);
    }

    private function studentList(array $data,string $campus,$records,bool $new): array
    {
        $layout=$this->layout[$new?'new':'roster'];$rn=$new?9:6;$first=$rn+1;$rows='';
        foreach($records as $i=>$record){
            ++$rn;$profile=$record->gepStudent?->profile??[];
            $values=$new
                ?[$i+1,$profile['full_name_en']??'',$this->gender($profile),$this->identifier($record),$this->date($profile['date_of_birth']??null),$this->level($record),$this->date($record->enrolled_on),$profile['home_phone']??'',$record->notes??'']
                :[$i+1,$profile['full_name_en']??'',$this->gender($profile),$this->date($profile['date_of_birth']??null),$this->identifier($record),$record->group?->group_code??'',$this->level($record),$record->notes??''];
            $rows.=$this->row($rn,$values,$layout['bodyStyles'],$layout['bodyHeight']);
        }
        if($records->isEmpty())$rows.=$this->row(++$rn,['','No students'],$layout['bodyStyles'],22);
        $id=$new?'D':'E';$last=$rn;++$rn;$values=array_fill(0,$new?9:8,'');$values[0]='Total Students';
        $values[$new?3:4]=['formula'=>'COUNTA('.$id.$first.':'.$id.$last.')','value'=>$records->count()];
        $rows.=$this->row($rn,$values,$layout['bodyStyles'],24);
        $merges=[...$layout['merges'],'A'.$rn.':'.($new?'C':'D').$rn];
        $titles=$new?['A6'=>'General English Program ('.$campus.')','A7'=>'GEP New Enrolment','A9'=>$data['termLabel']]:['A4'=>'Student List of '.$campus,'A5'=>$data['termLabel']];
        return $this->sheet($layout,$titles,$rows,$merges,$new?'I':'H',$rn,$new?9:6,'portrait',(bool)$data['logo']);
    }

    private function movements(array $data,$campus): array
    {
        $layout=$this->layout['movements'];$rows='';$rn=10;
        $transfers=$data['transferRecords']->filter(fn($t)=>(int)$t['before']->campus_id===(int)$campus->id)->values();
        $drops=$this->ordered($data['dropRecords']->where('campus_id',$campus->id));
        for($i=0;$i<max(1,$transfers->count(),$drops->count());$i++){
            $values=array_fill(0,21,'');
            if($event=$transfers->get($i)){
                $source=$event['before'];$destination=$event['after'];$profile=$source->gepStudent?->profile??[];
                array_splice($values,0,11,[$i+1,$profile['full_name_en']??'',$this->identifier($source),$this->gender($profile),$this->level($source),$source->group?->group_code??'',
                    $this->level($destination),$destination->group?->group_code??'',$this->date($event['date']),$destination->campus?->campus_name_en??'',$event['reason'].($event['notes']?' - '.$event['notes']:'')]);
            }
            if($drop=$drops->get($i)){
                $profile=$drop->gepStudent?->profile??[];
                array_splice($values,12,9,[$i+1,$profile['full_name_en']??'',$this->identifier($drop),$this->gender($profile),$drop->group?->group_code??'',$this->level($drop),$this->date($drop->withdrawn_on),$drop->withdrawal_reason??'',$profile['home_phone']??'']);
            }
            $rows.=$this->row(++$rn,$values,$layout['bodyStyles'],$layout['bodyHeight']);
        }
        $last=$rn;++$rn;$values=array_fill(0,21,'');$values[0]='Total Transfers';$values[2]=['formula'=>'COUNT(A11:A'.$last.')','value'=>$transfers->count()];
        $values[12]='Total Drop';$values[14]=['formula'=>'COUNT(M11:M'.$last.')','value'=>$drops->count()];
        $rows.=$this->row($rn,$values,$layout['bodyStyles'],24);
        // Reserve the template's otherwise empty top area for the report scope.
        $layout['header']=array_values(array_filter($layout['header'],fn($xml)=>$this->rowNumber($xml)!==6));
        $layout['header'][]=$this->row(6,[$campus->campus_name_en.' | '.$data['termLabel'].' | '.CarbonImmutable::parse($data['filters']['month'].'-01')->format('F Y')],$layout['bodyStyles'],24);
        // Keep header rows in ascending worksheet order.
        usort($layout['header'],fn($a,$b)=>$this->rowNumber($a)<=>$this->rowNumber($b));
        return $this->sheet($layout,['M8'=>'Drop Out List (Selected Term)'],$rows,[...$layout['merges'],'A6:U6','A'.$rn.':B'.$rn,'M'.$rn.':N'.$rn],'U',$rn,10,'landscape',(bool)$data['logo']);
    }

    private function rowNumber(string $xml): int { preg_match('/\br="(\d+)"/',$xml,$match);return (int)($match[1]??0); }
    private function identifier($record): string { return (string)($record->gepStudent?->student_identifier?:$record->gepStudent?->gep_code); }
    private function level($record): string { return trim(($record->level?->short_name?:$record->level?->level_name).' - '.$record->schoolClass?->class_name,' -'); }
    private function gender(array $profile): string { return match(strtolower(trim($profile['gender']??''))){'f','female'=>'F','m','male'=>'M',default=>''}; }
    private function date($value): int|string
    {
        if(!$value)return '';
        try{return (int)CarbonImmutable::parse('1899-12-30')->diffInDays(CarbonImmutable::parse($value)->startOfDay(),false);}catch(\Throwable){return '';}
    }
}
