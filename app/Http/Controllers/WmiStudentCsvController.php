<?php

namespace App\Http\Controllers;

use App\Models\{WmiYear,WmiExamCenter,WmiSchool,SchoolInfo};
use App\Support\{WmiStudentCsv,G9ExamSpreadsheet};
use Illuminate\Http\Request;

class WmiStudentCsvController
{
    private function download(string $filename,callable $rows,array $headers=WmiStudentCsv::HEADERS)
    {
        return response()->streamDownload(function()use($rows,$headers){
            $handle=fopen('php://output','wb');fwrite($handle,"\xEF\xBB\xBF");
            fputcsv($handle,$headers,',','"','');
            foreach($rows() as $row)fputcsv($handle,array_map([G9ExamSpreadsheet::class,'csvCell'],$row),',','"','');
            fclose($handle);
        },$filename,['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    public function template(Request $request)
    {
        $request->validate(['wmi_year_id'=>['nullable','integer','exists:wmi_years,id']]);
        $year=$request->filled('wmi_year_id')?WmiYear::findOrFail($request->integer('wmi_year_id')):WmiYear::orderByDesc('year')->first();
        $center=$year?WmiExamCenter::where('wmi_year_id',$year->id)->orderBy('name')->first():null;
        $school=WmiSchool::orderBy('name_en')->first();$campus=SchoolInfo::orderBy('campus_name_en')->first();
        return $this->download('wmi-student-history-template.csv',fn()=>[
            ['OLD-WMI-0001',$year?->year??2025,'western','0012345','SOK DARA','សុខ ដារ៉ា','2014-02-15','M','5A','5',$campus?->campus_name_en??'STD','Online','WESTERN INTERNATIONAL SCHOOL',$center?->name??'Enter exam center name','012345678','','','000001','','','Sample history record',now()->format('Y-m-d H:i:s'),$request->user()?->name],
            ['OLD-WMI-0002',$year?->year??2025,'other','','CHAN SOPHEA','ចាន់ សុភា','2013-06-20','F','6B','6','Other','Online',$school?->name_en??'Enter school name',$center?->name??'Enter exam center name','098765432','','','000002','','','Sample history record',now()->format('Y-m-d H:i:s'),$request->user()?->name],
        ],[...WmiStudentCsv::HEADERS,'registered_by']);
    }

    public function export(Request $request,WmiRegistrationController $registrations)
    {
        $query=$registrations->query($request);
        return $this->download('wmi-students-'.now()->format('Ymd-His').'.csv',function()use($query){
            foreach($query->lazy(500) as $r)yield [
                $r->reference,$r->year->year,$r->student_source,$r->student_code,$r->student_name,$r->student_name_kh,$r->date_of_birth?->format('Y-m-d'),$r->gender,$r->current_grade,$r->grade_contest,
                $r->campus_study,$r->campus_registered,$r->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':$r->school?->name_en,$r->center->name,$r->phone_number,$r->telegram_number,$r->email_address,$r->wmi_id_number,$r->room_no,$r->seat_no,$r->remark,$r->created_at?->format('Y-m-d H:i:s'),$r->registeredBy?->name,
            ];
        },[...WmiStudentCsv::HEADERS,'registered_by']);
    }

    public function import(Request $request,WmiStudentCsv $csv)
    {
        $request->validate(['wmi_year_id'=>['required','integer','exists:wmi_years,id'],'file'=>['required','file','max:5120']]);
        abort_unless(strtolower($request->file('file')->getClientOriginalExtension())==='csv',422,'Choose a CSV UTF-8 file.');
        $result=$csv->import($csv->read($request->file('file')->getRealPath()),$request->integer('wmi_year_id'),$request->user()->id);
        return response()->json($result+['message'=>"{$result['imported']} student(s) imported. {$result['skipped']} unchanged record(s) skipped."]);
    }
}
