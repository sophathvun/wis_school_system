<?php

namespace App\Http\Controllers;

use App\Models\WmiYear;
use Illuminate\Http\Request;

class WmiDateTimeController
{
    public function update(Request $request,WmiYear $year)
    {
        $year->update($request->validate([
            'contest_date'=>['required','date_format:Y-m-d'],
            'candidates_list_date'=>['required','date_format:Y-m-d'],
            'issue_exam_result_date'=>['nullable','date_format:Y-m-d'],
            'exam_start'=>['required','date_format:H:i'],
            'exam_end'=>['required','date_format:H:i','after:exam_start'],
        ]));
        return redirect()->route('wmi-management.section',['section'=>'settings','tab'=>'date-time','wmi_year_id'=>$year->id])
            ->with('wmi_date_time_saved','Dates and exam time saved for WMI '.$year->year.'.');
    }
}
