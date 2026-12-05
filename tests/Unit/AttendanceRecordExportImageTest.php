<?php

use App\Support\AttendanceRecordExport;

it('preserves transparent logo pixels and original resolution in Excel', function (string $format) {
    $image = imagecreatetruecolor(640, 200);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagesetpixel($image, 10, 10, imagecolorallocatealpha($image, 25, 35, 90, 64));
    imagesetpixel($image, 11, 10, imagecolorallocatealpha($image, 25, 35, 90, 0));
    ob_start();
    if ($format === 'webp') imagewebp($image, null, IMG_WEBP_LOSSLESS);
    else imagepng($image);
    $source = ob_get_clean();
    imagedestroy($image);

    $bytes = (new AttendanceRecordExport)->tableXlsx('Report', 'Term', ['Name'], [], [24], 'data:image/'.$format.';base64,'.base64_encode($source));
    $path = tempnam(sys_get_temp_dir(), 'logo-xlsx-test-');
    file_put_contents($path, $bytes);
    $zip = new ZipArchive;
    try {
        expect($zip->open($path))->toBeTrue();
        $saved = imagecreatefromstring($zip->getFromName('xl/media/image1.png'));
        expect(imagesx($saved))->toBe(640)->and(imagesy($saved))->toBe(200);
        foreach ([[0, 0, 127], [10, 10, 64], [11, 10, 0]] as [$x, $y, $alpha]) {
            expect(imagecolorsforindex($saved, imagecolorat($saved, $x, $y))['alpha'])->toBe($alpha);
        }
        expect(imagecolorsforindex($saved, imagecolorat($saved, 11, 10)))->toBe(['red'=>25, 'green'=>35, 'blue'=>90, 'alpha'=>0]);
        imagedestroy($saved);
    } finally {
        $zip->close();
        unlink($path);
    }
})->with(['png', 'webp']);
