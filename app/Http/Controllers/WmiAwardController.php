<?php

namespace App\Http\Controllers;

use App\Models\WmiAward;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WmiAwardController
{
    private function validated(Request $request,?WmiAward $award=null): array
    {
        $request->validate(['name'=>'required|string|max:100']);
        $name=preg_replace('/\s+/u',' ',trim($request->input('name')));
        $request->merge(['name'=>$name,'name_key'=>mb_strtolower($name)]);
        return $request->validate(['name'=>'required|string|max:100','name_key'=>['required','string','max:100',Rule::unique('wmi_awards','name_key')->ignore($award?->id)],'sort_order'=>'required|integer|min:1|max:999999','discount'=>'required|numeric|min:0|max:100|decimal:0,2','status'=>'required|boolean']);
    }
    public function store(Request $request)
    {
        $award=WmiAward::create($this->validated($request));
        return response()->json(['message'=>'Award created successfully.','id'=>$award->id],201);
    }
    public function update(Request $request,WmiAward $award)
    {
        $award->update($this->validated($request,$award));
        return response()->json(['message'=>'Award updated successfully.']);
    }
    public function status(Request $request,WmiAward $award)
    {
        $award->update($request->validate(['status'=>'required|boolean']));
        return response()->json(['message'=>'Award status updated successfully.','status'=>$award->status]);
    }
    public function destroy(WmiAward $award)
    {
        $award->delete();
        return response()->json(['message'=>'Award deleted successfully.']);
    }
}
