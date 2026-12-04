<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class CustomStudentListPreference
{
    private const REPORT='wis-custom-student-list';

    public static function columns(?int $userId,string $report=self::REPORT): ?array
    {
        if(!$userId)return null;
        $settings=DB::table('user_report_preferences')->where('user_id',$userId)->where('report',$report)->value('settings');
        return $settings===null?null:(json_decode($settings,true)['selected_columns']??null);
    }

    public static function save(int $userId,array $columns,string $report=self::REPORT): void
    {
        DB::table('user_report_preferences')->upsert([[
            'user_id'=>$userId,'report'=>$report,'settings'=>json_encode(['selected_columns'=>array_values($columns)]),
            'created_at'=>now(),'updated_at'=>now(),
        ]],['user_id','report'],['settings','updated_at']);
    }
}
