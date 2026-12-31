<?php

namespace App\Support;

class DashboardThemes
{
    public const DEFAULT = 'classic';

    public static function catalog(): array
    {
        return [
            'classic' => ['name' => 'Classic', 'description' => 'The familiar dashboard with clean cards and clear charts.', 'icon' => 'ti-layout-dashboard'],
            'soft-wave' => ['name' => 'Soft Wave', 'description' => 'Pastel waves, rounded cards and circular icons inspired by Discipline Overview.', 'icon' => 'ti-ripple'],
            'aurora' => ['name' => 'Aurora', 'description' => 'Violet and teal gradients with softly tinted panels.', 'icon' => 'ti-sparkles'],
            'executive' => ['name' => 'Executive', 'description' => 'Navy headings, gold accents and a structured report style.', 'icon' => 'ti-briefcase'],
            'international' => ['name' => 'International Premium', 'description' => 'Refined navy and teal, spacious cards and a polished international school identity.', 'icon' => 'ti-world'],
        ];
    }

    public static function normalize(?string $theme): string
    {
        return isset(self::catalog()[$theme ?? '']) ? $theme : self::DEFAULT;
    }
}
