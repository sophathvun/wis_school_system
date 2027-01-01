<?php

// CLI-only, read-only checks. Does not bootstrap Laravel or access documents/DB.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
$failures = 0;
$report = static function (bool $ok, string $message) use (&$failures): void {
    echo ($ok ? 'PASS: ' : 'FAIL: ').$message.PHP_EOL;
    if (!$ok) ++$failures;
};
echo 'G9 deployment preflight: no database/cloud requests, writes or cleanup actions.'.PHP_EOL;
$report(PHP_VERSION_ID >= 80300, 'CLI PHP '.PHP_VERSION.'; application requires PHP 8.3 or later.');
foreach (['zip', 'gd', 'pdo', 'fileinfo', 'mbstring'] as $extension) $report(extension_loaded($extension), 'PHP extension '.$extension);
$report(function_exists('gd_info') && !empty(gd_info()['WebP Support']), 'GD WebP support');
foreach (['fsync', 'flock', 'link'] as $function) $report(function_exists($function), 'Recovery function '.$function);

$classes = [
    'App\\Models\\G9ExamCertificateFile' => 'app/Models/G9ExamCertificateFile.php',
    'App\\Models\\G9ExamCandidate' => 'app/Models/G9ExamCandidate.php',
    'App\\Services\\IdriveUploadSync' => 'app/Services/IdriveUploadSync.php',
    'App\\Services\\G12CertificateImage' => 'app/Services/G12CertificateImage.php',
    'App\\Services\\G9CertificateTracking' => 'app/Services/G9CertificateTracking.php',
    'App\\Services\\G9ExamDocumentReader' => 'app/Services/G9ExamDocumentReader.php',
    'App\\Services\\G9DocumentCleanupReview' => 'app/Services/G9DocumentCleanupReview.php',
    'App\\Services\\G9ExamDocumentQuarantine' => 'app/Services/G9ExamDocumentQuarantine.php',
    'App\\Services\\G9BackedCleanupPlan' => 'app/Services/G9BackedCleanupPlan.php',
    'App\\Services\\G9BackedLocalCleanup' => 'app/Services/G9BackedLocalCleanup.php',
    'App\\Http\\Controllers\\G9CertificateTrackingController' => 'app/Http/Controllers/G9CertificateTrackingController.php',
    'App\\Console\\Commands\\AuditG9ExamIdriveFiles' => 'app/Console/Commands/AuditG9ExamIdriveFiles.php',
    'App\\Console\\Commands\\SyncG9ExamIdriveFiles' => 'app/Console/Commands/SyncG9ExamIdriveFiles.php',
    'App\\Console\\Commands\\InventoryG9LocalDocuments' => 'app/Console/Commands/InventoryG9LocalDocuments.php',
    'App\\Console\\Commands\\CheckG9DocumentCloudReaders' => 'app/Console/Commands/CheckG9DocumentCloudReaders.php',
    'App\\Console\\Commands\\PreviewG9DocumentCleanup' => 'app/Console/Commands/PreviewG9DocumentCleanup.php',
    'App\\Console\\Commands\\StageG9ExamDocument' => 'app/Console/Commands/StageG9ExamDocument.php',
    'App\\Console\\Commands\\ExportG9DocumentBackup' => 'app/Console/Commands/ExportG9DocumentBackup.php',
    'App\\Console\\Commands\\ReviewBackedG9LocalCleanup' => 'app/Console/Commands/ReviewBackedG9LocalCleanup.php',
    'App\\Console\\Commands\\CleanupBackedG9LocalDocuments' => 'app/Console/Commands/CleanupBackedG9LocalDocuments.php',
];
$syntaxOk = [];
$canLint = function_exists('proc_open');
foreach (array_merge(array_values($classes), ['config/g9_exam_storage.php']) as $relative) {
    $path = $root.'/'.$relative;
    $readable = is_file($path) && is_readable($path);
    $report($readable, $relative.' exists and is readable');
    $syntaxOk[$relative] = $readable;
    if (!$readable || !$canLint) continue;
    $process = proc_open([PHP_BINARY, '-l', $path], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) { $report(false, 'Cannot start syntax check for '.$relative); $syntaxOk[$relative] = false; continue; }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $syntaxOk[$relative] = proc_close($process) === 0;
    $report($syntaxOk[$relative], 'PHP syntax '.$relative);
    if (!$syntaxOk[$relative]) echo trim($output).PHP_EOL;
}
if (!$canLint) { $report(false, 'proc_open is unavailable; run php -l manually on the deployment files.'); }

$autoload = $root.'/vendor/autoload.php';
$report(is_file($autoload) && is_readable($autoload), 'Composer vendor/autoload.php');
if (is_file($autoload) && is_readable($autoload)) {
    try {
        $loader = require $autoload;
        echo 'INFO: Composer classmap authoritative: '.($loader->isClassMapAuthoritative() ? 'yes' : 'no').PHP_EOL;
        foreach ($classes as $class => $relative) {
            if (!$syntaxOk[$relative]) continue;
            try {
                $report(class_exists($class), 'Autoload '.$class);
            } catch (Throwable) { $report(false, 'Autoload '.$class.'; inspect missing dependency or PHP compatibility.'); }
        }
    } catch (Throwable) { $report(false, 'Composer autoloader could not initialize.'); }
}
echo 'Preflight failures: '.$failures.'.'.PHP_EOL;
echo 'This checks CLI deployment only. It does not certify web PHP, permissions, cloud access, or approve deletion.'.PHP_EOL;
exit($failures ? 1 : 0);
