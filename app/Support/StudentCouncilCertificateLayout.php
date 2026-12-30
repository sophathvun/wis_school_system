<?php
namespace App\Support;

use Illuminate\Validation\Rule;

class StudentCouncilCertificateLayout
{
    public const TOKENS=['student_name','student_name_kh','student_id','position','position_kh','academic_year','campus','class','service_from','service_to','certificate_number','given_day','given_month','given_year','given_date','given_location'];
    public static function labels(): array
    {
        return ['number'=>'Certificate Number','title'=>'Certificate Title','heading'=>'Presentation Line','student_name'=>'Student Name','completion'=>'Recognition Text','given_date'=>'Given Date and Location','director'=>'Signer'];
    }
    public static function defaults(): array
    {
        $definitions=[
            'number'=>['{{certificate_number}}',16,28.5,35,'times',12,'#000000','left'],
            'title'=>['Certificate of Recognition',18,36.4,64,'old_english',28,'#ff0000','center'],
            'heading'=>['This certificate is awarded to',22,41,56,'old_english',18,'#b99a00','center'],
            'student_name'=>['{{student_name}}',17,45.7,66,'maiandra',22,'#000066','center'],
            'completion'=>["In recognition of your outstanding dedication,\nleadership, and service as {{position}} of the Student\nCouncil for the {{academic_year}} Academic Year.",12,50.5,76,'maiandra',17,'#000000','center'],
            'given_date'=>["Given this {{given_day}} day of {{given_month}}, {{given_year}}, at\n{{given_location}}.",12,61.6,76,'maiandra',17,'#000000','center'],
            'director'=>["Mr. KING Roth Mony\nVice President, Academics",18,85,36,'maiandra',14,'#000000','center'],
        ];
        $fields=[];
        foreach($definitions as $key=>[$text,$x,$y,$width,$font,$size,$color,$align])$fields[$key]=compact('text','x','y','width','font','size','color','align')+['bold'=>$key==='student_name','bold_first_line'=>false];
        $fields['title']['curve']=20;
        return ['fields'=>$fields];
    }
    public static function resolve(?array $saved): array
    {
        $layout=self::defaults();
        foreach($layout['fields'] as $key=>$field){
            $value=$saved['fields'][$key]??[];$width=max(5,min(100,(float)($value['width']??$field['width'])));
            $field=array_replace($field,$value);$field['width']=$width;$field['x']=max(0,min(100-$width,(float)$field['x']));$field['y']=max(0,min(95,(float)$field['y']));
            $layout['fields'][$key]=$field;
        }
        return $layout;
    }
    public static function rules(): array
    {
        $keys=array_keys(self::labels());$rules=['fields'=>['required','array:'.implode(',',$keys)]];
        foreach($keys as $key){
            $rules['fields.'.$key]=['required','array:text,x,y,width,font,size,color,align,bold,bold_first_line'.($key==='title'?',curve':'')];
            foreach(['x'=>'between:0,98','y'=>'between:0,95','width'=>'between:5,100','size'=>'between:6,60'] as $property=>$range)$rules["fields.$key.$property"]=['required','numeric',$range];
            $rules["fields.$key.font"]=['required',Rule::in(array_keys(G9CertificateTypography::fonts()))];
            $rules["fields.$key.color"]=['required','regex:/^#[0-9a-fA-F]{6}$/'];$rules["fields.$key.align"]=['required','in:left,center,right'];
            foreach(['bold','bold_first_line'] as $property)$rules["fields.$key.$property"]=['required','boolean'];
            $rules["fields.$key.text"]=['present','nullable','string','max:1000',function($attribute,$value,$fail){preg_match_all('/\{\{([^{}]+)\}\}/',$value??'',$matches);foreach($matches[1] as $token)if(!in_array($token,self::TOKENS,true))$fail('Unknown certificate placeholder: '.$token);}];
        }
        $rules['fields.title.curve']=['required','numeric','between:0,90'];return $rules;
    }
    public static function text(string $text,array $values): string
    {
        return strtr($text,collect($values)->mapWithKeys(fn($value,$key)=>['{{'.$key.'}}'=>(string)$value])->all());
    }
}
