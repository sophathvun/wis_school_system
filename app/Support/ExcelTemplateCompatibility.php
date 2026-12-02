<?php
namespace App\Support;

use DOMDocument;
use DOMXPath;
use ZipArchive;

/** Remove desktop-specific template state from generated, portable workbooks. */
class ExcelTemplateCompatibility
{
    public static function clean(ZipArchive $zip): void
    {
        // libzip builds differ in whether getFromName() can read an entry just
        // replaced by addFromString(). Commit pending changes before reading.
        $path=$zip->filename;
        if(!$zip->close()||$zip->open($path)!==true)throw new \RuntimeException('Unable to reopen the Excel workbook for compatibility cleanup.');
        $sheetNs='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relNs='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $names=[];for($i=0;$i<$zip->numFiles;$i++)$names[]=$zip->getNameIndex($i);
        foreach($names as $name){
            if(str_starts_with($name,'xl/printerSettings/')){$zip->deleteName($name);continue;}
            if(!preg_match('#^xl/(workbook\.xml|worksheets/sheet\d+\.xml|worksheets/_rels/sheet\d+\.xml\.rels)$#',$name))continue;
            $xml=$zip->getFromName($name);
            if($xml===false||$xml==='')throw new \RuntimeException('Unable to read Excel workbook XML entry: '.$name);
            $doc=new DOMDocument;$doc->loadXML($xml);$xp=new DOMXPath($doc);$xp->registerNamespace('s',$sheetNs);
            if(str_ends_with($name,'.rels')){
                foreach(iterator_to_array($doc->documentElement->childNodes) as $node)if($node instanceof \DOMElement&&str_ends_with($node->getAttribute('Type'),'/printerSettings'))$node->parentNode->removeChild($node);
            }else{
                foreach(iterator_to_array($xp->query('//*[local-name()="revisionPtr" or local-name()="AlternateContent"]')) as $node)$node->parentNode->removeChild($node);
                foreach($xp->query('//s:pageSetup') as $setup){$setup->removeAttributeNS($relNs,'id');foreach(['horizontalDpi','verticalDpi'] as $attribute)if($setup->getAttribute($attribute)==='0')$setup->removeAttribute($attribute);}
                foreach($xp->query('//s:sheetView') as $view){$view->setAttribute('topLeftCell','A1');$view->setAttribute('tabSelected',str_ends_with($name,'/sheet1.xml')?'1':'0');}
                foreach($xp->query('//s:selection') as $selection){$selection->setAttribute('activeCell','A1');$selection->setAttribute('sqref','A1');}
                // Revision IDs belong to the source Excel editing session.
                foreach($xp->query('//*') as $node)foreach(iterator_to_array($node->attributes) as $attribute)if(str_contains((string)$attribute->namespaceURI,'/revision'))$node->removeAttributeNode($attribute);
            }
            $zip->addFromString($name,$doc->saveXML());
        }
    }
}
