<?php

namespace App\Http\Controllers;

use App\Support\HelpCenter;
use Illuminate\Http\Request;

class HelpCenterController
{
    public function index(Request $request,HelpCenter $help)
    {
        $input=$request->validate(['q'=>'nullable|string|max:200','category'=>['nullable',\Illuminate\Validation\Rule::in(array_keys(HelpCenter::CATEGORIES))]]);
        $query=trim($input['q']??'');$category=$input['category']??'';
        $isGep=$request->attributes->get('active_program')==='gep';
        $available=$help->articles($request->user(),$isGep?'gep':null);
        $articles=$help->search($available,$query,$category);
        $categories=array_filter(HelpCenter::CATEGORIES,fn($key)=>collect($available)->contains('category',$key),ARRAY_FILTER_USE_KEY);
        return response()->view('help.index',compact('articles','available','categories','query','category','isGep'))->header('Cache-Control','private, no-store');
    }

    public function show(Request $request,string $slug,HelpCenter $help)
    {
        $isGep=$request->attributes->get('active_program')==='gep';
        $available=$help->articles($request->user(),$isGep?'gep':null);
        abort_unless(isset($available[$slug]),404);
        $article=$available[$slug];$html=$help->render($article['body']);
        $related=array_slice(array_filter($available,fn($item)=>$item['category']===$article['category']&&$item['slug']!==$slug),0,4);
        return response()->view('help.article',compact('article','html','related','isGep'))->header('Cache-Control','private, no-store');
    }
}
