<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\StudentPhotoCloud;
use Illuminate\Http\Request;

class StudentPhotoDeliveryController
{
    public function __invoke(Request $request, Student $student, StudentPhotoCloud $cloud)
    {
        // Signed links are supplied by existing authorized student screens, and
        // cannot be reused to discover a replacement portrait after its path changes.
        abort_unless($request->query('v') === substr(hash('sha256', $student->photo_path ?? ''), 0, 20), 404);
        return $cloud->image($student);
    }
}
