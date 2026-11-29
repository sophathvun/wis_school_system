<?php

namespace App\Services;

use App\Models\{GepStudent,User};
use App\Support\GepIdCardPermissions;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;

class GepIdCardQrCodes
{
    public static function missing($query)
    {
        return $query->where(fn($q)=>$q->whereNull('id_card_qr_code')->orWhere('id_card_qr_code',''));
    }

    public static function permitted(User $user)
    {
        $query=GepStudent::query();
        // Super administrators can also prepare imported profiles awaiting their first enrollment.
        if(!$user->isSuperAdmin())$query->whereHas('enrollments',fn($q)=>$q->whereIn('campus_id',GepIdCardPermissions::campuses($user,'generate-qr')->pluck('id')));
        return $query;
    }

    public static function ensure(int $studentId): bool
    {
        // Older installations remain usable while the ID-card migration is being deployed.
        if(!Schema::hasColumn('tb_gep_student','id_card_qr_code'))return false;
        return self::missing(DB::table('tb_gep_student')->where('id',$studentId))
            ->update(['id_card_qr_code'=>Str::random(48),'updated_at'=>now()])>0;
    }
}
