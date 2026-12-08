<?php
namespace App\Http\Controllers;

use App\Models\{GepGraduation,GepCertificateSetting};

class GepCertificateVerificationController
{
    public function show(string $token)
    {
        $certificate=GepGraduation::with('student')->where('qr_token',$token)->where('status','completed')->whereNotNull('active_slot')->whereNotNull('certificate_number')->firstOrFail();
        $settings=GepCertificateSetting::where('term_assignment_id',$certificate->term_assignment_id)->first();
        abort_unless($settings?->given_date,404);
        return response()->view('gep.certificate-verification',compact('certificate','settings'))
            ->header('Cache-Control','no-store, private')->header('X-Robots-Tag','noindex, nofollow');
    }
}
