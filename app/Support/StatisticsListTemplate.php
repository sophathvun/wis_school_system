<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Edit worksheet cells without round-tripping the template's drawings, charts or styles. */
class StatisticsListTemplate
{
    public const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    public ZipArchive $zip;
    public array $sheets = [];
    private array $strings = [];
    private array $paths = [];
    private DOMDocument $styles;

    public function __construct(string $template, public string $path)
    {
        if (!copy($template, $path)) throw new RuntimeException('Unable to copy the statistics template.');
        $this->zip = new ZipArchive;
        if ($this->zip->open($path) !== true) throw new RuntimeException('Unable to open the statistics template.');
        $this->styles = self::xml($this->zip->getFromName('xl/styles.xml'));
        $shared = $this->zip->getFromName('xl/sharedStrings.xml');
        if ($shared !== false) {
            $doc = self::xml($shared);
            foreach ($doc->getElementsByTagName('si') as $item) {
                $value = '';
                foreach ($item->getElementsByTagName('t') as $text) $value .= $text->textContent;
                $this->strings[] = $value;
            }
        }
        $relationships = self::xml($this->zip->getFromName('xl/_rels/workbook.xml.rels'));
        $targets = [];
        foreach ($relationships->documentElement->childNodes as $rel) {
            if ($rel instanceof DOMElement) $targets[$rel->getAttribute('Id')] = ltrim($rel->getAttribute('Target'), '/');
        }
        $workbook = self::xml($this->zip->getFromName('xl/workbook.xml'));
        foreach ($workbook->getElementsByTagName('sheet') as $sheet) {
            $name = $sheet->getAttribute('name');
            $target = $targets[$sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')];
            $this->paths[$name] = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            $this->sheets[$name] = self::xml($this->zip->getFromName($this->paths[$name]));
            $this->expandSharedFormulas($this->sheets[$name]);
        }
    }

    /** The supplied approval stamps/signatures sit below the header; keep logos and charts. */
    public function removeFooterPictures(): void
    {
        $drawingPaths = [];
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $path = $this->zip->getNameIndex($i);
            if (preg_match('#^xl/drawings/[^/]+\.xml$#', $path)) $drawingPaths[] = $path;
        }
        $removedMedia = [];
        foreach ($drawingPaths as $path) {
            $doc = self::xml($this->zip->getFromName($path));
            $xp = new DOMXPath($doc);
            $xp->registerNamespace('d', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
            $xp->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
            $removedIds = [];
            foreach (iterator_to_array($xp->query('/d:wsDr/*[d:from/d:row >= 10 and d:pic]')) as $anchor) {
                foreach ($xp->query('.//a:blip', $anchor) as $image) $removedIds[] = $image->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
                $anchor->parentNode->removeChild($anchor);
            }
            if (!$removedIds) continue;
            $this->zip->addFromString($path, $doc->saveXML());
            $relPath = dirname($path).'/_rels/'.basename($path).'.rels';
            $rels = self::xml($this->zip->getFromName($relPath));
            foreach (iterator_to_array($rels->documentElement->childNodes) as $rel) {
                if ($rel instanceof DOMElement && in_array($rel->getAttribute('Id'), $removedIds, true)) {
                    $removedMedia[] = basename($rel->getAttribute('Target'));
                    $rel->parentNode->removeChild($rel);
                }
            }
            $this->zip->addFromString($relPath, $rels->saveXML());
        }
        if (!$removedMedia) return;
        // Commit relationship edits before checking for images still used elsewhere.
        $this->zip->close();
        if ($this->zip->open($this->path) !== true) throw new RuntimeException('Unable to reopen the report workbook.');
        $referenced = [];
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $path = $this->zip->getNameIndex($i);
            if (!str_ends_with($path, '.rels')) continue;
            $rels = self::xml($this->zip->getFromName($path));
            foreach ($rels->documentElement->childNodes as $rel) if ($rel instanceof DOMElement) $referenced[] = basename($rel->getAttribute('Target'));
        }
        foreach (array_diff(array_unique($removedMedia), $referenced) as $name) $this->zip->deleteName('xl/media/'.$name);
    }

    /** Replace template warning-red value fonts without changing white total/header text. */
    public function standardValueColors(string $sheet, array $columns): void
    {
        $styles = $this->styles;
        $fonts = $styles->getElementsByTagName('fonts')->item(0);
        $formats = $styles->getElementsByTagName('cellXfs')->item(0);
        $mapped = [];
        foreach ($this->sheets[$sheet]->getElementsByTagName('c') as $cell) {
            if (!in_array(preg_replace('/\d/', '', $cell->getAttribute('r')), $columns, true)) continue;
            $index = (int) $cell->getAttribute('s');
            if (!array_key_exists($index, $mapped)) {
                $mapped[$index] = $index;
                $format = $formats->getElementsByTagName('xf')->item($index);
                $font = $fonts->getElementsByTagName('font')->item((int) $format->getAttribute('fontId'));
                $color = $font->getElementsByTagName('color')->item(0);
                if (!$color || !(strtoupper(substr($color->getAttribute('rgb'), -6)) === 'FF0000' || $color->getAttribute('indexed') === '10')) continue;
                $font = $font->cloneNode(true);
                $color = $font->getElementsByTagName('color')->item(0);
                while ($color->attributes->length) $color->removeAttributeNode($color->attributes->item(0));
                $color->setAttribute('theme', '1');
                $format = $format->cloneNode(true);
                $format->setAttribute('fontId', (string) $fonts->getElementsByTagName('font')->length);
                $format->setAttribute('applyFont', '1');
                $mapped[$index] = $formats->getElementsByTagName('xf')->length;
                $fonts->appendChild($font); $formats->appendChild($format);
            }
            $cell->setAttribute('s', (string) $mapped[$index]);
        }
        $fonts->setAttribute('count', (string) $fonts->getElementsByTagName('font')->length);
        $formats->setAttribute('count', (string) $formats->getElementsByTagName('xf')->length);
    }

    private function expandSharedFormulas(DOMDocument $doc): void
    {
        $masters = [];
        foreach ($doc->getElementsByTagName('f') as $formula) {
            if ($formula->getAttribute('t') === 'shared' && $formula->textContent !== '') $masters[$formula->getAttribute('si')] = [$formula->parentNode->getAttribute('r'), $formula->textContent];
        }
        foreach ($doc->getElementsByTagName('f') as $formula) {
            if ($formula->getAttribute('t') !== 'shared') continue;
            [$origin, $expression] = $masters[$formula->getAttribute('si')];
            $target = $formula->parentNode->getAttribute('r');
            $dc = self::columnNumber($target) - self::columnNumber($origin);
            $dr = (int) preg_replace('/\D/', '', $target) - (int) preg_replace('/\D/', '', $origin);
            // Quoted Excel strings and sheet names are never translated.
            $formula->nodeValue = preg_replace_callback('/"(?:[^"]|"")*"|\'(?:[^\']|\'\')*\'|(?<![A-Za-z0-9_])(\$?)([A-Z]{1,3})(\$?)(\d+)(?![A-Za-z0-9_])/', function ($m) use ($dc, $dr) {
                if (!isset($m[4])) return $m[0];
                return $m[1].self::col(self::columnNumber($m[2]) + ($m[1] ? 0 : $dc)).$m[3].((int) $m[4] + ($m[3] ? 0 : $dr));
            }, $expression);
            foreach (['t', 'si', 'ref'] as $attribute) $formula->removeAttribute($attribute);
        }
    }

    public static function xml(string $xml): DOMDocument
    {
        $doc = new DOMDocument;
        if (!$doc->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('Invalid template XML.');
        return $doc;
    }

    public static function col(int $number): string
    {
        $result = '';
        while ($number > 0) { $number--; $result = chr(65 + $number % 26).$result; $number = intdiv($number, 26); }
        return $result;
    }

    /** Give one cell a font override without altering other cells sharing its style. */
    public function setFontSize(string $sheet, string $address, int $points): void
    {
        $cell = $this->cell($sheet, $address);
        if (!$cell) throw new RuntimeException('Unable to find the report title cell.');
        $styles = $this->styles;
        $fonts = $styles->getElementsByTagName('fonts')->item(0);
        $formats = $styles->getElementsByTagName('cellXfs')->item(0);
        $format = $formats->getElementsByTagName('xf')->item((int) $cell->getAttribute('s'))->cloneNode(true);
        $font = $fonts->getElementsByTagName('font')->item((int) $format->getAttribute('fontId'))->cloneNode(true);
        $size = $font->getElementsByTagName('sz')->item(0);
        if (!$size) { $size = $styles->createElementNS(self::NS, 'sz'); $font->appendChild($size); }
        $size->setAttribute('val', (string) $points);
        $format->setAttribute('fontId', (string) $fonts->getElementsByTagName('font')->length);
        $format->setAttribute('applyFont', '1');
        $cell->setAttribute('s', (string) $formats->getElementsByTagName('xf')->length);
        $fonts->appendChild($font); $formats->appendChild($format);
        $fonts->setAttribute('count', (string) $fonts->getElementsByTagName('font')->length);
        $formats->setAttribute('count', (string) $formats->getElementsByTagName('xf')->length);
    }

    public function cell(string $sheet, string $address): ?DOMElement
    {
        $xp = new DOMXPath($this->sheets[$sheet]);
        $xp->registerNamespace('s', self::NS);
        return $xp->query('//s:sheetData/s:row/s:c[@r="'.$address.'"]')->item(0);
    }

    public function value(string $sheet, string $address): mixed
    {
        $cell = $this->cell($sheet, $address);
        if (!$cell) return null;
        if ($cell->getAttribute('t') === 's') return $this->strings[(int) $cell->getElementsByTagName('v')->item(0)?->textContent] ?? '';
        if ($cell->getAttribute('t') === 'inlineStr') return $cell->getElementsByTagName('t')->item(0)?->textContent;
        return $cell->getElementsByTagName('v')->item(0)?->textContent;
    }

    public function set(string $sheet, string $address, mixed $value): void
    {
        $cell = $this->cell($sheet, $address);
        if (!$cell) {
            preg_match('/^(\D+)(\d+)$/', $address, $parts);
            $row = $this->row($sheet, (int) $parts[2]);
            if (!$row) {
                $row = $this->sheets[$sheet]->createElementNS(self::NS, 'row');
                $row->setAttribute('r', $parts[2]);
                $data = $this->sheets[$sheet]->getElementsByTagName('sheetData')->item(0);
                $before = null;
                foreach ($data->childNodes as $existing) if ($existing instanceof DOMElement && (int) $existing->getAttribute('r') > (int) $parts[2]) { $before = $existing; break; }
                $data->insertBefore($row, $before);
            }
            $cell = $this->sheets[$sheet]->createElementNS(self::NS, 'c');
            $cell->setAttribute('r', $address);
            $row->appendChild($cell);
        }
        self::write($cell, $value);
        // Excel requires cells in increasing column order.
        $cells = iterator_to_array($cell->parentNode->childNodes);
        usort($cells, fn ($a, $b) => self::columnNumber($a->getAttribute('r')) <=> self::columnNumber($b->getAttribute('r')));
        foreach ($cells as $item) $cell->parentNode->appendChild($item);
    }

    private static function columnNumber(string $address): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/[^A-Z]/', '', $address)) as $letter) $n = $n * 26 + ord($letter) - 64;
        return $n;
    }

    public static function write(DOMElement $cell, mixed $value): void
    {
        while ($cell->firstChild) $cell->removeChild($cell->firstChild);
        $cell->removeAttribute('t');
        $doc = $cell->ownerDocument;
        if (is_array($value) && isset($value['formula'])) {
            $node = $doc->createElementNS(self::NS, 'f');
            $node->appendChild($doc->createTextNode($value['formula']));
            $cell->appendChild($node);
        } elseif (is_int($value) || is_float($value)) {
            $cell->appendChild($doc->createElementNS(self::NS, 'v', (string) $value));
        } elseif ($value !== null && $value !== '') {
            $cell->setAttribute('t', 'inlineStr');
            $inline = $doc->createElementNS(self::NS, 'is');
            $text = $doc->createElementNS(self::NS, 't');
            $text->setAttribute('xml:space', 'preserve');
            $text->appendChild($doc->createTextNode(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $value)));
            $inline->appendChild($text); $cell->appendChild($inline);
        }
    }

    public function row(string $sheet, int $number): ?DOMElement
    {
        $xp = new DOMXPath($this->sheets[$sheet]); $xp->registerNamespace('s', self::NS);
        return $xp->query('//s:sheetData/s:row[@r="'.$number.'"]')->item(0);
    }

    public function copyRow(string $sheet, int $source, int $number, array $values = []): DOMElement
    {
        $row = $this->row($sheet, $source)?->cloneNode(true) ?? $this->sheets[$sheet]->createElementNS(self::NS, 'row');
        $row->setAttribute('r', (string) $number);
        $row->removeAttribute('spans');
        foreach (iterator_to_array($row->childNodes) as $cell) {
            if (!$cell instanceof DOMElement) continue;
            $col = preg_replace('/\d/', '', $cell->getAttribute('r'));
            $cell->setAttribute('r', $col.$number);
            self::write($cell, $values[$col] ?? null);
            unset($values[$col]);
        }
        foreach ($values as $col => $value) {
            $cell = $this->sheets[$sheet]->createElementNS(self::NS, 'c');
            $cell->setAttribute('r', $col.$number); self::write($cell, $value); $row->appendChild($cell);
        }
        $cells = iterator_to_array($row->childNodes);
        usort($cells, fn ($a, $b) => self::columnNumber($a->getAttribute('r')) <=> self::columnNumber($b->getAttribute('r')));
        foreach ($cells as $cell) $row->appendChild($cell);
        return $row;
    }

    public function replaceRows(string $sheet, array $rows, array $merges, string $lastColumn, int $lastRow): void
    {
        $doc = $this->sheets[$sheet]; $data = $doc->getElementsByTagName('sheetData')->item(0);
        while ($data->firstChild) $data->removeChild($data->firstChild);
        foreach ($rows as $row) $data->appendChild($row);
        $mergeNode = $doc->getElementsByTagName('mergeCells')->item(0);
        if ($mergeNode) $mergeNode->parentNode->removeChild($mergeNode);
        if ($merges) {
            $mergeNode = $doc->createElementNS(self::NS, 'mergeCells');
            $mergeNode->setAttribute('count', (string) count($merges));
            foreach ($merges as $range) { $merge = $doc->createElementNS(self::NS, 'mergeCell'); $merge->setAttribute('ref', $range); $mergeNode->appendChild($merge); }
            // mergeCells follows sheetData, sheet protection and autoFilter, before page options.
            $next = $data->nextSibling;
            while ($next && in_array($next->localName, ['sheetCalcPr', 'sheetProtection', 'protectedRanges', 'scenarios', 'autoFilter', 'sortState', 'dataConsolidate', 'customSheetViews'])) $next = $next->nextSibling;
            $data->parentNode->insertBefore($mergeNode, $next);
        }
        $dimension = $doc->getElementsByTagName('dimension')->item(0);
        if ($dimension) $dimension->setAttribute('ref', 'A1:'.$lastColumn.$lastRow);
        foreach (['rowBreaks', 'colBreaks', 'conditionalFormatting', 'dataValidations'] as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $node) $node->parentNode->removeChild($node);
        }
    }

    public function merges(string $sheet, int $through): array
    {
        $result = [];
        foreach ($this->sheets[$sheet]->getElementsByTagName('mergeCell') as $merge) {
            $ref = $merge->getAttribute('ref'); preg_match('/(\d+)$/', $ref, $m);
            if ((int) $m[1] <= $through) $result[] = $ref;
        }
        return $result;
    }

    public function finish(array $printEnds, string $activeSheet, ?string $newSheetName = null): string
    {
        // Keep all style edits in memory until serialization. Some libzip builds
        // return false when reading an entry replaced by addFromString before close().
        $this->zip->addFromString('xl/styles.xml', $this->styles->saveXML());
        foreach ($this->sheets as $name => $doc) {
            foreach ($doc->getElementsByTagName('c') as $cell) {
                if ($cell->getAttribute('t') === 's') self::write($cell, $this->strings[(int) $cell->getElementsByTagName('v')->item(0)?->textContent] ?? '');
                // Historical external workbook references have no live data source.
                $formula = $cell->getElementsByTagName('f')->item(0);
                if ($formula && preg_match('/\[\d+\]/', $formula->textContent)) {
                    $cached = $cell->getElementsByTagName('v')->item(0)?->textContent;
                    self::write($cell, is_numeric($cached) ? (float) $cached : $cached);
                }
            }
            foreach ($doc->getElementsByTagName('f') as $formula) {
                foreach (iterator_to_array($formula->parentNode->getElementsByTagName('v')) as $cached) $cached->parentNode->removeChild($cached);
            }
            $this->zip->addFromString($this->paths[$name], $doc->saveXML());
        }
        $workbook = self::xml($this->zip->getFromName('xl/workbook.xml'));
        $sheetNames = array_keys($this->sheets);
        foreach ($workbook->getElementsByTagName('definedName') as $defined) {
            $name = $sheetNames[(int) $defined->getAttribute('localSheetId')] ?? '';
            if (isset($printEnds[$name]) && $defined->getAttribute('name') === '_xlnm.Print_Area') $defined->nodeValue = "'".str_replace("'", "''", $name)."'!\$A\$1:".$printEnds[$name];
        }
        foreach ($workbook->getElementsByTagName('workbookView') as $view) $view->setAttribute('activeTab', (string) array_search($activeSheet, $sheetNames, true));
        $calc = $workbook->getElementsByTagName('calcPr')->item(0);
        if (!$calc) { $calc = $workbook->createElementNS(self::NS, 'calcPr'); $workbook->documentElement->appendChild($calc); }
        $calc->setAttribute('calcMode', 'auto'); $calc->setAttribute('fullCalcOnLoad', '1'); $calc->setAttribute('forceFullCalc', '1');
        $this->zip->addFromString('xl/workbook.xml', $workbook->saveXML());
        $this->zip->deleteName('xl/calcChain.xml');
        $this->zip->deleteName('xl/sharedStrings.xml');
        foreach (iterator_to_array($workbook->getElementsByTagName('externalReferences')) as $node) $node->parentNode->removeChild($node);
        $this->zip->addFromString('xl/workbook.xml', $workbook->saveXML());
        foreach (['xl/_rels/workbook.xml.rels', '[Content_Types].xml'] as $path) {
            $doc = self::xml($this->zip->getFromName($path));
            foreach (iterator_to_array($doc->documentElement->childNodes) as $node) if ($node instanceof DOMElement && (preg_match('#/(calcChain|sharedStrings|externalLink)$#', $node->getAttribute('Type')) || preg_match('#^/xl/(calcChain.xml|sharedStrings.xml|externalLinks/)#', $node->getAttribute('PartName')))) $node->parentNode->removeChild($node);
            $this->zip->addFromString($path, $doc->saveXML());
        }
        ExcelTemplateCompatibility::clean($this->zip);
        // Commit compatibility edits before reading them; libzip versions differ
        // in whether a pending addFromString entry can be read immediately.
        $this->zip->close();
        if ($this->zip->open($this->path) !== true) throw new RuntimeException('Unable to reopen the report workbook.');
        $unused = [];
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $name = $this->zip->getNameIndex($i);
            if (str_starts_with($name, 'xl/externalLinks/')) $unused[] = $name;
        }
        foreach ($unused as $name) $this->zip->deleteName($name);
        foreach ($this->paths as $name => $path) {
            $doc = self::xml($this->zip->getFromName($path));
            foreach ($doc->getElementsByTagName('sheetView') as $view) $view->setAttribute('tabSelected', $name === $activeSheet ? '1' : '0');
            $this->zip->addFromString($path, $doc->saveXML());
        }
        if ($newSheetName && $newSheetName !== $activeSheet) {
            // Update worksheet references in formulas, names, drawings and chart definitions together.
            $this->zip->close();
            if ($this->zip->open($this->path) !== true) throw new RuntimeException('Unable to reopen the report workbook.');
            $names = []; for ($i = 0; $i < $this->zip->numFiles; $i++) $names[] = $this->zip->getNameIndex($i);
            foreach ($names as $name) {
                if (!str_ends_with($name, '.xml')) continue;
                $xml = $this->zip->getFromName($name);
                if (str_contains($xml, $activeSheet)) $this->zip->addFromString($name, str_replace($activeSheet, $newSheetName, $xml));
            }
        }
        $this->zip->close();
        return $this->path;
    }
}
