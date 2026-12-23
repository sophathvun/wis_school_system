<?php

namespace App\Http\Controllers;

use App\Support\WmiCandidateReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WmiCandidateReportController
{
    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['print', 'excel', 'pdf'], true), 404);
        $request->validate([
            'report' => ['required', Rule::in(array_keys(WmiCandidateReport::TYPES))],
            'room_no' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);
        $query = app(WmiRegistrationController::class)->query($request);
        abort_if((clone $query)->count() > 5000, 422, 'Select a WMI year or exam center to export up to 5,000 candidates.');
        if($request->input('report')==='room-assignment'){
            $report=app(\App\Support\WmiRoomAssignmentReport::class);
            $data=$report->data($query->get());
            if($format==='print')return response()->view('wmi.room-assignment-print',$data)->header('Cache-Control','private, no-store');
            $bytes=$format==='pdf'?$report->pdf($data):$report->xlsx($data);
            return response($bytes,200,[
                'Content-Type'=>$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition'=>'attachment; filename="WMI-Room-Assignment.'.($format==='pdf'?'pdf':'xlsx').'"',
                'Cache-Control'=>'private, no-store',
            ]);
        }
        $report = app(WmiCandidateReport::class);
        $data = $report->data($query->get(), $request->string('report')->toString());
        if ($format === 'print') return response()->view(in_array($data['type'],['seat-labels','room-plan'],true)?'western-scholarship.seat-report':'wmi.candidate-report-print', $data);
        $filename = 'WMI-'.($data['pages'][0]['year'] ?? 'Candidates').'-'.$data['type'];
        $bytes = $format === 'pdf' ? $report->pdf($data) : app(\App\Support\WmiCandidateWorkbook::class)->xlsx($data);
        return response($bytes, 200, [
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.'.($format === 'pdf' ? 'pdf' : 'xlsx').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
