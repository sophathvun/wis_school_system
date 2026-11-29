<?php

namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepStudent,GepTermAssignment,GepLevel,GepClass,GepClassType,GepGroup,BrandingSetting};
use App\Support\{GepIdCardPermissions as Access,GepIdCardLayout,StudentIdCardLayout,DocumentVerificationUrl};
use BaconQrCode\Renderer\{ImageRenderer,Image\SvgImageBackEnd,RendererStyle\RendererStyle};
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;
use App\Services\GepIdCardQrCodes;

class GepIdCardController
{
    private const FILTERS=['term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','enrollment_id'];
    private function rows()
    {
        return GepEnrollment::with(['gepStudent','termAssignment.academicYear','termAssignment.term','campus','level','schoolClass','classType','group'])->whereNotNull('active_slot');
    }

    public function index(Request $request)
    {
        abort_unless(Access::allows($request->user()),403);
        $filters=$request->validate(array_fill_keys(self::FILTERS,['nullable','integer'])+['print_scope'=>['nullable','in:student,class']]);
        $filters['print_scope']??='student';$campuses=Access::campuses($request->user());
        $terms=GepTermAssignment::with(['academicYear','term'])->whereIn('id',GepEnrollment::whereIn('campus_id',$campuses->pluck('id'))->select('term_assignment_id'))
            ->get()->sortByDesc(fn($term)=>[$term->academicYear->academic_year,(int)$term->sort_order])->values();
        if(empty($filters['term_assignment_id']))$filters['term_assignment_id']=($terms->firstWhere('lifecycle_status','started')??$terms->first())?->id;
        if(!empty($filters['term_assignment_id']))abort_unless($terms->contains('id',(int)$filters['term_assignment_id']),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $query=$this->rows()->whereIn('campus_id',$campuses->pluck('id'))->where('term_assignment_id',$filters['term_assignment_id']??0);
        $options=[];$clear=false;
        foreach(['campus_id','level_id','class_id','class_type_id','group_id'] as $key){
            $ids=(clone $query)->distinct()->pluck($key);
            $options[$key]=match($key){
                'campus_id'=>$campuses->whereIn('id',$ids)->values(),
                'level_id'=>GepLevel::whereIn('id',$ids)->orderBy('sort_order')->orderBy('level_name')->get(),
                'class_id'=>GepClass::whereIn('id',$ids)->orderBy('sort_order')->orderBy('class_name')->get(),
                'class_type_id'=>GepClassType::whereIn('id',$ids)->orderBy('sort_order')->orderBy('type_name')->get(),
                'group_id'=>GepGroup::whereIn('id',$ids)->orderBy('sort_order')->orderBy('session_name')->get(),
            };
            if($clear||(!empty($filters[$key])&&!$options[$key]->contains('id',(int)$filters[$key]))){unset($filters[$key]);$clear=true;}
            if(!empty($filters[$key]))$query->where($key,$filters[$key]);
        }
        $ready=collect(['term_assignment_id','campus_id','level_id','class_id'])->every(fn($key)=>!empty($filters[$key]));
        $rows=$ready?$query->get()->sortBy(fn($row)=>mb_strtolower($row->gepStudent->profile['full_name_en']??$row->gepStudent->student_identifier))->values():collect();
        $selected=null;
        if(!$clear && !empty($filters['enrollment_id'])){
            $selected=$rows->firstWhere('id',(int)$filters['enrollment_id']);
            abort_unless($selected,422,'The selected student is outside these filters. Choose a student again.');
        }
        $selected??=$rows->first();$filters['enrollment_id']=$selected?->id;
        $template=DB::table('tb_gep_id_card_template')->find(1);
        $permissions=collect(['view',...array_keys(Access::catalog())])->mapWithKeys(fn($action)=>[$action=>Access::allows($request->user(),$action,$selected?->campus_id)])->all();
        return view('gep.id-cards',[
            'canGenerateAll'=>Access::allows($request->user(),'generate-qr'),
            'missingQrCount'=>Access::allows($request->user(),'generate-qr')?GepIdCardQrCodes::missing(GepIdCardQrCodes::permitted($request->user()))->count():0,
            'filters'=>$filters,'terms'=>$terms,'options'=>$options,'rows'=>$rows,'selected'=>$selected,'ready'=>$ready,'cardPermissions'=>$permissions,
            'branding'=>BrandingSetting::current(),'cardLayout'=>StudentIdCardLayout::resolve($template?json_decode($template->layout,true):GepIdCardLayout::defaults()),
            'cardTemplateVersion'=>$template?->version??0,'cardTemplateReady'=>$template!==null,'canEditCardTemplate'=>$permissions['edit-template'],
        ]);
    }

    public static function verificationUrl(string $token): string
    {
        if(config('services.verification_url')||config('services.document_verification_base_url'))return DocumentVerificationUrl::route('gep.id-cards.public',['token'=>$token]);
        $base=rtrim((string)(config('services.public_qr_base_url')?:config('app.url')),'/');
        return $base.route('gep.id-cards.public',['token'=>$token],false);
    }

    public function generate(Request $request)
    {
        $data=$request->validate(['enrollment_id'=>['required','integer'],'print_scope'=>['nullable','in:student,class']]);
        $row=GepEnrollment::findOrFail($data['enrollment_id']);
        abort_unless(Access::allows($request->user(),'generate-qr',(int)$row->campus_id),403);
        $count=DB::transaction(function()use($request,$row,$data){
            GepTermAssignment::orderBy('id')->lockForUpdate()->get();
            $row=GepEnrollment::findOrFail($row->id);
            abort_unless(Access::allows($request->user(),'generate-qr',(int)$row->campus_id),403);
            $ids=collect([$row->gep_student_id]);
            if(($data['print_scope']??'student')==='class'){
                // Resolve the full class from server-owned placement, never arbitrary posted student IDs.
                $query=GepEnrollment::whereNotNull('active_slot');
                foreach(['term_assignment_id','campus_id','level_id','class_id'] as $key)$query->where($key,$row->$key);
                foreach(['class_type_id','group_id'] as $key)if($request->filled($key)){
                    if((int)$request->input($key)!==(int)$row->$key)throw ValidationException::withMessages([$key=>'The selected class changed. Refresh the list.']);
                    $query->where($key,$row->$key);
                }
                $ids=$query->pluck('gep_student_id')->unique();
            }
            $students=GepStudent::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            foreach($students as $student)GepIdCardQrCodes::ensure((int)$student->id);
            return $students->count();
        });
        return redirect()->route('gep.students.section',['studentSection'=>'id-card',...$request->only([...self::FILTERS,'print_scope'])])->with('id_card_success',$count.' student QR code'.($count===1?' is':'s are').' ready.');
    }

    public function generateAll(Request $request)
    {
        abort_unless(Access::allows($request->user(),'generate-qr'),403);
        $count=0;
        GepIdCardQrCodes::missing(GepIdCardQrCodes::permitted($request->user()))->select('id')->chunkById(100,function($students)use(&$count){
            foreach($students as $student)if(GepIdCardQrCodes::ensure((int)$student->id))$count++;
        });
        return redirect()->route('gep.students.section',['studentSection'=>'id-card',...$request->only([...self::FILTERS,'print_scope'])])
            ->with('id_card_success',$count.' missing student QR code'.($count===1?' was':'s were').' generated. Existing QR codes were preserved. New GEP enrollments receive QR codes automatically.');
    }

    public function saveTemplate(Request $request)
    {
        abort_unless(Access::allows($request->user(),'edit-template'),403);
        $data=$request->validate(['template_data'=>['required','json','max:100000'],'template_version'=>['required','integer','min:1']]);
        $decoded=json_decode($data['template_data'],true);
        $layout=Validator::make(is_array($decoded)?$decoded:[],GepIdCardLayout::rules())->validate();
        DB::transaction(function()use($data,$layout){
            $template=DB::table('tb_gep_id_card_template')->where('id',1)->lockForUpdate()->first();
            if(!$template||(int)$template->version!==(int)$data['template_version'])throw ValidationException::withMessages(['template_data'=>'The GEP template changed. Refresh before saving again.']);
            DB::table('tb_gep_id_card_template')->where('id',1)->update(['layout'=>json_encode(StudentIdCardLayout::resolve($layout),JSON_THROW_ON_ERROR),'version'=>$template->version+1,'updated_at'=>now()]);
        });
        return redirect()->route('gep.students.section',['studentSection'=>'id-card',...$request->only([...self::FILTERS,'print_scope'])])->with('id_card_success','GEP card template saved for all years and terms.');
    }

    public function printCards(Request $request)
    {
        $data=$this->index($request)->getData();
        abort_unless($data['selected'],422,'Choose a class and student before printing.');
        $action=$data['filters']['print_scope']==='class'?'print-class':'print-card';
        abort_unless(Access::allows($request->user(),$action,(int)$data['selected']->campus_id),403);
        $printRows=$data['filters']['print_scope']==='class'?$data['rows']:collect([$data['selected']]);
        if($printRows->contains(fn($row)=>blank($row->gepStudent->id_card_qr_code)))throw ValidationException::withMessages(['qr'=>'Generate QR codes for the selected cards before printing.']);
        return view('gep.id-card-print',[...$data,'printRows'=>$printRows]);
    }

    public function qr(Request $request,int $enrollment)
    {
        $row=GepEnrollment::with('gepStudent')->findOrFail($enrollment);
        abort_unless(Access::allows($request->user(),'view',(int)$row->campus_id),403);
        abort_unless(filled($row->gepStudent->id_card_qr_code),404);
        $renderer=new ImageRenderer(new RendererStyle(360,32),new SvgImageBackEnd());
        return response((new Writer($renderer))->writeString(self::verificationUrl($row->gepStudent->id_card_qr_code)),200,
            ['Content-Type'=>'image/svg+xml','Cache-Control'=>'private, no-store']);
    }

    public function publicCard(string $token)
    {
        $student=GepStudent::where('id_card_qr_code',$token)->firstOrFail();
        $rows=$student->enrollments()->with(['termAssignment.academicYear','termAssignment.term','campus','level','schoolClass','group'])->get();
        $ordered=$rows->sortByDesc(fn($row)=>[$row->termAssignment->academicYear->academic_year,(int)$row->termAssignment->sort_order,(int)$row->id]);
        $latest=$ordered->first(fn($row)=>$row->enrollment_status==='active'&&$row->termAssignment->lifecycle_status==='started')??$ordered->first();
        abort_unless($latest,404);
        // The page exposes identity and enrollment only; never address, phone, DOB or family information.
        $status=$latest->enrollment_status==='withdrawn'?'Withdrawn':($rows->contains(fn($row)=>$row->enrollment_status==='active'&&$row->termAssignment->lifecycle_status==='started')?'Active':'Inactive');
        return response()->view('gep.id-card-public',['identifier'=>$student->student_identifier,'nameKh'=>$student->profile['full_name_kh']??'',
            'nameEn'=>$student->profile['full_name_en']??'','status'=>$status,'year'=>$latest->termAssignment->academicYear->academic_year,
            'term'=>$latest->termAssignment->term->term_name,'campus'=>$latest->campus->campus_name_en,
            'placement'=>$latest->level->level_name.' / '.$latest->schoolClass->class_name,'group'=>$latest->group->session_name])
            ->header('Cache-Control','no-store, private')->header('X-Robots-Tag','noindex, nofollow')->header('Referrer-Policy','no-referrer');
    }
}
