<?php

use App\Http\Controllers\G9CertificateTrackingController;
use App\Models\{G9ExamCandidate,G9ExamCertificateFile,G9ExamCertificateTracking,User};
use App\Services\G9CertificateTracking;
use App\Support\{G9ExamFields,G9NationalExamPermissions as Access};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Blade,DB,Schema,Storage};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

beforeEach(function(){
    config(['g9_exam_storage.cloud_serve'=>false]);
    createG12NationalSchema();
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->softDeletes();});
    DB::table('tb_academic_year')->insert([['id'=>1,'academic_year'=>'2025-2026'],['id'=>2,'academic_year'=>'2024-2025']]);
    foreach(['2026_11_04_000002_create_g9_exam_candidates','2026_11_04_000004_preserve_g9_legacy_tracking',
        '2026_11_06_000002_add_g9_exam_attendance','2026_11_06_000003_add_g9_absence_reason','2026_11_07_000001_create_g9_certificate_tracking','2026_11_07_000002_create_g9_certificate_numbers'] as $migration)
        (require database_path('migrations/'.$migration.'.php'))->up();
    $this->tracking=app(G9CertificateTracking::class);$this->controller=app(G9CertificateTrackingController::class);
    $this->admin=User::find(1);
});

function g9PrintBrandingSchema(): void
{
    Schema::create('tb_branding_setting',function(Blueprint $t){$t->id();$t->string('report_logo_1_path')->nullable();$t->string('report_logo_2_path')->nullable();});
}

it('prints all eligible filtered certificates across pages without changing tracking',function(){
    g9PrintBrandingSchema();
    for($i=1;$i<=16;$i++)g9TrackedCandidate('batch-'.$i,['room_number'=>'2']);
    g9TrackedCandidate('other-room',['room_number'=>'3']);
    g9TrackedCandidate('failed',['room_number'=>'2','score_math'=>0,'eoy_average'=>0]);
    $input=['academic_year'=>1,'room'=>'2','status'=>'awaiting','per_page'=>'15','page'=>2];
    $data=$this->controller->data(g12Request($this->admin,$input),$this->tracking)->getData(true);
    expect($data['print_count'])->toBe(16)->and($data['records']['data'])->toHaveCount(1);
    $response=$this->controller->printFiltered(g12Request($this->admin,$input),$this->tracking,app(\App\Support\G9ProvisionalCertificate::class));
    $html=$response->getContent();
    expect(substr_count($html,'<article class="certificate-sheet">'))->toBe(16);
    expect($html)->not->toContain('other-room');
    expect(G9ExamCertificateTracking::count())->toBe(0)->and(G9ExamCertificateFile::count())->toBe(0);
});

it('returns certificate upload validation as JSON without redirecting to the form',function(){
    $this->withoutMiddleware();$this->actingAs($this->admin);
    $candidate=g9TrackedCandidate('upload-validation');
    // Exercise the real save action and exception renderer independently of workspace middleware.
    \Illuminate\Support\Facades\Route::post('/g9-national-exams/certificates/upload-validation-test',
        fn(\Illuminate\Http\Request $request)=>$this->controller->save($request,$candidate,$this->tracking));
    $url='/g9-national-exams/certificates/upload-validation-test';
    $this->from('/g9-national-exams/certificates')->postJson($url,[
        ...g9TrackingInput(),'receipt_file'=>UploadedFile::fake()->create('signed-copy.jpg',20481,'image/jpeg'),
    ])->assertUnprocessable()->assertJsonValidationErrors('receipt_file')->assertHeader('Content-Type','application/json');
    $this->from('/g9-national-exams/certificates')->postJson($url,[
        ...g9TrackingInput(),'printed_signed_date'=>'invalid-date',
    ])->assertUnprocessable()->assertJsonValidationErrors('printed_signed_date');
    expect(G9ExamCertificateFile::count())->toBe(0)->and(G9ExamCertificateTracking::count())->toBe(0);
});

it('limits filtered certificate printing to permitted campuses and manage permission',function(){
    g9PrintBrandingSchema();
    g9TrackedCandidate('local');g9TrackedCandidate('private',[],['campus_id'=>2]);
    $user=g9TrackingUser(['view','certificates']);
    $certificate=app(\App\Support\G9ProvisionalCertificate::class);
    expect(fn()=>$this->controller->printFiltered(g12Request($user,['academic_year'=>1]),$this->tracking,$certificate))->toThrow(HttpException::class);
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g9-national-exams.certificates-manage')->value('id'),'allowed'=>true]);
    $html=$this->controller->printFiltered(g12Request($user,['academic_year'=>1]),$this->tracking,$certificate)->getContent();
    expect(substr_count($html,'<article class="certificate-sheet">'))->toBe(1);
    expect(fn()=>$this->controller->printFiltered(g12Request($user,['academic_year'=>1,'campus'=>2]),$this->tracking,$certificate))->toThrow(HttpException::class);
});

it('shows the location above the school when center settings are blank or absent',function(){
    g9PrintBrandingSchema();
    Schema::table('tb_school_info',fn(Blueprint $t)=>$t->unsignedBigInteger('address_province_id')->nullable());
    Schema::create('tb_province',function(Blueprint $t){$t->id();$t->string('province_name_kh');});
    DB::table('tb_province')->insert(['id'=>1,'province_name_kh'=>'ព្រះសីហនុ']);
    DB::table('tb_school_info')->where('id',2)->update(['address_province_id'=>1]);
    $certificate=app(\App\Support\G9ProvisionalCertificate::class);
    $phnomPenh=g9TrackedCandidate();
    $province=g9TrackedCandidate('002',['exam_center'=>'មណ្ឌលប្រឡង ព្រះសីហនុ'],['campus_id'=>2]);
    foreach([[$phnomPenh,'រាជធានីភ្នំពេញ'],[$province,'ខេត្តព្រះសីហនុ']] as [$candidate,$expected]){
        $data=$certificate->data($candidate,$this->tracking);
        $html=view('g9-national-exams.provisional-certificate-print',['certificate'=>$data])->render();
        expect($html)->toContain('<div class="certificate-location">'.$expected.'</div>');
        expect(strpos($html,$expected))->toBeLessThan(strpos($html,'<div>'.$data['school'].'</div>'));
    }
    DB::table('tb_g9_exam_year_setting')->insert(['academic_year_id'=>1,'updated_by'=>1,'data'=>json_encode([
        'date_location'=>'ខេត្តព្រះសីហនុ','report_centers'=>[['exam_center'=>$phnomPenh->data['exam_center'],'location'=>'   ']],
    ])]);
    expect($certificate->data($phnomPenh,$this->tracking)['location'])->toBe('ខេត្តព្រះសីហនុ');
});

it('prints candidate details and center issue dates without changing tracking',function(){
    g9PrintBrandingSchema();
    $candidate=g9TrackedCandidate('007',['date_of_birth'=>'2010-11-07','place_of_birth'=>'ភ្នំពេញ','father_name'=>'ឪពុក សិស្ស','mother_name'=>'ម្តាយ សិស្ស']);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['number'=>'926007']),[]);
    DB::table('tb_g9_exam_year_setting')->insert(['academic_year_id'=>1,'updated_by'=>1,'data'=>json_encode([
        'certDate_iso'=>'2026-09-01','k_certDate'=>'Year lunar date',
        'report_centers'=>[['exam_center'=>$candidate->data['exam_center'],'location'=>'រាជធានីភ្នំពេញ','dates'=>['certDate'=>['date'=>'2026-10-01','solar'=>'Center solar date','lunar'=>'Center lunar date']]]],
    ])]);
    $before=$candidate->fresh()->toJson();$tracking=G9ExamCertificateTracking::sole()->toJson();$events=DB::table('tb_g9_exam_event')->count();
    $response=$this->controller->print(g12Request($this->admin),$candidate,$this->tracking,app(\App\Support\G9ProvisionalCertificate::class));
    expect($response->getStatusCode())->toBe(200)->and($response->headers->get('Cache-Control'))->toContain('no-store');
    expect($response->getContent())->toContain('លេខ: ៩២៦០០៧ ស.វ.អ.','០៧ វិច្ឆិកា ២០១០','ឪពុក សិស្ស','ម្តាយ សិស្ស','Center lunar date','ថ្ងៃទី០១ ខែតុលា ឆ្នាំ២០២៦',
        'វិញ្ញាបនបត្រនេះប្រើបានល្គិកណា គ្មានការកោសលុប ឬសរសេរបន្ថែម។','វិញ្ញាបនបត្រនេះពុំមានចេញជូនជាលើកទី ២ ទេ។','certificate-sheet','size:A4 portrait')
        ->not->toContain('Year lunar date','data-certificate-save');
    expect($candidate->fresh()->toJson())->toBe($before)->and(G9ExamCertificateTracking::sole()->toJson())->toBe($tracking)
        ->and(DB::table('tb_g9_exam_event')->count())->toBe($events)->and(G9ExamCertificateFile::count())->toBe(0);
});

it('protects provisional printing by campus manage permission and passed result',function(){
    $local=g9TrackedCandidate();$other=g9TrackedCandidate('002',[],['campus_id'=>2]);
    $user=g9TrackingUser(['view','certificates','certificates-documents-view']);
    $certificate=app(\App\Support\G9ProvisionalCertificate::class);
    expect(fn()=>$this->controller->print(g12Request($user),$local,$this->tracking,$certificate))->toThrow(HttpException::class);
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g9-national-exams.certificates-manage')->value('id'),'allowed'=>true]);
    expect(fn()=>$this->controller->print(g12Request($user),$other,$this->tracking,$certificate))->toThrow(HttpException::class);
    foreach(['failed','pending','absent'] as $outcome){
        $record=g9TrackedCandidate($outcome,$outcome==='failed'?['score_math'=>0,'eoy_average'=>0]:($outcome==='pending'?['score_math'=>null]:[]),$outcome==='absent'?['attendance_status'=>'absent']:[]);
        expect($this->tracking->outcome($record))->toBe($outcome);
        expect(fn()=>$this->controller->print(g12Request($user),$record,$this->tracking,$certificate))->toThrow(HttpException::class);
        expect($this->tracking->summary($record,$user)['print_url'])->toBeNull();
    }
    g12Request($user);
    expect($this->tracking->summary($local,$user)['print_url'])->toBe(route('g9-national-exams.certificates.print',['candidate'=>$local->id]));
    expect($this->tracking->summary($other,$user)['print_url'])->toBeNull();
});

it('preserves historical certificate dates and safely embeds local photos and branding',function(){
    (require database_path('migrations/2026_11_07_000003_add_g9_certificate_import_provenance.php'))->up();
    g9PrintBrandingSchema();Storage::fake('public');
    Storage::disk('public')->put('g9/photos/test.jpg',g12PhotoBytes());Storage::disk('public')->put('logos/report.png',g12PhotoBytes());
    DB::table('tb_branding_setting')->insert(['report_logo_2_path'=>'logos/report.png']);
    $candidate=g9TrackedCandidate('001',[],['photo_path'=>'g9/photos/test.jpg']);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(),[]);
    $candidate->certificateTracking()->update(['import_source'=>json_encode(['certificate_date'=>'2024-09-25'])]);
    DB::table('tb_g9_exam_year_setting')->insert(['academic_year_id'=>1,'updated_by'=>1,'data'=>json_encode(['certDate_iso'=>'2026-10-01','k_certDate'=>'Different lunar date','date_location'=>'ភ្នំពេញ'])]);
    $data=app(\App\Support\G9ProvisionalCertificate::class)->data($candidate->fresh(),$this->tracking);
    expect($data['solar'])->toBe('ភ្នំពេញ ថ្ងៃទី២៥ ខែកញ្ញា ឆ្នាំ២០២៤')->and($data['lunar'])->toBe('')
        ->and($data['photo'])->toStartWith('data:image/jpeg;base64,')->and($data['watermark'])->toStartWith('data:image/jpeg;base64,');
    $candidate->photo_path='../outside.jpg';
    expect(app(\App\Support\G9ProvisionalCertificate::class)->data($candidate,$this->tracking)['photo'])->toBeNull();
});

function g9TrackedCandidate(string $code='001',array $data=[],array $attributes=[]): G9ExamCandidate
{
    return G9ExamCandidate::create(array_replace(['academic_year_id'=>1,'campus_id'=>1,'student_code'=>$code,'name_en'=>'TRACKING STUDENT '.$code,'name_kh'=>'សិស្សប្រឡង '.$code,
        'data'=>array_replace(array_fill_keys(array_keys(G9ExamFields::GROUPS['National Examination Scores']),20),[
            'eoy_average'=>70,'score_math'=>80,'exam_language'=>'Khmer','exam_center'=>'មណ្ឌលប្រឡង ភ្នំពេញថ្មី','room_number'=>'1','seat_number'=>$code,'grade'=>'9A','gender'=>'Female','exam_date'=>'2026-08-04'], $data)],$attributes));
}

function g9TrackingInput(array $overrides=[]): array
{
    return array_replace(['status'=>'printed_signed','number'=>'G926-001','printed_signed_date'=>'2026-10-01','received_date'=>'','recipient'=>'','version'=>0],$overrides);
}

function g9TrackingUpload(string $name='signed-copy.pdf',string $text='signed-copy'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name,"%PDF-1.4\n% ".$text."\n%%EOF\n");
}

function g9TrackingUser(array $actions): User
{
    foreach($actions as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g9-national-exams.'.$action)->value('id'),'allowed'=>true]);
    return User::find(2);
}

it('renders G12-style G9 provisional and student receipt columns without a diploma workflow',function(){
    g9TrackedCandidate();$view=$this->controller->index(g12Request($this->admin));
    preg_match("/@section\('content'\)(.*)@endsection/s",file_get_contents($view->getPath()),$match);
    $html=Blade::render(preg_replace('/^@vite.*$/m','',$match[1]),$view->getData());
    expect($html)->toContain('g12-certificate-table','g12-certificate-upload-card','Provisional Certificate','Certificate Received by Student','Printed &amp; Signed')
        ->not->toContain('Diploma','MoEYS Copy');
    expect($this->controller->data(g12Request($this->admin,['academic_year'=>1]),$this->tracking)->getData(true)['records']['data'][0]['tracking'])->toMatchArray(['status'=>'awaiting','version'=>0]);
    expect(G9ExamCertificateTracking::count())->toBe(0)->and(DB::table('tb_g9_exam_event')->count())->toBe(0);
});

it('saves printed signed and student receipt details with protected evidence and an audit trail',function(){
    $candidate=g9TrackedCandidate()->fresh();$original=$candidate->toJson();
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(),['provisional'=>g9TrackingUpload('certificate.pdf')]);
    expect(G9ExamCertificateTracking::sole()->only(['status','printed_signed_date','version']))->toBe(['status'=>'printed_signed','printed_signed_date'=>'2026-10-01','version'=>1]);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['status'=>'received','received_date'=>'2026-10-03','recipient'=>'Student','version'=>1]),['receipt'=>g9TrackingUpload()]);
    $saved=G9ExamCertificateTracking::sole();$files=G9ExamCertificateFile::all();
    expect($saved->only(['status','received_date','recipient','version']))->toBe(['status'=>'received','received_date'=>'2026-10-03','recipient'=>'Student','version'=>2])
        ->and($files)->toHaveCount(2)->and($candidate->fresh()->toJson())->toBe($original)
        ->and(DB::table('tb_g9_exam_event')->count())->toBe(2);
    foreach($files as $file)Storage::disk('local')->assertExists($file->path);
    $shown=$this->controller->show(g12Request($this->admin),$candidate,$this->tracking)->getData(true);
    expect($shown['documents'])->toHaveKeys(['provisional','receipt'])->and($shown['document_history'])->toHaveCount(2)
        ->and(json_encode($shown))->not->toContain('g9_national_exam_documents');
    $response=$this->controller->file(g12Request($this->admin,['download'=>1]),$files[0],$this->tracking);
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')->and($response->headers->get('Content-Disposition'))->toContain('attachment');
});

it('rejects missing receipt evidence invalid date order blank recipients and stale edits without partial writes',function(){
    $candidate=g9TrackedCandidate();
    foreach([
        ['status'=>'received','received_date'=>'2026-10-03','recipient'=>'Student'],
        ['status'=>'received','received_date'=>'2026-09-30','recipient'=>'Student'],
        ['status'=>'received','received_date'=>'2026-10-03','recipient'=>''],
        ['status'=>'printed_signed','printed_signed_date'=>'2026-99-99'],
        ['status'=>'awaiting','printed_signed_date'=>'2026-10-01'],
        ['status'=>'printed_signed','received_date'=>'2026-10-03'],
        ['status'=>'diploma'],
    ] as $input)expect(fn()=>$this->tracking->save($this->admin,$candidate,g9TrackingInput($input),[]))->toThrow(ValidationException::class);
    expect(G9ExamCertificateTracking::count())->toBe(0)->and(G9ExamCertificateFile::count())->toBe(0)->and(DB::table('tb_g9_exam_event')->count())->toBe(0);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(),[]);
    expect(fn()=>$this->tracking->save($this->admin,$candidate,g9TrackingInput(),['receipt'=>g9TrackingUpload()]))->toThrow(ValidationException::class);
    expect(G9ExamCertificateTracking::sole()->version)->toBe(1)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('blocks issuance for failed absent and historical failed candidates',function(){
    $failed=g9TrackedCandidate('1',['eoy_average'=>0,'score_math'=>0]);
    $absent=g9TrackedCandidate('2',[],['attendance_status'=>'absent']);
    $legacy=g9TrackedCandidate('3',['score_math'=>null],['legacy_data'=>['received_cert'=>'Failed']]);
    foreach([$failed,$absent,$legacy] as $candidate){
        expect($this->tracking->summary($candidate,$this->admin)['eligible'])->toBeFalse();
        expect(fn()=>$this->tracking->save($this->admin,$candidate,g9TrackingInput(),[]))->toThrow(ValidationException::class);
    }
    $data=$this->controller->data(g12Request($this->admin,['academic_year'=>1,'status'=>'not_issued']),$this->tracking)->getData(true);
    expect($data['records']['total'])->toBe(3)->and($data['summary']['not_issued'])->toBe(3);
});

it('preserves imported collection history and flags missing imported details without writing on reads',function(){
    $candidate=g9TrackedCandidate('old',[],['legacy_data'=>['received_cert'=>'Withdrew','received_cert_Date'=>'2024-08-01','received_by'=>'Parent','certificate_number'=>'OLD-9','cert_name'=>'OriginalFile','cert_received_name'=>'SignedFile']]);
    g9TrackedCandidate('review',[],['legacy_data'=>['received_cert'=>'Withdrew']]);
    $before=G9ExamCandidate::all()->toJson();
    expect($this->tracking->state($candidate))->toMatchArray(['status'=>'received','received_date'=>'2024-08-01','recipient'=>'Parent','number'=>'OLD-9','legacy'=>true,'version'=>0,'needs_review'=>false]);
    $data=$this->controller->data(g12Request($this->admin,['academic_year'=>1,'status'=>'review']),$this->tracking)->getData(true);
    expect($data['records']['total'])->toBe(1)->and($data['records']['data'][0]['student_code'])->toBe('review')
        ->and(G9ExamCandidate::all()->toJson())->toBe($before)->and(G9ExamCertificateTracking::count())->toBe(0);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['status'=>'received','number'=>'OLD-9','printed_signed_date'=>'','received_date'=>'2024-08-01','recipient'=>'Parent','reason'=>'Verify imported recipient']),['receipt'=>g9TrackingUpload()]);
    expect(G9ExamCertificateTracking::sole()->printed_signed_date)->toBeNull();
});

it('requires correction permission a reason and the latest version for already received certificates',function(){
    $candidate=g9TrackedCandidate();
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['status'=>'received','received_date'=>'2026-10-03','recipient'=>'Student']),['receipt'=>g9TrackingUpload()]);
    $user=g9TrackingUser(['view','certificates','certificates-manage']);g12Request($user);
    expect(fn()=>$this->tracking->save($user,$candidate,g9TrackingInput(['version'=>1]),[]))->toThrow(HttpException::class);
    g12Request($this->admin);
    expect(fn()=>$this->tracking->save($this->admin,$candidate,g9TrackingInput(['version'=>1]),[]))->toThrow(ValidationException::class);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['status'=>'received','received_date'=>'2026-10-04','recipient'=>'Corrected Recipient','version'=>1,'reason'=>'Correct recipient and date']),[]);
    expect(G9ExamCertificateTracking::sole())->toMatchArray(['received_date'=>'2026-10-04','recipient'=>'Corrected Recipient','version'=>2])
        ->and(json_decode(DB::table('tb_g9_exam_event')->latest('id')->value('details'),true)['reason'])->toBe('Correct recipient and date');
});

it('retains prior document versions deduplicates repeat uploads and cleans storage on failed saves',function(){
    $candidate=g9TrackedCandidate();
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(),['provisional'=>g9TrackingUpload('first.pdf','first')]);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['version'=>1]),['provisional'=>g9TrackingUpload('second.pdf','second')]);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['version'=>2]),['provisional'=>g9TrackingUpload('second.pdf','second')]);
    expect(G9ExamCertificateFile::count())->toBe(2)->and(G9ExamCertificateTracking::sole()->version)->toBe(3);
    $before=Storage::disk('local')->allFiles();
    expect(fn()=>$this->tracking->save($this->admin,$candidate,g9TrackingInput(['status'=>'received','received_date'=>'2026-10-03','recipient'=>'Student','version'=>3]),['provisional'=>g9TrackingUpload('third.pdf','third')]))->toThrow(ValidationException::class);
    expect(Storage::disk('local')->allFiles())->toBe($before)->and(G9ExamCertificateFile::count())->toBe(2)->and(G9ExamCertificateTracking::sole()->version)->toBe(3);
});

it('optimizes images creates private thumbnails supports JPG download and rejects unsupported files',function(){
    $candidate=g9TrackedCandidate();$image=UploadedFile::fake()->createWithContent('certificate.jpg',g12PhotoBytes());
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(),['provisional'=>$image]);
    $file=G9ExamCertificateFile::sole();
    expect($file->mime)->toBe('image/webp')->and($file->thumbnail_path)->not->toBeNull();Storage::disk('local')->assertExists($file->thumbnail_path);
    $thumbnail=$this->controller->file(g12Request($this->admin,['thumbnail'=>1]),$file,$this->tracking);
    expect($thumbnail->headers->get('Content-Type'))->toBe('image/webp');
    $jpg=$this->controller->file(g12Request($this->admin,['jpg'=>1]),$file,$this->tracking);
    expect($jpg->headers->get('Content-Type'))->toBe('image/jpeg')->and(substr($jpg->getContent(),0,2))->toBe("\xff\xd8");
    expect(fn()=>$this->tracking->save($this->admin,$candidate,g9TrackingInput(['version'=>1]),['receipt'=>UploadedFile::fake()->createWithContent('bad.svg','<svg xmlns="http://www.w3.org/2000/svg"></svg>')]))->toThrow(ValidationException::class);
});

it('uses student certificate filenames for existing files and full resolution JPG previews and downloads',function(string $kind,string $suffix){
    $candidate=g9TrackedCandidate('1913001',[],['name_en'=>'VUN SOPHANITH']);
    $stored=[];
    $this->tracking->store($candidate,$this->admin,$kind,UploadedFile::fake()->createWithContent('legacy-upload.jpg',g12PhotoBytes()),$stored);
    $file=G9ExamCertificateFile::sole();$path=$file->path;$original=$file->getRawOriginal();
    $name='VUN SOPHANITH_1913001_'.$suffix;
    expect(basename($path))->toBe($name.'.webp')->and(basename($file->thumbnail_path))->toBe($name.'_thumbnail.webp');
    $summary=$this->tracking->summary($candidate->fresh(),$this->admin,true);
    expect($summary['documents'][$kind]['original_name'])->toBe($name.'.webp')
        ->and($summary['documents'][$kind]['preview_url'])->toContain('?jpg=1&inline=1')
        ->and($summary['document_history'][0]['original_name'])->toBe($name.'.webp');
    foreach([false,true] as $inline){
        $response=$this->controller->file(g12Request($this->admin,['jpg'=>1,'inline'=>$inline,'thumbnail'=>1]),$file,$this->tracking);
        expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
            ->and($response->headers->get('Content-Disposition'))->toStartWith($inline?'inline;':'attachment;')->toContain($name.'.jpg');
        $master=getimagesizefromstring(Storage::disk('local')->get($path));$jpg=getimagesizefromstring($response->getContent());
        expect([$jpg[0],$jpg[1]])->toBe([$master[0],$master[1]])
            ->and($jpg['mime'])->toBe('image/jpeg');
    }
    $download=$this->controller->file(g12Request($this->admin,['download'=>1]),$file,$this->tracking);
    expect($download->headers->get('Content-Disposition'))->toContain($name.'.webp')
        ->and($file->fresh()->getRawOriginal())->toBe($original);
    Storage::disk('local')->assertExists($path);
})->with([['provisional','Certificate'],['receipt','RCert']]);

it('sanitizes certificate filenames without changing PDF extensions',function(){
    $candidate=g9TrackedCandidate('191/3001',[],['name_en'=>"VUN / SOPHANITH\r\n\"%"]);
    $name=\App\Support\G9CertificateFilename::make($candidate,'receipt','pdf');
    expect($name)->toEndWith('_191_3001_RCert.pdf')->not->toContain('/',"\r","\n",'"','%');
});

it('previews and physically renames legacy G9 files with verified contents and recoverable database paths',function(){
    $candidate=g9TrackedCandidate('1913001',[],['name_en'=>'VUN SOPHANITH']);$stored=[];
    $this->tracking->store($candidate,$this->admin,'provisional',UploadedFile::fake()->createWithContent('scan.png',g12PhotoBytes()),$stored);
    $file=G9ExamCertificateFile::sole();$disk=Storage::disk('local');
    foreach(['path'=>'document.webp','thumbnail_path'=>'thumbnail.webp'] as $column=>$legacy){
        $old=dirname($file->$column).'/'.$legacy;$disk->move($file->$column,$old);$file->$column=$old;
    }
    $file->save();$before=$file->getRawOriginal();$hash=hash('sha256',$disk->get($file->path));
    $service=app(\App\Services\RenameG9CertificateFiles::class);
    $preview=$service->run();expect($preview['changes'])->toHaveCount(1)->and($preview['blockers'])->toBeEmpty()
        ->and($file->fresh()->getRawOriginal())->toBe($before);
    $this->artisan('g9:rename-certificate-files')->expectsOutputToContain('Preview only')->assertExitCode(0);
    expect($disk->files('g9-certificate-renames'))->toBeEmpty();
    $result=$service->run(true,$this->admin->id,1);
    $file->refresh();expect(basename($file->path))->toBe('VUN SOPHANITH_1913001_Certificate.webp')
        ->and(basename($file->thumbnail_path))->toBe('VUN SOPHANITH_1913001_Certificate_thumbnail.webp')
        ->and(hash('sha256',$disk->get($file->path)))->toBe($hash)->and($file->original_name)->toBe('scan.png');
    $disk->assertMissing($before['path']);$disk->assertMissing($before['thumbnail_path']);
    $backup=json_decode($disk->get($result['backup']),true,512,JSON_THROW_ON_ERROR);
    expect($backup['state'])->toBe('committed')->and($backup['changes'][0]['before'])->toBe($before)
        ->and($backup['actor_id'])->toBe($this->admin->id)
        ->and($service->run()['changes'])->toBeEmpty();
    $jpg=$this->controller->file(g12Request($this->admin,['jpg'=>1]),$file,$this->tracking);
    expect($jpg->headers->get('Content-Type'))->toBe('image/jpeg');
});

it('blocks G9 physical rename conflicts missing files and unexpected counts without changing database paths',function(string $problem){
    $candidate=g9TrackedCandidate('1913001',[],['name_en'=>'VUN SOPHANITH']);$stored=[];
    $this->tracking->store($candidate,$this->admin,'provisional',UploadedFile::fake()->createWithContent('scan.jpg',g12PhotoBytes()),$stored);
    $file=G9ExamCertificateFile::sole();$disk=Storage::disk('local');$target=$file->path;
    $legacy=dirname($target).'/document.webp';$disk->move($target,$legacy);$file->update(['path'=>$legacy]);$before=$file->getRawOriginal();
    if($problem==='conflict')$disk->put($target,'do not overwrite');
    if($problem==='missing')$disk->delete($legacy);
    $service=app(\App\Services\RenameG9CertificateFiles::class);
    expect(fn()=>$service->run(true,$this->admin->id,$problem==='count'?2:1))->toThrow(\RuntimeException::class);
    expect($file->fresh()->getRawOriginal())->toBe($before)->and($disk->files('g9-certificate-renames'))->toBeEmpty();
    if($problem==='conflict')expect($disk->get($target))->toBe('do not overwrite');
    if($problem!=='missing')$disk->assertExists($legacy);
})->with(['conflict','missing','count']);

it('rolls back database paths and removes prepared copies when a G9 rename update fails',function(){
    $candidate=g9TrackedCandidate('1913001',[],['name_en'=>'VUN SOPHANITH']);$stored=[];
    $this->tracking->store($candidate,$this->admin,'receipt',UploadedFile::fake()->createWithContent('receipt.png',g12PhotoBytes()),$stored);
    $file=G9ExamCertificateFile::sole();$disk=Storage::disk('local');$target=$file->path;
    $legacy=dirname($target).'/document.webp';$disk->move($target,$legacy);$file->update(['path'=>$legacy]);$before=$file->getRawOriginal();
    $dispatcher=G9ExamCertificateFile::getEventDispatcher();$isolated=clone $dispatcher;
    G9ExamCertificateFile::setEventDispatcher($isolated);
    $isolated->listen('eloquent.updating: '.G9ExamCertificateFile::class,fn()=>throw new \RuntimeException('Simulated database failure'));
    try{expect(fn()=>app(\App\Services\RenameG9CertificateFiles::class)->run(true,$this->admin->id,1))->toThrow(\RuntimeException::class,'Simulated database failure');}
    finally{G9ExamCertificateFile::setEventDispatcher($dispatcher);}
    expect($file->fresh()->getRawOriginal())->toBe($before);$disk->assertExists($legacy);$disk->assertMissing($target);
    expect($disk->files('g9-certificate-renames'))->toHaveCount(1);
});

it('filters seat choices by room and applies seat selection to tracking totals and student choices',function(){
    $selected=g9TrackedCandidate('first',['room_number'=>'1','seat_number'=>'002']);
    g9TrackedCandidate('second',['room_number'=>'1','seat_number'=>'10']);
    g9TrackedCandidate('other-room',['room_number'=>'2','seat_number'=>'002']);
    g9TrackedCandidate('other-campus',['room_number'=>'1','seat_number'=>'30'],['campus_id'=>2]);
    $filters=['academic_year'=>1,'campus'=>1,'room'=>'1'];
    $options=$this->controller->options(g12Request($this->admin,$filters))->getData(true);
    expect($options['seat'])->toBe(['002','10']);
    $filters['seat']='002';
    $options=$this->controller->options(g12Request($this->admin,$filters))->getData(true);
    expect(array_column($options['student'],'id'))->toBe([$selected->id]);
    $data=$this->controller->data(g12Request($this->admin,$filters),$this->tracking)->getData(true);
    expect($data['records']['total'])->toBe(1)->and($data['records']['data'][0]['id'])->toBe($selected->id)->and($data['summary']['total'])->toBe(1);
    $filters['seat']='missing';
    expect($this->controller->data(g12Request($this->admin,$filters),$this->tracking)->getData(true)['records']['total'])->toBe(0);
});

it('views tracking and authorized documents across campuses but scopes mutations to permitted campuses',function(){
    $local=g9TrackedCandidate('local');$private=g9TrackedCandidate('private',['exam_center'=>'Private Center'],['campus_id'=>2]);
    $this->tracking->save($this->admin,$private,g9TrackingInput(['number'=>'G926-PRIVATE']),['provisional'=>g9TrackingUpload()]);
    $user=g9TrackingUser(['view','certificates']);
    $data=$this->controller->data(g12Request($user,['academic_year'=>1]),$this->tracking)->getData(true);
    expect($data['records']['total'])->toBe(2)->and($data['records']['data'][0])->toMatchArray(['can_view_documents'=>false,'can_manage'=>false,'documents'=>[]]);
    expect($this->controller->options(g12Request($user,['academic_year'=>1]))->getData(true)['exam_center'])->toContain('មណ្ឌលប្រឡង ភ្នំពេញថ្មី','Private Center');
    expect($this->controller->show(g12Request($user),$private,$this->tracking)->getData(true)['can_manage'])->toBeFalse();
    expect(fn()=>$this->controller->file(g12Request($user),G9ExamCertificateFile::sole(),$this->tracking))->toThrow(HttpException::class)
        ->and(fn()=>$this->tracking->save($user,$local,g9TrackingInput(),[]))->toThrow(HttpException::class);
    foreach(['certificates-documents-view','certificates-manage'] as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g9-national-exams.'.$action)->value('id'),'allowed'=>true]);
    g12Request($user);$this->tracking->save($user,$local,g9TrackingInput(),[]);
    expect(fn()=>$this->tracking->save($user,$private,g9TrackingInput(['version'=>1]),[]))->toThrow(HttpException::class);
    $filtered=$this->controller->data(g12Request($user,['academic_year'=>1,'campus'=>2]),$this->tracking)->getData(true);
    expect($filtered['records']['total'])->toBe(1)->and($filtered['records']['data'][0]['id'])->toBe($private->id)
        ->and($filtered['records']['data'][0]['can_manage'])->toBeFalse();
    expect($filtered['records']['data'][0]['can_view_documents'])->toBeTrue()->and($filtered['records']['data'][0]['documents'])->toHaveKey('provisional');
    expect(Access::parent('certificates-manage'))->toBe('certificates');
});

it('paginates all filtered tracking data and reconciles stage summaries',function(){
    for($i=1;$i<=30;$i++)g9TrackedCandidate((string)$i,['room_number'=>$i<=15?'2':'10']);
    $one=G9ExamCandidate::where('student_code','1')->first();$two=G9ExamCandidate::where('student_code','2')->first();
    $this->tracking->save($this->admin,$one,g9TrackingInput(),[]);
    $this->tracking->save($this->admin,$two,g9TrackingInput(['status'=>'received','number'=>'G926-002','received_date'=>'2026-10-03','recipient'=>'Student']),['receipt'=>g9TrackingUpload()]);
    $data=$this->controller->data(g12Request($this->admin,['academic_year'=>1,'page'=>2,'per_page'=>25]),$this->tracking)->getData(true);
    expect($data['records']['data'])->toHaveCount(5)->and($data['summary'])->toMatchArray(['total'=>30,'printed_signed'=>2,'received'=>1,'awaiting'=>28]);
    $filtered=$this->controller->data(g12Request($this->admin,['academic_year'=>1,'status'=>'received']),$this->tracking)->getData(true);
    expect($filtered['records']['total'])->toBe(1)->and($filtered['records']['data'][0]['id'])->toBe($two->id);
    expect(fn()=>$this->controller->data(g12Request($this->admin,['academic_year'=>1,'status'=>'diploma']),$this->tracking))->toThrow(ValidationException::class);
});


it('automatically records receipt from printed status with signed evidence even when the imported print date is unknown',function(){
    $candidate=g9TrackedCandidate('receipt-without-print-date');
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['printed_signed_date'=>'']),['provisional'=>g9TrackingUpload()]);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['status'=>'printed_signed','printed_signed_date'=>'','received_date'=>'2026-12-08','recipient'=>'Student','version'=>1]),['receipt'=>g9TrackingUpload('signed.pdf','signed copy')]);
    $saved=G9ExamCertificateTracking::sole();
    expect($saved->status)->toBe('received')->and($saved->printed_signed_date)->toBeNull()->and($saved->received_date)->toBe('2026-12-08')->and($saved->recipient)->toBe('Student')->and($saved->version)->toBe(2);
    $event=json_decode(DB::table('tb_g9_exam_event')->latest('id')->value('details'),true);
    expect($event['after']['status'])->toBe('received');
});

it('uses an existing signed copy for automatic receipt but still rejects receipt dates before printing',function(){
    $candidate=g9TrackedCandidate('existing-receipt');
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(),['receipt'=>g9TrackingUpload()]);
    expect(fn()=>$this->tracking->save($this->admin,$candidate,g9TrackingInput(['received_date'=>'2026-09-30','recipient'=>'Student','version'=>1]),[]))->toThrow(ValidationException::class);
    $this->tracking->save($this->admin,$candidate,g9TrackingInput(['received_date'=>'2026-10-03','recipient'=>'Student','version'=>1]),[]);
    expect(G9ExamCertificateTracking::sole()->status)->toBe('received');
});


it('lets campus document viewers open uploaded images and PDFs at own and other campuses while respecting denied access',function(){
    $local=g9TrackedCandidate('document-local');$other=g9TrackedCandidate('document-other',[],['campus_id'=>2]);$stored=[];
    foreach([$local,$other] as $candidate){
        $this->tracking->store($candidate,$this->admin,'provisional',UploadedFile::fake()->createWithContent('certificate.jpg',g12PhotoBytes()),$stored);
        $this->tracking->store($candidate,$this->admin,'receipt',g9TrackingUpload(),$stored);
    }
    $user=g9TrackingUser(['view','certificates','certificates-documents-view']);
    foreach([$local,$other] as $candidate){
        $record=$this->controller->show(g12Request($user),$candidate,$this->tracking)->getData(true);
        expect($record['can_view_documents'])->toBeTrue()->and($record['can_manage'])->toBeFalse()->and($record['documents'])->toHaveKeys(['provisional','receipt']);
        foreach($candidate->certificateFiles as $file){
            foreach([[],['download'=>1],...($file->mime==='image/webp'?[['thumbnail'=>1],['jpg'=>1,'inline'=>1]]:[])] as $parameters){
                $response=$this->controller->file(g12Request($user,$parameters),$file,$this->tracking);
                expect($response->getStatusCode())->toBe(200)->and($response->headers->get('Cache-Control'))->toContain('private','no-store');
            }
        }
    }
    DB::table('access_user_permission_overrides')->where('user_id',$user->id)->where('permission_id',DB::table('access_permissions')->where('code','g9-national-exams.certificates-documents-view')->value('id'))->update(['allowed'=>false]);
    foreach([$local,$other] as $candidate){
        $record=$this->controller->show(g12Request($user),$candidate,$this->tracking)->getData(true);
        expect($record['documents'])->toBe([])->and($record['can_view_documents'])->toBeFalse();
        expect(fn()=>$this->controller->file(g12Request($user),$candidate->certificateFiles->first(),$this->tracking))->toThrow(HttpException::class);
    }
});

it('delivers G9 images thumbnails JPG and PDF downloads from cloud after local copies are absent',function(){
    Storage::fake('idrive_documents');
    config(['g9_exam_storage.cloud_serve'=>true,'filesystems.disks.idrive_documents.key'=>'test','filesystems.disks.idrive_documents.secret'=>'test',
        'filesystems.disks.idrive_documents.region'=>'test','filesystems.disks.idrive_documents.bucket'=>'test','filesystems.disks.idrive_documents.endpoint'=>'https://example.test']);
    (require database_path('migrations/2026_12_29_000003_create_idrive_upload_receipts.php'))->up();
    $candidate=g9TrackedCandidate('cloud-reader');$stored=[];
    $this->tracking->store($candidate,$this->admin,'provisional',UploadedFile::fake()->createWithContent('scan.jpg',g12PhotoBytes()),$stored);
    $this->tracking->store($candidate,$this->admin,'receipt',g9TrackingUpload(),$stored);
    $sync=app(\App\Services\IdriveUploadSync::class);
    foreach($stored as $path){
        $source=['key'=>'private/'.$path,'absolute'=>Storage::disk('local')->path($path)];
        $sync->copy($sync->scope(),$source,$sync->describe($source));Storage::disk('local')->delete($path);
    }
    $this->artisan('g9-exams:check-cloud-readers --limit=2')->expectsOutputToContain('Records sampled: 2; passed: 2; failures: 0.')->assertSuccessful();
    foreach($candidate->certificateFiles as $file){
        foreach([[],['download'=>1],...($file->mime==='image/webp'?[['thumbnail'=>1],['jpg'=>1,'inline'=>1]]:[])] as $parameters){
            $response=$this->controller->file(g12Request($this->admin,$parameters),$file,$this->tracking);
            expect($response->getStatusCode())->toBe(200)->and($response->headers->get('X-G9-Document-Source'))->toBe('idrive')
                ->and($response->headers->get('Cache-Control'))->toContain('private','no-store');
            if(!empty($parameters['jpg']))expect(substr($response->getContent(),0,2))->toBe("\xff\xd8");
        }
    }
    $denied=g9TrackingUser(['view','certificates']);
    expect(fn()=>$this->controller->file(g12Request($denied),$candidate->certificateFiles->first(),$this->tracking))->toThrow(HttpException::class);
});
