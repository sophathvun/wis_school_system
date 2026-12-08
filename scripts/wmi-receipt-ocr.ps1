param([Parameter(Mandatory=$true)][string]$ImagePath,[switch]$DetectFaces)
$ErrorActionPreference='Stop'
[Console]::OutputEncoding=New-Object System.Text.UTF8Encoding($false)
Add-Type -AssemblyName System.Runtime.WindowsRuntime
[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime] > $null
[Windows.Graphics.Imaging.BitmapDecoder,Windows.Foundation,ContentType=WindowsRuntime] > $null
[Windows.Media.Ocr.OcrEngine,Windows.Foundation,ContentType=WindowsRuntime] > $null
$script:awaitMethod=([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {$_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1'})[0]
function Await-Result($Operation,$ResultType){
    $task=$script:awaitMethod.MakeGenericMethod($ResultType).Invoke($null,@($Operation))
    try{$task.Wait()}catch{throw $task.Exception.GetBaseException()}
    return $task.Result
}
if(!$DetectFaces){$engine=[Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages();if($null -eq $engine){throw 'No local OCR language is installed.'}}
$ImagePath=[System.IO.Path]::GetFullPath($ImagePath)
$file=Await-Result ([Windows.Storage.StorageFile]::GetFileFromPathAsync($ImagePath)) ([Windows.Storage.StorageFile])
$stream=Await-Result ($file.OpenReadAsync()) ([Windows.Storage.Streams.IRandomAccessStreamWithContentType])
try{
    $decoder=Await-Result ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap=Await-Result ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    try{
        if($DetectFaces){
            [Windows.Media.FaceAnalysis.FaceDetector,Windows.Foundation,ContentType=WindowsRuntime] > $null
            $detector=Await-Result ([Windows.Media.FaceAnalysis.FaceDetector]::CreateAsync()) ([Windows.Media.FaceAnalysis.FaceDetector])
            $gray=[Windows.Graphics.Imaging.SoftwareBitmap]::Convert($bitmap,[Windows.Graphics.Imaging.BitmapPixelFormat]::Gray8)
            try{
                $faces=Await-Result ($detector.DetectFacesAsync($gray)) ([System.Collections.Generic.IList[Windows.Media.FaceAnalysis.DetectedFace]])
                $portrait=$false
                foreach($face in $faces){if(($face.FaceBox.Width*$face.FaceBox.Height)/($bitmap.PixelWidth*$bitmap.PixelHeight) -ge 0.02){$portrait=$true}}
                [Console]::Write((@{available=$true;portrait=$portrait}|ConvertTo-Json -Compress))
            }finally{$gray.Dispose()}
        }else{
            $result=Await-Result ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
            [Console]::Write($result.Text)
        }
    }finally{$bitmap.Dispose()}
}finally{$stream.Dispose()}
