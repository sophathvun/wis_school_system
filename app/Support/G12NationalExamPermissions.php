<?php
namespace App\Support;
use App\Models\{User,SchoolInfo,Permission};
use Illuminate\Support\Facades\Schema;
class G12NationalExamPermissions {
    public const MODULE='g12-national-exams';
    public static function catalog(): array {return [
        'exam-language-g9-edit'=>'Edit G9 National Exam information and Other School details in permitted campuses',
        'exam-date-settings'=>'Configure G12 National Exam dates for all campuses by academic year',
        'view'=>'G12 National Exams: Main menu','exam-language'=>'Submenu: Select Exam Language','exam-language-edit'=>'Record Grade 12 exam language and Science/Social Science choices in permitted campuses','exam-language-reports-print'=>'Print exam language statistics for all campuses','exam-language-reports-excel'=>'Export exam language statistics to Excel for all campuses','exam-language-reports-pdf'=>'Export exam language statistics to PDF for all campuses','records'=>'Submenu: Student Exam Records','create'=>'Add student exam records','edit'=>'Edit student exam records',
        'assign-centers'=>'Submenu: Assign Exam Center','assign-centers-manage'=>'Assign exam center, room and seat','scoring'=>'Submenu: Scoring','scoring-manage'=>'Enter and update subject scores','results'=>'Submenu: Result','results-export'=>'Print and export G12 result reports',
        'scoring-csv-export'=>'Export scoring lists to CSV','scoring-csv-import'=>'Preview and import scoring CSV files',
        'scoring-ocr-upload'=>'Upload MoEYS result images for OCR','scoring-ocr-review'=>'Review and confirm OCR results','scoring-ocr-settings'=>'Configure Google Cloud Vision OCR',
        'centers'=>'Submenu: Exam Center Settings','centers-manage'=>'Add and edit exam centers',
        'certificates'=>'Submenu: Certificate Tracking','documents-view'=>'View and download student documents','documents-upload'=>'Upload certificates and supporting documents',
        'collection'=>'Record certificate availability and collection','collection-correct'=>'Correct certificate collection (reason required)',
        'imports'=>'Submenu: Excel Imports and History','import'=>'Preview and confirm MoEYS Excel imports',
        'photos'=>'Submenu: Bulk Student Photos','photos-upload'=>'Preview and upload student photos / ZIP','photos-replace'=>'Replace existing national exam student photos',
        'reports'=>'Submenu: Reports','export'=>'Export Excel and print national exam reports',
    ];}
    public const PARENTS=['exam-language-g9-edit'=>'exam-language','exam-date-settings'=>'exam-language','exam-language-reports-print'=>'exam-language','exam-language-reports-excel'=>'exam-language','exam-language-reports-pdf'=>'exam-language','exam-language-edit'=>'exam-language','create'=>'records','edit'=>'records','assign-centers-manage'=>'assign-centers','scoring-manage'=>'scoring','scoring-csv-export'=>'scoring','scoring-csv-import'=>'scoring','scoring-ocr-upload'=>'scoring','scoring-ocr-review'=>'scoring','scoring-ocr-settings'=>'scoring','results-export'=>'results','centers-manage'=>'centers','documents-view'=>'certificates','documents-upload'=>'certificates','collection'=>'certificates','collection-correct'=>'certificates','import'=>'imports','photos-upload'=>'photos','photos-replace'=>'photos','export'=>'reports'];
    public static function submenus(): array {return ['exam-language'=>['Select Exam Language',['exam-date-settings','exam-language-edit','exam-language-g9-edit','exam-language-reports-print','exam-language-reports-excel','exam-language-reports-pdf']],'records'=>['Student Exam Records',['create','edit']],'assign-centers'=>['Assign Exam Center',['assign-centers-manage']],'scoring'=>['Scoring',['scoring-manage','scoring-csv-export','scoring-csv-import','scoring-ocr-upload','scoring-ocr-review','scoring-ocr-settings']],'results'=>['Result',['results-export']],'centers'=>['Exam Center Settings',['centers-manage']],'certificates'=>['Certificate Tracking',['documents-view','documents-upload','collection','collection-correct']],'imports'=>['Excel Imports / History',['import']],'photos'=>['Bulk Student Photos',['photos-upload','photos-replace']],'reports'=>['Reports',['export']]];}
    public const PATHS=['exam-language'=>'exam-language','records'=>'student-records','assign-centers'=>'assign-exam-center','scoring'=>'scoring','results'=>'result','centers'=>'exam-centers','certificates'=>'certificate-tracking','imports'=>'excel-imports','photos'=>'student-photos','reports'=>'reports'];
    public const ICONS=['exam-language'=>'ti-language','records'=>'ti-users','assign-centers'=>'ti-map-pin','scoring'=>'ti-calculator','results'=>'ti-award','centers'=>'ti-building-community','certificates'=>'ti-certificate','imports'=>'ti-file-import','photos'=>'ti-photo-up','reports'=>'ti-report-analytics'];
    public static function registerMissing(): void {
        if(!Schema::hasTable('access_permissions'))return;
        foreach(self::catalog() as $action=>$name)Permission::firstOrCreate(['code'=>self::MODULE.'.'.$action],['module'=>self::MODULE,'action'=>$action,'name'=>$name]);
    }
    public static function allows(?User $user,string $action,?int $campus=null): bool {
        if(!$user||!isset(self::catalog()[$action]))return false;
        // Document reads follow the all-campus Certificate Tracking view.
        // Evaluate the permission chain in the user's own scope; mutations
        // continue to require access to the record's campus below.
        if($action==='documents-view'&&$campus!==null)return in_array($campus,self::reportCampuses($user,'certificates'),true)&&self::allows($user,'documents-view');
        if($campus!==null&&!$user->canAccessCampus($campus))return false;
        if($user->isSuperAdmin())return true;
        $ids=$campus!==null?[$campus]:$user->accessibleCampuses()->pluck('tb_school_info.id')->all();
        // Menu and all-campus viewing can use an unscoped role grant. Record
        // mutations still require their complete permission chain in a campus.
        if($campus===null&&in_array($action,['view','records','results','certificates','exam-language'],true))$ids=[null,...$ids];
        if(!$ids)$ids=[null];
        foreach($ids as $id){$ok=true;foreach(array_unique([self::MODULE.'.view',self::MODULE.'.'.(self::PARENTS[$action]??$action),self::MODULE.'.'.$action]) as $code)if(!$user->hasPermission($code,$id)){$ok=false;break;}if($ok)return true;}
        return false;
    }
    public static function campusIds(User $user,string $action='records'): array {return $user->accessibleCampuses()->get()->filter(fn($c)=>self::allows($user,$action,(int)$c->id))->modelKeys();}
    public static function reportCampuses(User $user, string $action='results'): array {
        if(!in_array($action,['records','results','results-export','certificates','exam-language'],true)||!self::allows($user,$action))return [];
        return \App\Models\SchoolInfo::where('status',1)->pluck('id')->map(fn($id)=>(int)$id)->all();
    }
}
