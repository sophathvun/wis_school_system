<?php

namespace App\Support;

final class StudentRemarks
{
    /** Remove recognized legacy import diagnostics, retaining all other staff text. */
    public static function userText(?string $value): ?string
    {
        if ($value === null || !str_contains($value, 'Registrar review')) return $value;
        $lines = preg_split('/\R/u', $value);
        $kept = [];
        $review = false;
        $removed = false;
        foreach ($lines as $line) {
            if (preg_match('/^\s*Registrar review\s*[—–-]\s*.+\.(?:xlsx|xls|csv)\s+row\s+\d+:\s*$/u', $line)) {
                $review = true;
                $removed = true;
                continue;
            }
            $field='(?:full_name_(?:en|kh)|gender|date_of_birth|email|nationality_country_id|(?:birth|address)_(?:country_id|province_id|district_id|commune_id|village_id|location)|current_address(?:_en|_kh)?)';
            $message='(?:Missing|Unmatched|Conflicting|Inconsistent|Ambiguous|Unrecognized email left blank|Future date left blank|Mixed|Text placed according to its language|Location left for registrar review)';
            $source='(?:Province of Birth|KH_(?:Sangkat|Khan|City|Place_of_Birth|khan_pob|sangkat_pob|phoum_pob)|khan_pob|sangkat_pob|phoum_pob)';
            if ($review && preg_match('/^\s*(?:'.$field.':\s*'.$message.'\b.*|'.$source.':.*)\s*$/u', $line)) {
                $removed = true;
                continue;
            }
            // Empty lines may separate generated location labels. A staff line ends the block.
            if (trim($line) !== '') $review = false;
            $kept[] = $line;
        }
        if (!$removed) return $value;
        $text = trim(implode("\n", $kept));
        $text = preg_replace('/\n(?:[\t ]*\n){2,}/u', "\n\n", $text);
        return $text === '' ? null : $text;
    }
}
