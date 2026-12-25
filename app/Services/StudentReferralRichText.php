<?php
namespace App\Services;

/** Allow only editor formatting and case-owned image references. */
class StudentReferralRichText
{
    public function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags(str_replace(['</p>','</div>','<br>','<br/>','</li>','</tr>','</td>','</th>'],["\n","\n","\n","\n","\n","\n","\t","\t"],$html)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
    }

    public function clean(string $html,array $images=[]): string
    {
        if(trim($html)==='')return '';
        $doc=new \DOMDocument('1.0','UTF-8');
        $fonts=\App\Support\StudentReferralFonts::families();
        $previous=libxml_use_internal_errors(true);
        try{$doc->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
        finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        $walk=function($node)use(&$walk,$images,$fonts):string{
            if($node instanceof \DOMText)return htmlspecialchars($node->textContent,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            if(!$node instanceof \DOMElement)return '';
            $tag=strtolower($node->tagName);
            if(in_array($tag,['script','style','iframe','object','svg','math','embed','template'],true))return '';
            if($tag==='img'){
                $key=$node->getAttribute('data-image-index');
                return isset($images[$key])?'<img src="'.htmlspecialchars($images[$key],ENT_QUOTES,'UTF-8').'" alt="Issue attachment">':'';
            }
            $content='';foreach($node->childNodes as $child)$content.=$walk($child);
            if(!in_array($tag,['p','div','span','b','strong','i','em','u','s','br','ul','ol','li','font','blockquote','table','thead','tbody','tfoot','tr','td','th'],true))return $content;
            $styles=[];
            $input=$node->getAttribute('style');
            if($tag==='font'){$input.=';color:'.$node->getAttribute('color').';font-family:'.$node->getAttribute('face');$size=[1=>10,2=>12,3=>14,4=>18,5=>24,6=>32,7=>40][(int)$node->getAttribute('size')]??null;if($size)$input.=';font-size:'.$size.'px';$tag='span';}
            foreach(explode(';',$input) as $rule){
                [$key,$value]=array_pad(explode(':',$rule,2),2,'');$key=strtolower(trim($key));$value=trim($value," \t\n\r\0\x0B\"'");
                if(in_array($key,['color','background-color'],true)&&preg_match('/^(#[a-f0-9]{3,8}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)|black|red|blue|green|purple|orange)$/i',$value))$styles[$key]=$value;
                if($key==='background-color'&&$value==='transparent')$styles[$key]=$value;
                if($key==='font-size'&&preg_match('/^(\d+(?:\.5)?)(px|pt)$/',$value,$size)&&((float)$size[1]>=6&&(float)$size[1]<=60))$styles[$key]=$value;
                if($key==='text-align'&&in_array($value,['left','center','right','justify'],true))$styles[$key]=$value;
                if($key==='font-family'&&in_array($value,$fonts,true))$styles[$key]=$value;
                if($key==='font-weight'&&in_array($value,['bold','700'],true))$styles[$key]='bold';
                if(in_array($tag,['ul','ol'],true)&&$key==='list-style-type'&&in_array($value,['disc','circle','square','decimal','upper-alpha','lower-alpha','lower-roman'],true))$styles[$key]=$value;
                if($tag==='table'&&$key==='width'&&$value==='100%')$styles[$key]=$value;
                if($tag==='table'&&$key==='border-collapse'&&$value==='collapse')$styles[$key]=$value;
                if($tag==='table'&&$key==='table-layout'&&$value==='fixed')$styles[$key]=$value;
                if(in_array($tag,['table','td','th'],true)){
                    $color='(?:#[a-f0-9]{3,8}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)|black|red|blue|green|purple|orange)';
                    if($key==='border'&&preg_match('/^[0-6]px (?:solid|dashed|dotted|double) '.$color.'$/i',$value))$styles[$key]=$value;
                    if($key==='border-color'&&preg_match('/^'.$color.'$/i',$value))$styles[$key]=$value;
                    if($key==='border-width'&&preg_match('/^[0-6]px$/',$value))$styles[$key]=$value;
                    if($key==='border-style'&&in_array($value,['solid','dashed','dotted','double'],true))$styles[$key]=$value;
                    if($key==='padding'&&preg_match('/^(?:[0-9]|1[0-9]|2[0-4])px$/',$value))$styles[$key]=$value;
                    if($key==='vertical-align'&&in_array($value,['top','middle','bottom'],true))$styles[$key]=$value;
                }
            }
            $style='';foreach($styles as $key=>$value)$style.=$key.':'.$value.';';
            $outline=$tag==='ol'&&in_array($node->getAttribute('data-editor-outline'),['decimal-alpha','alpha-decimal'],true)?' data-editor-outline="'.$node->getAttribute('data-editor-outline').'"':'';
            return '<'.$tag.($style?' style="'.htmlspecialchars($style,ENT_QUOTES,'UTF-8').'"':'').$outline.'>'.$content.($tag==='br'?'':'</'.$tag.'>');
        };
        $body=$doc->getElementsByTagName('body')->item(0);$output='';foreach($body?->childNodes??[] as $child)$output.=$walk($child);
        return $output;
    }
}
