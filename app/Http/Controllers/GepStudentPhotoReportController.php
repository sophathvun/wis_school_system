<?php
namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepTermAssignment,SchoolInfo};
use App\Support\GepReportPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GepStudentPhotoReportController
{
    public function payload(Request $request,bool $export=false): array
    {
        abort_unless(GepReportPermissions::allows($request->user(),'student-photos'),403);
        $filters=$request->validate(['term_assignment_id'=>'nullable|integer|min:1','campus_id'=>'nullable|integer|min:1','level_class'=>'nullable|regex:/^\d+:\d+$/','student_id'=>'nullable|integer|min:1','photo_size'=>'nullable|in:4x6,3x4']);
        $filters['photo_size']??='4x6';
        $campuses=SchoolInfo::where('status',1)->orderBy('campus_name_en')->get()->filter(fn($c)=>GepReportPermissions::allows($request->user(),'student-photos',(int)$c->id))->values();
        abort_unless($campuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>[$t->academicYear->academic_year,$t->sort_order])->values();
        if(!empty($filters['term_assignment_id']))abort_unless($terms->contains('id',(int)$filters['term_assignment_id']),422);
        $termCampusIds=!empty($filters['term_assignment_id'])
            ?GepEnrollment::where('term_assignment_id',$filters['term_assignment_id'])->whereIn('campus_id',$campuses->pluck('id'))
                ->whereIn('enrollment_status',['active','completed','graduated'])->distinct()->pluck('campus_id')
            :collect();
        $campuses=$campuses->whereIn('id',$termCampusIds)->values();
        if(!empty($filters['campus_id'])&&!$campuses->contains('id',(int)$filters['campus_id']))unset($filters['campus_id'],$filters['level_class'],$filters['student_id']);
        $ready=!empty($filters['term_assignment_id'])&&!empty($filters['campus_id']);
        if($export)abort_unless($ready,422,'Select an Academic Year / Term and Campus before printing.');
        $records=$ready?GepEnrollment::with(['gepStudent','campus','level','schoolClass'])->where('term_assignment_id',$filters['term_assignment_id'])
            ->where('campus_id',$filters['campus_id'])->whereIn('enrollment_status',['active','completed','graduated'])->get():collect();
        $records=$records->sortBy(fn($r)=>[$r->level?->sort_order,$r->schoolClass?->class_name,$r->gepStudent->profile['full_name_en']??''])->unique(fn($r)=>$r->level_id.':'.$r->class_id.':'.$r->gep_student_id)->values();
        $classes=$records->unique(fn($r)=>$r->level_id.':'.$r->class_id)->map(fn($r)=>['value'=>$r->level_id.':'.$r->class_id,'label'=>$r->level?->level_name.' - '.$r->schoolClass?->class_name])->values();
        if(!empty($filters['level_class'])&&!$classes->contains('value',$filters['level_class']))unset($filters['level_class'],$filters['student_id']);
        if(!empty($filters['level_class']))$records=$records->filter(fn($r)=>$r->level_id.':'.$r->class_id===$filters['level_class'])->values();
        $students=$records->pluck('gepStudent')->unique('id')->values();
        if(!empty($filters['student_id'])&&!$students->contains('id',(int)$filters['student_id']))unset($filters['student_id']);
        if(!empty($filters['student_id']))$records=$records->where('gep_student_id',(int)$filters['student_id'])->values();
        $root=realpath(Storage::disk('public')->path(''));
        $photoStudents=$records->map(function($r)use($root){
            $path=$r->gepStudent->photo_path?realpath(Storage::disk('public')->path($r->gepStudent->photo_path)):false;
            $available=$root&&$path&&str_starts_with(strtolower($path),strtolower($root.DIRECTORY_SEPARATOR))&&is_file($path)&&@getimagesize($path);
            return (object)['student_id'=>$r->gep_student_id,'campus_id'=>$r->campus_id,'grade_id'=>$r->level_id,'class_id'=>$r->class_id,
                'campus_name_en'=>$r->campus?->campus_name_en,'grade_label'=>$r->level?->level_name.' - '.$r->schoolClass?->class_name,
                'full_name_en'=>$r->gepStudent->profile['full_name_en']??'','full_name_kh'=>$r->gepStudent->profile['full_name_kh']??'',
                'student_code'=>$r->gepStudent->student_identifier,'photo_path'=>$available?$path:null,'photo_url'=>$available?Storage::disk('public')->url($r->gepStudent->photo_path):null];
        });
        $photos=$photoStudents->filter(fn($s)=>$s->photo_url);$photoMissingCount=$photoStudents->count()-$photos->count();$photoPages=collect();
        foreach($photos->groupBy(fn($s)=>$s->grade_id.':'.$s->class_id) as $group)foreach($group->chunk($filters['photo_size']==='3x4'?25:12) as $page)$photoPages->push($page->values());
        $hasDataFilter=$ready;
        return compact('filters','campuses','terms','classes','students','photoStudents','photoPages','photoMissingCount','hasDataFilter');
    }
    public function index(Request $request){return response()->view('gep.student-photos',$this->payload($request))->header('Cache-Control','private, no-store');}
    public function download(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','pdf']),404);$data=$this->payload($request,true);
        if($format==='print')return response()->view('reports.student-photo-print',$data)->header('Cache-Control','private, no-store');
        $temp=storage_path('app/private/gep-photos-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
        $pdf=new \Mpdf\Mpdf(['format'=>'A4','tempDir'=>$temp,'margin_left'=>10,'margin_right'=>10,'margin_top'=>10,'margin_bottom'=>10,'default_font'=>'dejavusans']);
        $pdf->SetTitle('GEP Student Photos');$small=$data['filters']['photo_size']==='3x4';$w=$small?30:40;$h=$small?40:60;$cols=$small?5:4;$step=$small?50:75;
        if($data['photoPages']->isEmpty())$pdf->WriteHTML('<p>No available student photos to print.</p>');
        foreach($data['photoPages'] as $pi=>$page){
            $pdf->AddPage();$pdf->SetFontSize(10);$first=$page->first();$pdf->WriteCell(0,7,$first->campus_name_en.' - '.$first->grade_label.' - '.$data['filters']['photo_size'].'cm');
            foreach($page as $i=>$s){
                $image=@imagecreatefromstring(file_get_contents($s->photo_path));if(!$image)continue;
                $iw=imagesx($image);$ih=imagesy($image);$scale=max($w/$iw,$h/$ih);$cw=(int)round($w/$scale);$ch=(int)round($h/$scale);
                $crop=imagecreatetruecolor($w*20,$h*20);imagecopyresampled($crop,$image,0,0,(int)(($iw-$cw)/2),(int)(($ih-$ch)/2),$w*20,$h*20,$cw,$ch);
                ob_start();imagejpeg($crop,null,95);$bytes=ob_get_clean();imagedestroy($crop);imagedestroy($image);
                $x=20+($i%$cols)*($w+4);$y=20+intdiv($i,$cols)*$step;
                $imageKey='photo'.$pi.'_'.$i;
                $pdf->imageVars[$imageKey]=$bytes;
                $pdf->Image('var:'.$imageKey,$x,$y,$w,$h,'jpg', '',true,false);
                $pdf->SetXY($x,$y+$h+1);$pdf->SetFontSize(6);$pdf->MultiCell($w,3,$s->full_name_en,0,'C');
            }
        }
        return response($pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN))->header('Content-Type','application/pdf')->header('Content-Disposition','attachment; filename="gep-student-photos.pdf"')->header('Cache-Control','private, no-store');
    }
}
