<?php
namespace App\Http\Controllers;

use App\Support\WmiRegistrationReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WmiRegistrationReportController
{
    public function export(Request $request,string $format)
    {
        abort_unless(in_array($format,['print','excel','pdf'],true),404);
        $request->validate(['report'=>['required',Rule::in(array_keys(WmiRegistrationReport::TYPES))]]);
        $query=app(WmiRegistrationController::class)->query($request);
        abort_if((clone $query)->count()>5000,422,'Select filters to export up to 5,000 registrations.');
        $report=app(WmiRegistrationReport::class);$data=$report->data($query->get(),$request->string('report')->toString());
        if($format==='print')return response()->view(str_starts_with($data['type'],'statistics-')?'wmi.registration-statistics-print':'wmi.registration-report-print',$data)->header('Cache-Control','private, no-store');
        return response($format==='pdf'?$report->pdf($data):$report->xlsx($data),200,[
            'Content-Type'=>$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition'=>'attachment; filename="WMI-Registration-'.$data['type'].'.'.($format==='pdf'?'pdf':'xlsx').'"','Cache-Control'=>'private, no-store']);
    }
}
