<?php

namespace App\Http\Controllers;

use App\Models\WmiYear;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WmiYearController
{
    private function validated(Request $request, ?WmiYear $year=null): array
    {
        $data=$request->validate(['year'=>['required','integer','digits:4',Rule::unique('wmi_years','year')->ignore($year?->id)],
            'grade_zero_birth_from'=>['sometimes','nullable','date_format:Y-m-d','after_or_equal:1900-09-01','before_or_equal:2100-09-01']]);
        if(!empty($data['grade_zero_birth_from'])&&substr($data['grade_zero_birth_from'],5)!=='09-01')throw \Illuminate\Validation\ValidationException::withMessages(['grade_zero_birth_from'=>'The WMI date-of-birth table must start on 1 September.']);
        return $data;
    }

    public function store(Request $request)
    {
        $year=WmiYear::create($this->validated($request));
        return response()->json(['message'=>'WMI year created successfully.','id'=>$year->id],201);
    }

    public function update(Request $request, WmiYear $year)
    {
        $year->update($this->validated($request,$year));
        return response()->json(['message'=>'WMI year updated successfully.']);
    }

    public function destroy(WmiYear $year)
    {
        try {
            DB::transaction(function () use ($year) {
                $record=WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
                abort_if(WmiYear::linkedYearIds([$record->id])!==[],409,'This WMI year is linked to data and cannot be deleted.');
                $record->delete();
            });
        } catch (QueryException $exception) {
            if (in_array((string)$exception->getCode(),['23000','23503'],true)) {
                abort(409,'This WMI year is linked to data and cannot be deleted.');
            }
            throw $exception;
        }
        return response()->json(['message'=>'WMI year deleted successfully.']);
    }
}
