<?php

namespace App\Http\Controllers;

use App\Models\{WmiCertificateTemplate,WmiYear};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\ValidationException;

class WmiCertificateTemplateController
{
    public function pageData(Request $request): array
    {
        $request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id']);
        $certificateYears=WmiYear::orderByDesc('year')->get();
        $certificateYear=$request->filled('wmi_year_id')?$certificateYears->firstWhere('id',$request->integer('wmi_year_id')):$certificateYears->first();
        $certificateTemplates=$certificateYear?WmiCertificateTemplate::where('wmi_year_id',$certificateYear->id)->get()->keyBy('award_type'):collect();
        return compact('certificateYears','certificateYear','certificateTemplates');
    }

    public function save(Request $request,WmiYear $year,string $type)
    {
        abort_unless(isset(WmiCertificateTemplate::TYPES[$type]),404);
        $existing=WmiCertificateTemplate::where('wmi_year_id',$year->id)->where('award_type',$type)->first();
        $rules=['template'=>[$existing?'nullable':'required','file','mimes:pdf,png,jpg,jpeg,webp','max:15360'],'version'=>['required','integer','min:0'],'layout'=>['required','array:student,category,school']];
        foreach(\App\Support\WmiCertificates::FIELDS as $field=>$label){
            $rules['layout.'.$field]=['required','array:x,y,width,size'];
            foreach(['x','y','width','size'] as $property)$rules['layout.'.$field.'.'.$property]=['required','numeric','min:'.(in_array($property,['width','size'])?1:0),'max:'.($property==='size'?72:500)];
        }
        $values=$request->validate($rules);
        $file=$request->file('template');$mime=$file?$file->getMimeType():$existing->mime;
        if(!$file){$width=$existing->width_mm;$height=$existing->height_mm;}
        elseif($mime==='application/pdf'){
            try{
                $temp=storage_path('app/private/wmi-template-inspection');if(!is_dir($temp))mkdir($temp,0755,true);
                $pdf=new \Mpdf\Mpdf(['tempDir'=>$temp]);
                if($pdf->setSourceFile($file->getRealPath())!==1)throw new \RuntimeException('The template must contain exactly one page.');
                $size=$pdf->getTemplateSize($pdf->importPage(1));$width=$size['width'];$height=$size['height'];
            }catch(\Throwable $error){
                throw ValidationException::withMessages(['template'=>'Upload a readable, single-page PDF without password protection.']);
            }
        }else{
            $size=@getimagesize($file->getRealPath());
            if(!$size||$size[0]>12000||$size[1]>12000||$size[0]*$size[1]>50000000)throw ValidationException::withMessages(['template'=>'Upload a valid image up to 12,000 pixels per side and 50 megapixels.']);
            // Image backgrounds are fitted to A4, preserving their aspect ratio.
            $width=$size[0]>=$size[1]?297:210;$height=$width*$size[1]/$size[0];
        }
        if($width<50||$height<50||$width>500||$height>500)throw ValidationException::withMessages(['template'=>'Template page dimensions must be between 50 and 500 mm.']);
        foreach($values['layout'] as $field=>$box)if($box['x']+$box['width']>$width||$box['y']+8>$height)throw ValidationException::withMessages(['layout.'.$field=>'Keep the '.$field.' field inside the certificate page.']);
        $path=null;
        try{
            DB::transaction(function()use($year,$type,$values,$file,$mime,$width,$height,$request,&$path){
                // Serialize updates per year and detect stale open forms.
                WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
                $template=WmiCertificateTemplate::where('wmi_year_id',$year->id)->where('award_type',$type)->first();
                if(($template?->version??0)!==(int)$values['version'])throw ValidationException::withMessages(['version'=>'This template changed. Reload this page before replacing it.']);
                if($file){$path=$file->store('wmi/certificate-templates/'.$year->id,'local');if(!$path)throw new \RuntimeException('Unable to store the template.');}
                WmiCertificateTemplate::updateOrCreate(['wmi_year_id'=>$year->id,'award_type'=>$type],[
                    'path'=>$path??$template->path,'original_name'=>$file?mb_substr(basename($file->getClientOriginalName()),0,255):$template->original_name,'mime'=>$mime,
                    'width_mm'=>$width,'height_mm'=>$height,'layout'=>$values['layout'],'uploaded_by'=>$request->user()?->id,'version'=>($template?->version??0)+1,
                ]);
            });
        }catch(\Throwable $error){if($path)Storage::disk('local')->delete($path);throw $error;}
        return response()->json(['message'=>WmiCertificateTemplate::TYPES[$type].' certificate template saved for WMI '.$year->year.'.']);
    }

    public function preview(Request $request,WmiYear $year,string $type)
    {
        abort_unless(isset(WmiCertificateTemplate::TYPES[$type]),404);
        $template=WmiCertificateTemplate::where('wmi_year_id',$year->id)->where('award_type',$type)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($template->path),404);
        if($request->boolean('sample'))return response(app(\App\Support\WmiCertificates::class)->pdf(collect(),true,$template),200,[
            'Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="WMI-'.$year->year.'-'.$type.'-Preview.pdf"','Cache-Control'=>'private, no-store',
        ]);
        return response()->file(Storage::disk('local')->path($template->path),[
            'Content-Type'=>$template->mime,'Content-Disposition'=>'inline','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ])->setPrivate();
    }
}
