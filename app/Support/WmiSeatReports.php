<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** Adapt WMI registrations to the Scholarship seat report's shared page grid. */
class WmiSeatReports
{
    public function data(Collection $records,string $document): array
    {
        $renderer=app(ScholarshipSeatReports::class);
        $logo=app(ScholarshipExport::class)->reportLogo(2);
        $pages=[];
        $unassigned=$records->filter(fn($row)=>(int)$row->room_no<1||(int)$row->seat_no<1)->count();
        $groups=$records->filter(fn($row)=>(int)$row->room_no>0&&(int)$row->seat_no>0)
            ->groupBy(fn($row)=>$row->wmi_year_id.':'.$row->wmi_exam_center_id.':'.$row->room_no)
            ->sort(function($a,$b){
                $x=$a->first();$y=$b->first();
                return ($y->year->year<=>$x->year->year)?:strnatcasecmp($x->center->name,$y->center->name)?:($x->room_no<=>$y->room_no);
            });
        foreach($groups as $group){
            $first=$group->first();
            $students=$group->sortBy([['seat_no','asc'],['id','asc']])->map(fn($row)=>[
                'seat'=>$row->seat_no,'name'=>$row->student_name,'grade_number'=>$row->grade_contest,
            ])->values()->all();
            $grades=$group->pluck('grade_contest')->unique()->sortBy(fn($grade)=>$grade==='K'?0:(int)$grade)->implode(', ');
            $meta=['year'=>$first->year->year,'academic_year'=>(string)$first->year->year,'period_label'=>'WMI Year',
                'title'=>'WMI '.$first->year->year,
                'center_id'=>$first->wmi_exam_center_id,'center'=>$first->center->name,
                'exam_date'=>$first->year->contest_date?->format('F j, Y')??'Not set',
                'room'=>$first->room_no,'grade'=>$grades,'total'=>count($students)];
            $pages=[...$pages,...$renderer->seatPages($meta,$students,$document,$logo)];
        }
        if($document==='seat-labels')foreach($pages as &$page){
            foreach($page['rows'] as &$row)foreach($row['cells'] as &$cell){
                if($cell['style']==='label'){
                    $cell['dual_logos']=true;$cell['logo_width']=11;$cell['logo_height']=11;
                    $cell['sticker_note']='Preliminary Round - Cambodia';
                    $cell['lines'][0]['size']=13;$cell['lines'][0]['color']='#203c65';
                    $cell['lines'][2]['space_after']=3;
                    $grade=substr(explode('   ',$cell['lines'][3]['text'],2)[0],7);
                    $cell['lines'][3]['runs']=[
                        ['text'=>'Grade: ','size'=>8],
                        ['text'=>$grade,'size'=>12,'bold'=>true,'color'=>'#ed1c24'],
                        ['text'=>"   \u{00B7}   Room: ".$page['room'],'size'=>8],
                    ];
                }
                if(($cell['role']??null)==='title')$cell['lines'][0]['color']='#203c65';
            }
            unset($cell,$row);
        }
        unset($page);
        if($document==='room-plan')foreach($pages as &$page){
            $header=['height'=>24,'cells'=>[
                ['span'=>10,'style'=>'body','lines'=>[],'logo'=>true,'logo_width'=>26,'padding_y'=>0,'role'=>'wmi-western-logo','vertical_align'=>'top'],
                ['span'=>40,'style'=>'title','padding_y'=>0,'role'=>'wmi-report-title','lines'=>[
                    ['text'=>'WMI '.$page['year'],'size'=>20,'bold'=>true,'color'=>'#203c65'],
                    ['text'=>'Preliminary Round - Cambodia','size'=>11,'color'=>'#203c65'],
                ]],
                ['span'=>10,'style'=>'body','lines'=>[],'secondary_logo'=>true,'logo_width'=>20,'padding_y'=>0,'role'=>'wmi-report-logo','align'=>'right','vertical_align'=>'top'],
            ]];
            $rows=array_values(array_filter($page['rows'],fn($row)=>!in_array($row['cells'][0]['role']??null,['academic-year'],true)));
            // Replace the original standalone logo and title rows with one shared header.
            $page['rows']=[$header,...array_slice($rows,2)];
        }
        unset($page);
        return ['type'=>$document,'document'=>$document,'title'=>WmiCandidateReport::TYPES[$document],
            'secondaryLogoSrc'=>'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png'))),
            'pages'=>$pages,'orientation'=>'portrait','logoSrc'=>$logo,'logoUrl'=>null,'logoLabel'=>'School Logo 2','pdfExport'=>false,'worksheet_name'=>'WMI Seat Plan',
            'emptyMessage'=>'No candidates with assigned rooms and seats match the selected filters.',
            'reportNotice'=>$unassigned?$unassigned.' candidates without an assigned room or seat are excluded.':null];
    }
}
