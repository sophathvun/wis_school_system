<?php
namespace App\Support;

use Illuminate\Http\Request;

class StudentCouncilAccess
{
    public static function campuses(Request $request,string $action='view'): array
    {
        abort_unless(isset(ProgramWorkspace::available($request->user())['wis'])&&ProgramWorkspace::selected($request->user())==='wis',403);
        return $request->user()->accessibleCampuses()->pluck('tb_school_info.id')->map(fn($id)=>(int)$id)
            ->filter(fn($id)=>$request->user()->hasPermission('student-council.view',$id)&&$request->user()->hasPermission('student-council.'.$action,$id))->values()->all();
    }
}
