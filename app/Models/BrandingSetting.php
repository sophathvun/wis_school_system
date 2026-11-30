<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

class BrandingSetting extends Model
{
    protected $table = 'tb_branding_setting';

    protected $fillable = ['gep_report_logo_path', 'gep_sidebar_logo_path', 'gep_light_sidebar_logo_path', 'sidebar_logo_path', 'light_sidebar_logo_path', 'login_logo_path', 'shortcut_icon_path', 'favicon_path', 'footer_logo_path', 'report_logo_1_path', 'report_logo_2_path', 'footer_text'];

    public static function current(): self
    {
        try {
            return static::query()->first() ?? static::create(['footer_text' => 'All rights reserved.']);
        } catch (QueryException) {
            // Keep layouts renderable in isolated test/install environments before migrations run.
            return new static(['footer_text' => 'All rights reserved.']);
        }
    }
}
