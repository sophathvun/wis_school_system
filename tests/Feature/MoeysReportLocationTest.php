<?php

use App\Http\Controllers\ReportsController;
use App\Models\SchoolInfo;
use Illuminate\Database\Eloquent\Model;

it('prints the official capital or province label from campus address settings', function ($province, $expected) {
    $campus = new SchoolInfo(['campus_name_en'=>'BCH']);
    $address = new class extends Model {};
    $address->setAttribute('province_name_kh', $province);
    $campus->setRelation('addressProvince', $address);
    $location = (new ReflectionMethod(ReportsController::class, 'moeysLocation'))->invoke(new ReportsController, $campus);
    expect($location)->toBe($expected);
})->with([
    ['ភ្នំពេញ','រាជធានីភ្នំពេញ'],
    ['រាជធានីភ្នំពេញ','រាជធានីភ្នំពេញ'],
    ['ព្រះសីហនុ','ខេត្តព្រះសីហនុ'],
    ['ខេត្តព្រះសីហនុ','ខេត្តព្រះសីហនុ'],
]);

it('keeps a correctly spelled location when only older campus text is available', function ($name, $expected) {
    $campus = new SchoolInfo(['campus_name_en'=>$name]);$campus->setRelation('addressProvince', null);
    expect((new ReflectionMethod(ReportsController::class, 'moeysLocation'))->invoke(new ReportsController, $campus))->toBe($expected);
})->with([['Phnom Penh','រាជធានីភ្នំពេញ'],['Sihanoukville','ខេត្តព្រះសីហនុ'],['STD','រាជធានីភ្នំពេញ']]);
