<?php
namespace App\Services;

/** Allow only editor formatting and case-owned image references. */
class StudentReferralRichText
{
    public function clean(string $html,array $images=[]): string
    {
        $doc=new \DOMDocument('1.0','UTF-8');
        $previous=libxml_use_internal_errors(true);
        try{$doc->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
        finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        $walk=function($node)use(&$walk,$images):string{
            if($node instanceof \DOMText)return htmlspecialchars($node->textContent,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
            if(!$node instanceof \DOMElement)return '';
            $tag=strtolower($node->tagName);
            if(in_array($tag,['script','style','iframe','object','svg','math','embed','template'],true))return '';
            if($tag==='img'){
                $key=$node->getAttribute('data-image-index');
                return isset($images[$key])?'<img src="'.htmlspecialchars($images[$key],ENT_QUOTES,'UTF-8').'" alt="Issue attachment">':'';
            }
            $content='';foreach($node->childNodes as $child)$content.=$walk($child);
            if(!in_array($tag,['p','div','span','b','strong','i','em','u','s','br','ul','ol','li','font'],true))return $content;
            $styles=[];
            $input=$node->getAttribute('style');
            if($tag==='font'){$input.=';color:'.$node->getAttribute('color').';font-family:'.$node->getAttribute('face');$size=[1=>10,2=>12,3=>14,4=>18,5=>24,6=>32,7=>40][(int)$node->getAttribute('size')]??null;if($size)$input.=';font-size:'.$size.'px';$tag='span';}
            foreach(explode(';',$input) as $rule){
                [$key,$value]=array_pad(explode(':',$rule,2),2,'');$key=strtolower(trim($key));$value=trim($value," \t\n\r\0\x0B\"'");
                if($key==='color'&&preg_match('/^(#[a-f0-9]{3,8}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)|black|red|blue|green|purple|orange)$/i',$value))$styles[$key]=$value;
                if($key==='font-size'&&preg_match('/^(10|12|14|16|18|20|24|28|32|40)(px|pt)$/',$value))$styles[$key]=$value;
                if($key==='text-align'&&in_array($value,['left','center','right'],true))$styles[$key]=$value;
                if($key==='font-family'&&in_array($value,['Arial','Georgia','Times New Roman','Kantumruy Pro','Khmer OS Battambang'],true))$styles[$key]=$value;
                if($key==='font-weight'&&in_array($value,['bold','700'],true))$styles[$key]='bold';
            }
            $style='';foreach($styles as $key=>$value)$style.=$key.':'.$value.';';
            return '<'.$tag.($style?' style="'.htmlspecialchars($style,ENT_QUOTES,'UTF-8').'"':'').'>'.$content.($tag==='br'?'':'</'.$tag.'>');
        };
        $body=$doc->getElementsByTagName('body')->item(0);$output='';foreach($body?->childNodes??[] as $child)$output.=$walk($child);
        return $output;
    }
}
