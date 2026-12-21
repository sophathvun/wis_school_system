<?php

namespace App\Services;

use App\Support\G9CandidateReport;
use ZipArchive;

/** Keep the approved scanned agreement, replacing only its printed academic year. */
class G12ExamLanguageContract
{
    public function image(string $language, string $year): string
    {
        abort_unless(in_array($language, ['khmer', 'english'], true), 404);
        $image = imagecreatefromjpeg(resource_path('templates/g12-exam-language-contract-'.$language.'.jpg'));
        try {
            // Coordinates refer to the original 1275 x 1662 scan, not the preview size.
            $left = $language === 'khmer' ? 174 : 244;
            $right = $language === 'khmer' ? 311 : 377;
            imagefilledrectangle($image, $left, 965, $right, 991, imagecolorallocate($image, 255, 255, 255));
            $text = G9CandidateReport::digits($year);
            $font = public_path('fonts/khmer/KhmerOSsiemreap.ttf');
            $size = 19;
            $box = imagettfbbox($size, 0, $font, $text);
            $size *= min(1, ($right - $left) / max(1, $box[2] - $box[0]));
            imagettftext($image, $size, 0, $left, 986, imagecolorallocate($image, 0, 0, 0), $font, $text);
            ob_start();
            try { imagepng($image); return ob_get_contents(); }
            finally { ob_end_clean(); }
        } finally { imagedestroy($image); }
    }

    public function excel(string $image, string $year): string
    {
        $ns = 'http://schemas.openxmlformats.org/';
        $xml = fn($value) => htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $cx = 720 * 9525;
        $cy = (int) round(720 * 1662 / 1275 * 9525);
        $rows = '';
        for ($i = 1; $i <= 59; $i++) $rows .= '<row r="'.$i.'" ht="12" customHeight="1"/>';
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="'.$ns.'package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/drawings/contract.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="'.$ns.'package/2006/relationships"><Relationship Id="workbook" Type="'.$ns.'officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0"?><workbook xmlns="'.$ns.'spreadsheetml/2006/main" xmlns:r="'.$ns.'officeDocument/2006/relationships"><sheets><sheet name="Agreement" sheetId="1" r:id="sheet"/></sheets><definedNames><definedName name="_xlnm.Print_Area" localSheetId="0">Agreement!$A$1:$A$59</definedName></definedNames></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="'.$ns.'package/2006/relationships"><Relationship Id="sheet" Type="'.$ns.'officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet xmlns="'.$ns.'spreadsheetml/2006/main" xmlns:r="'.$ns.'officeDocument/2006/relationships"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews><cols><col min="1" max="1" width="102.14" customWidth="1"/></cols><sheetData>'.$rows.'</sheetData><pageMargins left="0.39" right="0.39" top="0.39" bottom="0.39" header="0" footer="0"/><pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="1"/><drawing r:id="drawing"/></worksheet>',
            'xl/worksheets/_rels/sheet1.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="'.$ns.'package/2006/relationships"><Relationship Id="drawing" Type="'.$ns.'officeDocument/2006/relationships/drawing" Target="../drawings/contract.xml"/></Relationships>',
            'xl/drawings/contract.xml' => '<?xml version="1.0"?><xdr:wsDr xmlns:xdr="'.$ns.'drawingml/2006/spreadsheetDrawing" xmlns:a="'.$ns.'drawingml/2006/main"><xdr:absoluteAnchor><xdr:pos x="0" y="0"/><xdr:ext cx="'.$cx.'" cy="'.$cy.'"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="G12 exam language agreement '.$xml($year).'"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr><xdr:blipFill><a:blip xmlns:r="'.$ns.'officeDocument/2006/relationships" r:embed="image"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:absoluteAnchor></xdr:wsDr>',
            'xl/drawings/_rels/contract.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="'.$ns.'package/2006/relationships"><Relationship Id="image" Type="'.$ns.'officeDocument/2006/relationships/image" Target="../media/contract.png"/></Relationships>',
            'xl/media/contract.png' => $image,
        ];
        $path = tempnam(sys_get_temp_dir(), 'g12-contract-');
        $zip = new ZipArchive;
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Cannot create agreement workbook.');
            foreach ($files as $name => $content) $zip->addFromString($name, $content);
            $zip->close();
            return file_get_contents($path);
        } finally { if (is_file($path)) unlink($path); }
    }
}
