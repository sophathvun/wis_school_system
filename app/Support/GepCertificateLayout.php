<?php
namespace App\Support;

use Illuminate\Validation\Rule;

class GepCertificateLayout
{
    public const TOKENS=['student_name','student_name_kh','certificate_number','course','level','level_short','class','campus','term','given_date','given_day','given_month','given_year'];
    public static function defaults(): array
    {
        $content=[
            'number'=>['No. {{certificate_number}}',19,26,30,'left',false],
            'title'=>['Certificate of Completion',10,32,80,'center',false],
            'heading'=>['This is to certify that',10,38.5,80,'center',false],
            'student_name'=>['{{student_name}}',10,44,80,'center',true],
            'completion'=>['has successfully completed the',10,49,80,'center',false],
            'course'=>['{{course}}',10,53.5,80,'center',true],
            'program'=>['in our General English Program.',10,57.5,80,'center',false],
            'given_date'=>['Issued on {{given_date}}',10,61.5,80,'center',false],
            'chairman'=>["KING ROTH MONY\nVice President, Academics",18,87.3,29,'center',false],
            'director'=>["CHAN THEA\nGEP Director",47,87.3,27,'center',false],
        ];
        $fields=[];
        foreach($content as $key=>[$text,$x,$y,$width,$align,$bold]){
            $style=GepCertificateTypography::fields()[$key];
            $fields[$key]=compact('text','x','y','width','align','bold')+array_intersect_key($style,array_flip(['font','size','color']))+['bold_first_line'=>false];
        }
        $fields['title']['curve']=0;
        $fields['photo']=['x'=>40.5,'y'=>66.6,'width'=>13.5,'height'=>11.5];
        $fields['qr']=['x'=>23,'y'=>67,'width'=>14];
        return ['fields'=>$fields];
    }
    public static function resolve(?array $layout): array
    {
        $default=self::defaults();
        foreach($default['fields'] as $key=>$field){
            $saved=$layout['fields'][$key]??[];
            $default['fields'][$key]=array_replace($field,array_intersect_key($saved,$field));
        }
        return $default;
    }
    public static function rules(): array
    {
        $rules=['fields'=>['required','array:'.implode(',',array_keys(self::defaults()['fields']))]];
        foreach(self::defaults()['fields'] as $key=>$field){
            $path='fields.'.$key;
            if($key==='qr'){
                $rules[$path]=['sometimes','array:x,y,width'];
                foreach(['x'=>[0,98],'y'=>[0,95],'width'=>[8,20]] as $prop=>[$min,$max])$rules[$path.'.'.$prop]=['required_with:fields.qr','numeric',"between:$min,$max"];
                continue;
            }
            $rules[$path]=['required','array:'.implode(',',array_keys($field))];
            foreach(['x'=>[0,98],'y'=>[0,95],'width'=>[2,100]] as $prop=>[$min,$max])$rules[$path.'.'.$prop]=['required','numeric',"between:$min,$max"];
            if($key==='photo'){$rules[$path.'.height']=['required','numeric','between:2,40'];continue;}
            $rules[$path.'.text']=['present','nullable','string','max:1000',function($attribute,$text,$fail){preg_match_all('/\{\{([^{}]+)\}\}/',$text??'',$matches);foreach($matches[1] as $token)if(!in_array($token,self::TOKENS,true))$fail('Unknown certificate placeholder: '.$token);}];
            $rules[$path.'.font']=['required',Rule::in(array_keys(GepCertificateTypography::fonts()))];
            $rules[$path.'.size']=['required','numeric','between:6,60'];
            $rules[$path.'.color']=['required','regex:/^#[0-9a-fA-F]{6}$/'];
            $rules[$path.'.align']=['required','in:left,center,right'];
            foreach(['bold','bold_first_line'] as $prop)$rules[$path.'.'.$prop]=['required','boolean'];
            if($key==='title')$rules[$path.'.curve']=['required','numeric','between:0,90'];
        }
        return $rules;
    }
    public static function validate(array $layout): array
    {
        $layout=validator($layout,self::rules())->validate();
        foreach($layout['fields'] as $key=>$field)if($field['x']+$field['width']>100.01||($key==='photo'&&$field['y']+$field['height']>100.01)||($key==='qr'&&$field['y']+($field['width']*210/100+3)*100/297>100.01))throw \Illuminate\Validation\ValidationException::withMessages(['template_data'=>"$key must fit inside the A4 portrait page."]);
        return self::resolve($layout);
    }
    public static function text(string $text,array $values): string{return G9CertificateLayout::text($text,$values);}
}
