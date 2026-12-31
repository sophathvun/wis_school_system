<?php
use Illuminate\Support\Facades\Route;
Route::get('/wmi/register/{token}',[\App\Http\Controllers\WmiOnlineController::class,'form'])->middleware('throttle:60,1')->name('wmi-public.form');
Route::post('/wmi/register/{token}',[\App\Http\Controllers\WmiOnlineController::class,'submit'])->middleware('throttle:8,1')->name('wmi-public.submit');
Route::post('/wmi/register/{token}/student-lookup',[\App\Http\Controllers\WmiOnlineController::class,'lookup'])->middleware('throttle:12,1')->name('wmi-public.lookup');
Route::get('/wmi/register/{token}/payment-qr',[\App\Http\Controllers\WmiOnlineController::class,'paymentQr'])->middleware('throttle:60,1')->name('wmi-public.payment-qr');
Route::post('/wmi/register/{token}/receipt-check',[\App\Http\Controllers\WmiOnlineController::class,'checkReceipt'])->middleware('throttle:12,1')->name('wmi-public.receipt-check');
Route::get('/wmi/application/{token}',[\App\Http\Controllers\WmiOnlineController::class,'status'])->middleware('throttle:60,1')->name('wmi-public.status');
Route::get('/wmi/application/{token}/telegram',[\App\Http\Controllers\WmiOnlineController::class,'telegram'])->middleware('throttle:60,1')->name('wmi-public.telegram');
Route::post('/wmi/application/{token}',[\App\Http\Controllers\WmiOnlineController::class,'resubmit'])->middleware('throttle:8,1')->name('wmi-public.resubmit');
use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SchoolInfoController;
use App\Http\Controllers\EducationLevelController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\SchoolGroupController;
use App\Http\Controllers\StudentEnrollmentController;
use App\Http\Controllers\EnrollmentWorkflowController;
use App\Http\Controllers\GraduationController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\LocationController;
use App\Services\CampusContext;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\FamilyMemberController;
use App\Http\Controllers\OccupationController;
use App\Http\Controllers\NationalityController;
use App\Http\Controllers\BrandingSettingController;
use App\Http\Controllers\AccessManagementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasskeyController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\DepartmentManagementController;
use App\Http\Controllers\PositionManagementController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\StudentSearchController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\StudentDataTransferController;
use App\Http\Controllers\WithdrawalReasonController;
use App\Http\Controllers\StudentReentryController;
use App\Http\Controllers\StudentDocumentController;
use App\Http\Controllers\StudentDocumentTypeController;
use App\Http\Controllers\SummerSchoolController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\AcademicTrackController;
use App\Http\Controllers\DashboardTemplateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\HomeroomController;
use App\Http\Controllers\StaffManagementController;
use App\Http\Controllers\HrmSettingsController;
use App\Http\Controllers\StudentIdCardQrController;

// Signed progress URLs expose counts only and avoid session writes while the import request is running.
Route::get('/student-import-progress/{token}', [StudentDataTransferController::class, 'progress'])
    ->middleware('signed')->withoutMiddleware('web')
    ->name('student-data-transfer.progress');

Route::get('/app-icon.svg', function () {
    $branding = \App\Models\BrandingSetting::current();
    $iconPath = $branding->shortcut_icon_path ?: $branding->login_logo_path ?: $branding->favicon_path ?: $branding->sidebar_logo_path;
    $fallback = public_path('pwa-icon.svg');
    $absolutePath = $iconPath ? storage_path('app/public/' . ltrim($iconPath, '/')) : null;

    if (!$absolutePath || !is_file($absolutePath)) {
        $absolutePath = is_file($fallback) ? $fallback : null;
    }

    $mime = $absolutePath ? (mime_content_type($absolutePath) ?: 'image/png') : 'image/svg+xml';
    $data = $absolutePath ? base64_encode(file_get_contents($absolutePath)) : '';
    $href = $data ? "data:{$mime};base64,{$data}" : '';

    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
    <rect width="512" height="512" rx="112" fill="#ffffff"/>
    <image href="{$href}" x="86" y="86" width="340" height="340" preserveAspectRatio="xMidYMid meet"/>
</svg>
SVG;

    return response($svg, 200, [
        'Content-Type' => 'image/svg+xml',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
})->name('app.icon');

Route::get('/app.webmanifest', function () {
    $branding = \App\Models\BrandingSetting::current();
    $iconPath = $branding->shortcut_icon_path ?: $branding->login_logo_path ?: $branding->favicon_path ?: $branding->sidebar_logo_path;
    $iconVersion = $iconPath ? substr(md5($iconPath), 0, 10) : 'default';
    $iconUrl = route('app.icon', ['v' => $iconVersion]);

    return response()->json([
        'name' => 'Western International School System',
        'short_name' => 'WIS School',
        'description' => 'Western International School management system',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'background_color' => '#f4f7fb',
        'theme_color' => '#206bc4',
        'orientation' => 'portrait',
        'icons' => [
            [
                'src' => $iconUrl,
                'sizes' => 'any',
                'type' => 'image/svg+xml',
                'purpose' => 'any maskable',
            ],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json']);
})->name('app.manifest');

Route::middleware('guest')->group(function () {
    Route::get('/setup/admin', [AuthController::class, 'setupForm'])->name('setup.admin');
    Route::post('/setup/admin', [AuthController::class, 'setupAdmin']);
    Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/passkey/options', [PasskeyController::class, 'authenticationOptions'])
        ->middleware('throttle:10,1')->name('passkeys.login.options');
    Route::post('/login/passkey', [PasskeyController::class, 'authenticate'])
        ->middleware('throttle:10,1')->name('passkeys.login');
    Route::get('/forgot-password', [AuthController::class, 'forgotForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'forgot'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->name('password.update');
});

Route::get('/staff-card/{token}', [AuthController::class, 'publicStaffCard'])->name('staff-card.public');
Route::get('/staff-card/{token}/share.png', [AuthController::class, 'staffCardShareImage'])->name('staff-card.share-image');
Route::get('/staff-card/{token}/qr.svg', [AuthController::class, 'staffCardQr'])->name('staff-card.qr');
Route::get('/staff-card/{token}/vcard', [AuthController::class, 'staffCardVcard'])->name('staff-card.vcard');
Route::withoutMiddleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    \App\Http\Middleware\TrackUserPresence::class,
])->group(function(){
Route::get('/student-card/{qr}', [StudentIdCardQrController::class, 'publicCard'])->where('qr','[A-Za-z0-9_-]{1,100}')->middleware('throttle:60,1')->name('student-id-card.public');
Route::get('/gep-student-card/{token}', [\App\Http\Controllers\GepIdCardController::class, 'publicCard'])->where('token','[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('gep.id-cards.public');
Route::get('/student-card/{qr}/qr.svg', [StudentIdCardQrController::class, 'publicQr'])->where('qr','[A-Za-z0-9_-]{1,100}')->middleware('throttle:60,1')->name('student-id-card.public.qr');
Route::get('/certificates/g9/{token}', [\App\Http\Controllers\G9CertificateVerificationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('g9-certificate.verify');
Route::get('/certificates/gep/{token}', [\App\Http\Controllers\GepCertificateVerificationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('gep-certificate.verify');
Route::get('/certificates/k3/{token}', [\App\Http\Controllers\K3CertificateVerificationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('k3-certificate.verify');
Route::get('/certificates/g12/{token}', [\App\Http\Controllers\G12CertificateVerificationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('g12-certificate.verify');
});

Route::post('/gep/id-cards/generate', [\App\Http\Controllers\GepIdCardController::class, 'generate'])->middleware('auth')->name('gep.id-cards.generate');
Route::post('/gep/id-cards/generate-all', [\App\Http\Controllers\GepIdCardController::class, 'generateAll'])->middleware('auth')->name('gep.id-cards.generate-all');
Route::post('/gep/graduations', [\App\Http\Controllers\GepGraduationController::class, 'apply'])->middleware('auth')->name('gep.graduations.apply');
Route::post('/gep/graduations/confirm-all', [\App\Http\Controllers\GepGraduationController::class, 'confirmAll'])->middleware('auth')->name('gep.graduations.confirm-all');
Route::post('/gep/graduations/{graduation}/{action}', [\App\Http\Controllers\GepGraduationController::class, 'change'])->whereNumber('graduation')->where('action','confirm|cancel')->middleware('auth')->name('gep.graduations.change');
Route::post('/gep/id-cards/template', [\App\Http\Controllers\GepIdCardController::class, 'saveTemplate'])->middleware('auth')->name('gep.id-cards.template');
Route::get('/gep/id-cards/print', [\App\Http\Controllers\GepIdCardController::class, 'printCards'])->middleware('auth')->name('gep.id-cards.print');
Route::get('/gep/id-cards/{enrollment}/qr.svg', [\App\Http\Controllers\GepIdCardController::class, 'qr'])->whereNumber('enrollment')->middleware('auth')->name('gep.id-cards.qr');

Route::prefix('placement-test/{token}')->name('placement-test.')
    ->controller(\App\Http\Controllers\PlacementTestController::class)->group(function () {
        Route::get('/', 'take')->middleware('throttle:60,1')->name('take');
        Route::post('/start', 'startOnline')->middleware('throttle:10,1')->name('start');
        Route::post('/submit', 'submitOnline')->middleware('throttle:10,1')->name('submit');
    });

Route::middleware(['auth', 'active.user'])->prefix('students/placement-tests')->name('placement-tests.')
    ->controller(\App\Http\Controllers\PlacementTestController::class)->group(function () {
        Route::get('/data', 'data')->name('data');
        Route::post('/applicants', 'saveApplicant')->name('applicants.store');
        Route::post('/applicants/{applicant}', 'saveApplicant')->name('applicants.update');
        Route::post('/applicants/{applicant}/archive', 'archiveApplicant')->name('applicants.archive');
        Route::post('/questions', 'saveQuestion')->name('questions.store');
        Route::post('/questions/{question}', 'saveQuestion')->name('questions.update');
        Route::post('/questions/{question}/duplicate', 'duplicateQuestion')->name('questions.duplicate');
        Route::post('/questions/{question}/archive', 'archiveQuestion')->name('questions.archive');
        Route::post('/forms', 'saveForm')->name('forms.store');
        Route::post('/forms/{form}', 'saveForm')->name('forms.update');
        Route::post('/forms/{form}/questions', 'formQuestions')->name('forms.questions');
        Route::post('/forms/{form}/status', 'formStatus')->name('forms.status');
        Route::post('/forms/{form}/duplicate', 'duplicateForm')->name('forms.duplicate');
        Route::post('/applicants/{applicant}/assign', 'assign')->name('applicants.assign');
        Route::post('/attempts/{attempt}/manual-score', 'manualScore')->name('attempt.manual-score');
        Route::post('/attempts/{attempt}/scan', 'scan')->name('attempt.scan');
        Route::post('/attempts/{attempt}/invalidate', 'invalidateAttempt')->name('attempt.invalidate');
        Route::post('/scans/{scan}/verify', 'verifyScan')->name('scan.verify');
        Route::get('/attempts/{attempt}/print', 'print')->name('attempt.print');
        Route::post('/applicants/{applicant}/prepare-enrollment', 'prepareEnrollment')->name('applicants.enrollment');
        Route::post('/settings/subjects', 'saveSubject')->name('subjects.store');
        Route::post('/settings/subjects/{subject}', 'saveSubject')->name('subjects.update');
        Route::post('/settings/subjects/{subject}/status', 'subjectStatus')->name('subjects.status');
        Route::post('/settings/topics', 'saveTopic')->name('topics.store');
        Route::post('/settings/topics/{topic}', 'saveTopic')->name('topics.update');
        Route::post('/settings/topics/{topic}/status', 'topicStatus')->name('topics.status');
        Route::post('/settings', 'saveSettings')->name('settings.save');
        Route::get('/{section?}', 'index')->where('section', 'dashboard|applicants|questions|forms|sessions|marking|results|enrollment|settings')->name('index');
    });

Route::middleware(['auth', 'active.user'])->group(function () {
    Route::get('/help', [\App\Http\Controllers\HelpCenterController::class,'index'])->name('help.index');
    Route::get('/help/{slug}', [\App\Http\Controllers\HelpCenterController::class,'show'])->where('slug','[a-z0-9-]+')->name('help.show');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::middleware('auth')->group(function () {
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::post('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::post('/profile/passkeys/options', [PasskeyController::class, 'registrationOptions'])
        ->middleware('throttle:6,1')->name('profile.passkeys.options');
    Route::post('/profile/passkeys', [PasskeyController::class, 'register'])
        ->middleware('throttle:6,1')->name('profile.passkeys.store');
    Route::delete('/profile/passkeys/{passkey}', [PasskeyController::class, 'destroy'])
        ->middleware('throttle:12,1')->name('profile.passkeys.destroy');
    Route::post('/photos/size', [\App\Http\Controllers\StudentPhotoController::class, 'size'])
        ->middleware('throttle:60,1')->name('photos.size');
    Route::middleware(\App\Http\Middleware\EnsurePhotoEditorAccess::class)->prefix('photo-editor')->name('photo-editor.')->group(function () {
        Route::get('/', [\App\Http\Controllers\PhotoEditorController::class, 'index'])->name('index');
        Route::post('/size', [\App\Http\Controllers\PhotoEditorController::class, 'size'])
            ->middleware('throttle:60,1')->name('size');
        Route::post('/background', [\App\Http\Controllers\StudentPhotoController::class, 'profileBackground'])
            ->middleware('throttle:12,1')->name('background');
        Route::post('/download', [\App\Http\Controllers\PhotoEditorController::class, 'download'])
            ->middleware('throttle:60,1')->name('download');
    });
    Route::post('/profile/photo/background', [\App\Http\Controllers\StudentPhotoController::class, 'profileBackground'])
        ->middleware('throttle:12,1')->name('profile.photo.background');
    Route::post('/settings/users/photo/background', [\App\Http\Controllers\StudentPhotoController::class, 'userBackground'])
        ->middleware('throttle:12,1')->name('users.photo.background');
    Route::post('/hrm/staff-management/photo/background', [\App\Http\Controllers\StudentPhotoController::class, 'staffBackground'])
        ->middleware('throttle:12,1')->name('staff.photo.background');
    Route::patch('/profile/name-card', [AuthController::class, 'updateNameCard'])->name('profile.name-card.update');
    Route::post('/profile/name-card/regenerate', [AuthController::class, 'regenerateNameCard'])->name('profile.name-card.regenerate');
    Route::get('/profile/status', [AuthController::class, 'status'])->name('profile.status');
    Route::get('/feedback', [AuthController::class, 'feedbackForm'])->name('feedback');
    Route::post('/feedback', [AuthController::class, 'feedback'])->name('feedback.save');
    Route::get('/settings/feedback', [AuthController::class, 'feedbackList'])->name('feedback.admin');
    Route::get('/settings/users', [UserManagementController::class, 'index'])->name('users.index');
    Route::get('/settings/users/print', [UserManagementController::class, 'print'])->name('users.print');
    Route::get('/settings/users/excel', [UserManagementController::class, 'exportExcel'])->name('users.excel');
    Route::post('/settings/users', [UserManagementController::class, 'save'])->name('users.save');
    Route::delete('/settings/users/{user}', [UserManagementController::class, 'delete'])->name('users.delete');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/wmi-management/my-committee-assignments/{committee}', [\App\Http\Controllers\WmiExamCommitteeController::class, 'myAssignment'])->name('wmi-management.committees.my-assignment');
    Route::get('/wmi-management/my-committee-assignments/{committee}/policies/{policy}/{format}', [\App\Http\Controllers\WmiPolicyDocumentController::class, 'assignmentReport'])->whereNumber('policy')->whereIn('format',['print','pdf'])->name('wmi-management.committees.policy');
    Route::get('/notifications/unread', [NotificationController::class, 'unread'])->name('notifications.unread');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'read'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('/push/vapid-public-key', [PushSubscriptionController::class, 'publicKey'])->name('push.public-key');
    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscriptions.store');
    Route::post('/push/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:3,1')->name('push.test');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.subscriptions.destroy');
    Route::get('/communication/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/communication/chat/users', [ChatController::class, 'users'])->name('chat.users');
    Route::get('/communication/chat/conversations', [ChatController::class, 'conversations'])->name('chat.conversations');
    Route::get('/communication/chat/unread', [ChatController::class, 'unread'])->name('chat.unread');
    Route::post('/communication/chat', [ChatController::class, 'create'])->name('chat.create');
    Route::get('/communication/chat/messages/{message}/download', [ChatController::class, 'download'])->name('chat.messages.download');
    Route::delete('/communication/chat/messages/{message}', [ChatController::class, 'deleteMessage'])->name('chat.messages.delete');
    Route::put('/communication/chat/messages/{message}/reaction', [ChatController::class, 'setReaction'])->name('chat.messages.reaction');
    Route::delete('/communication/chat/messages/{message}/reaction', [ChatController::class, 'removeReaction'])->name('chat.messages.reaction.remove');
    Route::patch('/communication/chat/{conversation}', [ChatController::class, 'update'])->name('chat.update');
    Route::post('/communication/chat/{conversation}/members', [ChatController::class, 'addMembers'])->name('chat.members.add');
    Route::post('/communication/chat/{conversation}/admins', [ChatController::class, 'setAdmins'])->name('chat.admins.set');
    Route::post('/communication/chat/{conversation}/photo', [ChatController::class, 'updatePhoto'])->name('chat.photo.update');
    Route::get('/communication/chat/{conversation}/messages', [ChatController::class, 'messages'])->name('chat.messages');
    Route::post('/communication/chat/{conversation}/messages', [ChatController::class, 'send'])->name('chat.messages.send');
    Route::post('/communication/chat/{conversation}/voice', [ChatController::class, 'sendVoice'])->name('chat.voice.send');
    Route::post('/communication/chat/{conversation}/call', [ChatController::class, 'callStart'])->name('chat.call.start');
    Route::get('/communication/chat/calls/pending', [ChatController::class, 'pendingCalls'])->name('chat.calls.pending');
    Route::get('/communication/chat/calls/{call}', [ChatController::class, 'callShow'])->name('chat.calls.show');
    Route::get('/communication/chat/calls/{call}/signals', [ChatController::class, 'callSignals'])->name('chat.calls.signals');
    Route::post('/communication/chat/calls/{call}/signals', [ChatController::class, 'callSignal'])->name('chat.calls.signals.store');
    Route::post('/communication/chat/heartbeat', [ChatController::class, 'heartbeat'])->name('chat.heartbeat');
    Route::get('/settings/notifications/send', [NotificationController::class, 'sendForm'])->name('notifications.send');
    Route::post('/settings/notifications/send', [NotificationController::class, 'send'])->name('notifications.send.save');
    Route::post('/settings/notifications/upload-image', [NotificationController::class, 'uploadImage'])->name('notifications.upload-image');
    Route::get('/settings/notifications', [NotificationController::class, 'manage'])->name('notifications.manage');
    Route::post('/settings/notifications/{notification}', [NotificationController::class, 'update'])->name('notifications.update');
    Route::delete('/settings/notifications/{notification}', [NotificationController::class, 'delete'])->name('notifications.delete');
    Route::get('/settings/departments', [DepartmentManagementController::class, 'index'])->name('departments.index');
    Route::get('/settings/departments/print', [DepartmentManagementController::class, 'print'])->name('departments.print');
    Route::get('/settings/departments/excel', [DepartmentManagementController::class, 'exportExcel'])->name('departments.excel');
    Route::post('/settings/departments', [DepartmentManagementController::class, 'save'])->name('departments.save');
    Route::delete('/settings/departments/{department}', [DepartmentManagementController::class, 'delete'])->name('departments.delete');
    Route::get('/settings/positions', [PositionManagementController::class, 'index'])->name('positions.index');
    Route::get('/settings/positions/print', [PositionManagementController::class, 'print'])->name('positions.print');
    Route::get('/settings/positions/excel', [PositionManagementController::class, 'exportExcel'])->name('positions.excel');
    Route::post('/settings/positions', [PositionManagementController::class, 'save'])->name('positions.save');
    Route::delete('/settings/positions/{position}', [PositionManagementController::class, 'delete'])->name('positions.delete');
    Route::get('/settings/roles', [RoleManagementController::class, 'index'])->name('roles.index');
    Route::get('/settings/roles/print', [RoleManagementController::class, 'print'])->name('roles.print');
    Route::get('/settings/roles/excel', [RoleManagementController::class, 'exportExcel'])->name('roles.excel');
    Route::post('/settings/roles', [RoleManagementController::class, 'save'])->name('roles.save');
    Route::delete('/settings/roles/{role}', [RoleManagementController::class, 'delete'])->name('roles.delete');
    Route::get('/settings/dashboard-templates', [DashboardTemplateController::class, 'index'])->name('dashboard-templates.index');
    Route::post('/settings/dashboard-templates', [DashboardTemplateController::class, 'save'])->name('dashboard-templates.save');
    Route::delete('/settings/dashboard-templates/{dashboardTemplate}', [DashboardTemplateController::class, 'delete'])->name('dashboard-templates.delete');
});

Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Dashboard Route
Route::post('/program-workspace/switch', [\App\Http\Controllers\ProgramWorkspaceController::class, 'switch'])->middleware('auth')->name('program-workspace.switch');
Route::get('/gep', [\App\Http\Controllers\ProgramWorkspaceController::class, 'gep'])->middleware('auth')->name('gep.dashboard');
Route::get('/gep/settings', [\App\Http\Controllers\GepSettingsController::class, 'index'])->middleware('auth')->name('gep.settings.index');
Route::get('/gep/settings/terms/data',[\App\Http\Controllers\GepTermController::class,'fetch'])->middleware('auth')->name('gep.terms.data');
Route::post('/gep/settings/terms',[\App\Http\Controllers\GepTermController::class,'save'])->middleware('auth')->name('gep.terms.create');
Route::put('/gep/settings/terms/{term}',[\App\Http\Controllers\GepTermController::class,'save'])->middleware('auth')->name('gep.terms.update');
Route::patch('/gep/settings/terms/{term}/status',[\App\Http\Controllers\GepTermController::class,'status'])->middleware('auth')->name('gep.terms.status');
Route::delete('/gep/settings/terms/{term}',[\App\Http\Controllers\GepTermController::class,'delete'])->middleware('auth')->name('gep.terms.delete');
Route::get('/gep/settings/classes/data',[\App\Http\Controllers\GepClassController::class,'fetch'])->middleware('auth')->name('gep.classes.data');
Route::post('/gep/settings/classes',[\App\Http\Controllers\GepClassController::class,'save'])->middleware('auth')->name('gep.classes.create');
Route::put('/gep/settings/classes/{class}',[\App\Http\Controllers\GepClassController::class,'save'])->middleware('auth')->name('gep.classes.update');
Route::patch('/gep/settings/classes/{class}/status',[\App\Http\Controllers\GepClassController::class,'status'])->middleware('auth')->name('gep.classes.status');
Route::delete('/gep/settings/classes/{class}',[\App\Http\Controllers\GepClassController::class,'delete'])->middleware('auth')->name('gep.classes.delete');
Route::get('/gep/settings/class-types/data',[\App\Http\Controllers\GepClassTypeController::class,'fetch'])->middleware('auth')->name('gep.class-types.data');
Route::post('/gep/settings/class-types',[\App\Http\Controllers\GepClassTypeController::class,'save'])->middleware('auth')->name('gep.class-types.create');
Route::put('/gep/settings/class-types/{classType}',[\App\Http\Controllers\GepClassTypeController::class,'save'])->middleware('auth')->name('gep.class-types.update');
Route::patch('/gep/settings/class-types/{classType}/status',[\App\Http\Controllers\GepClassTypeController::class,'status'])->middleware('auth')->name('gep.class-types.status');
Route::delete('/gep/settings/class-types/{classType}',[\App\Http\Controllers\GepClassTypeController::class,'delete'])->middleware('auth')->name('gep.class-types.delete');
Route::get('/gep/settings/groups/data',[\App\Http\Controllers\GepGroupController::class,'fetch'])->middleware('auth')->name('gep.groups.data');
Route::post('/gep/settings/groups',[\App\Http\Controllers\GepGroupController::class,'save'])->middleware('auth')->name('gep.groups.create');
Route::put('/gep/settings/groups/{group}',[\App\Http\Controllers\GepGroupController::class,'save'])->middleware('auth')->name('gep.groups.update');
Route::patch('/gep/settings/groups/{group}/status',[\App\Http\Controllers\GepGroupController::class,'status'])->middleware('auth')->name('gep.groups.status');
Route::delete('/gep/settings/groups/{group}',[\App\Http\Controllers\GepGroupController::class,'delete'])->middleware('auth')->name('gep.groups.delete');
Route::get('/gep/settings/levels/data',[\App\Http\Controllers\GepLevelController::class,'fetch'])->middleware('auth')->name('gep.levels.data');
Route::post('/gep/settings/levels',[\App\Http\Controllers\GepLevelController::class,'save'])->middleware('auth')->name('gep.levels.create');
Route::put('/gep/settings/levels/{level}',[\App\Http\Controllers\GepLevelController::class,'save'])->middleware('auth')->name('gep.levels.update');
Route::patch('/gep/settings/levels/{level}/status',[\App\Http\Controllers\GepLevelController::class,'status'])->middleware('auth')->name('gep.levels.status');
Route::delete('/gep/settings/levels/{level}',[\App\Http\Controllers\GepLevelController::class,'delete'])->middleware('auth')->name('gep.levels.delete');
Route::get('/gep/settings/academic-years/data', [\App\Http\Controllers\GepAcademicYearController::class,'fetch'])->middleware('auth')->name('gep.academic-years.data');
Route::post('/gep/settings/academic-years', [\App\Http\Controllers\GepAcademicYearController::class,'save'])->middleware('auth')->name('gep.academic-years.create');
Route::put('/gep/settings/academic-years/{year}', [\App\Http\Controllers\GepAcademicYearController::class,'save'])->middleware('auth')->name('gep.academic-years.update');
Route::patch('/gep/settings/academic-years/{year}/status', [\App\Http\Controllers\GepAcademicYearController::class,'status'])->middleware('auth')->name('gep.academic-years.status');
Route::delete('/gep/settings/academic-years/{year}', [\App\Http\Controllers\GepAcademicYearController::class,'delete'])->middleware('auth')->name('gep.academic-years.delete');
Route::get('/gep/settings/assign-terms/options',[\App\Http\Controllers\GepTermAssignmentController::class,'options'])->middleware('auth')->name('gep.assign-terms.options');
Route::get('/gep/settings/assign-terms/data',[\App\Http\Controllers\GepTermAssignmentController::class,'fetch'])->middleware('auth')->name('gep.assign-terms.data');
Route::post('/gep/settings/assign-terms',[\App\Http\Controllers\GepTermAssignmentController::class,'save'])->middleware('auth')->name('gep.assign-terms.create');
Route::put('/gep/settings/assign-terms/{assignment}',[\App\Http\Controllers\GepTermAssignmentController::class,'save'])->middleware('auth')->name('gep.assign-terms.update');
Route::post('/gep/settings/assign-terms/{assignment}/start',[\App\Http\Controllers\GepTermAssignmentController::class,'start'])->middleware('auth')->name('gep.assign-terms.start');
Route::post('/gep/settings/assign-terms/{assignment}/finish',[\App\Http\Controllers\GepTermAssignmentController::class,'finish'])->middleware('auth')->name('gep.assign-terms.finish');
Route::delete('/gep/settings/assign-terms/{assignment}',[\App\Http\Controllers\GepTermAssignmentController::class,'delete'])->middleware('auth')->name('gep.assign-terms.delete');
Route::get('/gep/students',[\App\Http\Controllers\GepStudentController::class,'index'])->middleware('auth')->name('gep.students.index');
Route::post('/gep/students/promotion',[\App\Http\Controllers\GepPromotionController::class,'store'])->middleware('auth')->name('gep.promotions.store');
Route::get('/gep/students/import-export/{type}/{format}',[\App\Http\Controllers\GepDataTransferController::class,'download'])->middleware('auth')->name('gep.transfer.download');
Route::post('/gep/students/import-export/{type}',[\App\Http\Controllers\GepDataTransferController::class,'upload'])->middleware('auth')->name('gep.transfer.upload');
Route::prefix('gep/students/enrollment')->middleware('auth')->group(function(){
    Route::get('/{enrollment}/student-profile',[\App\Http\Controllers\GepEnrollmentController::class,'studentProfile'])->whereNumber('enrollment')->name('gep.enrollments.student-profile');
    Route::get('/{enrollment}/photo/download',[\App\Http\Controllers\GepEnrollmentController::class,'downloadPhoto'])->whereNumber('enrollment')->name('gep.enrollments.photo.download');
    Route::get('/{enrollment}/enrollments',[\App\Http\Controllers\GepEnrollmentController::class,'studentEnrollments'])->whereNumber('enrollment')->name('gep.enrollments.student-enrollments');
    Route::get('/profile',[\App\Http\Controllers\GepEnrollmentController::class,'profile'])->name('gep.enrollments.profile');
    Route::get('/locations',[\App\Http\Controllers\GepEnrollmentController::class,'locations'])->name('gep.enrollments.locations');
    Route::post('/photo/size',[\App\Http\Controllers\GepEnrollmentController::class,'photoSize'])->middleware('throttle:60,1')->name('gep.enrollments.photo.size');
    Route::post('/photo/background',[\App\Http\Controllers\GepEnrollmentController::class,'photoBackground'])->middleware('throttle:12,1')->name('gep.enrollments.photo.background');
    Route::get('/data',[\App\Http\Controllers\GepEnrollmentController::class,'fetch'])->name('gep.enrollments.data');
    Route::get('/students',[\App\Http\Controllers\GepEnrollmentController::class,'students'])->name('gep.enrollments.students');
    Route::post('/',[\App\Http\Controllers\GepEnrollmentController::class,'save'])->name('gep.enrollments.store');
    Route::put('/{enrollment}',[\App\Http\Controllers\GepEnrollmentController::class,'save'])->name('gep.enrollments.update');
    Route::patch('/{enrollment}/payment',[\App\Http\Controllers\GepEnrollmentController::class,'updatePayment'])->whereNumber('enrollment')->name('gep.enrollments.payment');
    Route::delete('/{enrollment}',[\App\Http\Controllers\GepEnrollmentController::class,'delete'])->name('gep.enrollments.delete');
    Route::get('/{enrollment}/history',[\App\Http\Controllers\GepEnrollmentController::class,'history'])->name('gep.enrollments.history');
});
Route::get('/gep/{academicMenu}',[\App\Http\Controllers\GepAcademicController::class,'index'])->where('academicMenu','attendance|grading|student-schedule')->middleware('auth')->name('gep.academic.index');
Route::middleware('auth')->prefix('gep/attendance')->name('gep.attendance.')->controller(\App\Http\Controllers\GepAttendanceController::class)->group(function(){
    Route::get('/enrollments/{enrollment}/photo/download','downloadPhoto')->whereNumber('enrollment')->name('photo.download');
    Route::post('/marks','save')->name('save');
    Route::post('/present','present')->name('present');
    Route::post('/leaves','leave')->name('leave');
    Route::post('/leaves/{leave}/cancel','cancelLeave')->whereNumber('leave')->name('leave.cancel');
    Route::delete('/marks/{attendance}','delete')->whereNumber('attendance')->name('delete');
    Route::get('/marks/{attendance}/history','history')->whereNumber('attendance')->name('history');
    Route::post('/calendar','calendar')->name('calendar');
    Route::get('/export','export')->name('export');
    Route::get('/reports/{report}/{format}',[\App\Http\Controllers\GepAttendanceReportController::class,'download'])->where('report','detail|statistics')->where('format','print|xlsx|pdf')->name('reports.download');
});
Route::get('/gep/reports',[\App\Http\Controllers\GepReportController::class,'index'])->middleware('auth')->name('gep.reports.index');
Route::get('/gep/reports/customize-student-list/export/xlsx',[\App\Http\Controllers\GepCustomStudentListController::class,'download'])->middleware('auth')->name('gep.reports.customize-student-list.download');
Route::post('/gep/reports/customize-student-list/preference',[\App\Http\Controllers\GepCustomStudentListController::class,'savePreference'])->middleware('auth')->name('gep.reports.customize-student-list.preference');
Route::post('/gep/reports/graduated-certificates/settings',[\App\Http\Controllers\GepCertificateReportController::class,'save'])->middleware('auth')->name('gep.reports.certificates.save');
Route::post('/gep/reports/graduated-certificates/template',[\App\Http\Controllers\GepCertificateReportController::class,'saveTemplate'])->middleware('auth')->name('gep.reports.certificates.template');
Route::get('/gep/reports/graduated-certificates/export/{format}',[\App\Http\Controllers\GepCertificateReportController::class,'download'])->where('format','print|pdf')->middleware('auth')->name('gep.reports.certificates.download');
Route::get('/gep/reports/student-photos/export/{format}',[\App\Http\Controllers\GepStudentPhotoReportController::class,'download'])->where('format','print|pdf')->middleware('auth')->name('gep.reports.student-photos.download');
Route::get('/gep/reports/student-statistics/export/{format}',[\App\Http\Controllers\GepStudentStatisticsSummaryController::class,'download'])->where('format','print|pdf|xlsx')->middleware('auth')->name('gep.reports.student-statistics.download');
Route::get('/gep/reports/student-statistics-detail/export/{format}',[\App\Http\Controllers\GepStudentStatisticsDetailController::class,'download'])->where('format','print|pdf|xlsx|xlsx-cen|xlsx-campus')->middleware('auth')->name('gep.reports.student-statistics-detail.download');
Route::post('/gep/reports/signatories/save',[\App\Http\Controllers\GepReportSignatoryController::class,'save'])->middleware('auth')->name('gep.report-signatories.save');
Route::get('/gep/reports/{reportSection}',[\App\Http\Controllers\GepReportController::class,'index'])->where('reportSection','student-list|student-contact-list|attendance-list|withdrawn-students|graduated-certificates|student-statistics-detail|student-statistics|student-photos|customize-student-list|assign-signatories')->middleware('auth')->name('gep.reports.section');
Route::get('/gep/reports/attendance-list/export/{format}',[\App\Http\Controllers\GepAttendanceListReportController::class,'download'])->where('format','print|xlsx|pdf')->middleware('auth')->name('gep.reports.attendance-list.download');
Route::get('/gep/reports/student-list/export/{format}',[\App\Http\Controllers\GepStudentListReportController::class,'download'])->where('format','print|xlsx|pdf')->middleware('auth')->name('gep.reports.student-list.download');
Route::get('/gep/reports/withdrawn-students/export/{format}',[\App\Http\Controllers\GepWithdrawalReportController::class,'download'])->where('format','print|xlsx|pdf')->middleware('auth')->name('gep.reports.withdrawn-students.download');
Route::get('/gep/reports/student-contact-list/export/{format}',[\App\Http\Controllers\GepStudentContactListReportController::class,'download'])->where('format','print|xlsx|pdf')->middleware('auth')->name('gep.reports.student-contact-list.download');
Route::post('/gep/students/withdrawal',[\App\Http\Controllers\GepWithdrawalController::class,'store'])->middleware('auth')->name('gep.withdrawals.store');
Route::post('/gep/students/withdrawal/{withdrawal}/review',[\App\Http\Controllers\GepWithdrawalController::class,'review'])->whereNumber('withdrawal')->middleware('auth')->name('gep.withdrawals.review');
Route::post('/gep/students/withdrawal-details/{source}/{record}',[\App\Http\Controllers\GepWithdrawalDetailsController::class,'save'])->where('source','history|enrollment')->whereNumber('record')->middleware('auth')->name('gep.withdrawals.details.save');
Route::post('/gep/students/transfer',[\App\Http\Controllers\GepStudentTransferController::class,'store'])->middleware('auth')->name('gep.student-transfers.store');
Route::get('/gep/students/{studentSection}',[\App\Http\Controllers\GepStudentController::class,'index'])->where('studentSection','enrollment|promotion|graduation|transfer|withdrawal|reentry|id-card|import-export|help-guide')->middleware('auth')->name('gep.students.section');
Route::get('/gep/settings/{section}', [\App\Http\Controllers\GepSettingsController::class, 'index'])->where('section','academic-years|terms|assign-terms|levels|classes|class-types|groups')->middleware('auth')->name('gep.settings.section');
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::post('/dashboard/theme', [DashboardController::class, 'saveTheme'])->middleware('auth')->name('dashboard.theme.save');
Route::get('/dashboard/customize', [DashboardController::class, 'customize'])->name('dashboard.customize');
Route::post('/dashboard/customize', [DashboardController::class, 'saveCustomization'])->name('dashboard.customize.save');
Route::delete('/dashboard/customize', [DashboardController::class, 'resetCustomization'])->name('dashboard.customize.reset');

Route::middleware(['auth', 'active.user'])->group(function () {
    Route::prefix('students/skipping-grade/document-archive')->name('student-skipping-grade.archive.')
        ->controller(\App\Http\Controllers\SkippingGradeDocumentArchiveController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'create')->name('create');
            Route::get('/{archive}', 'show')->whereNumber('archive')->name('show');
            Route::post('/{archive}/verify', 'verify')->whereNumber('archive')->name('verify');
            Route::post('/{archive}/delete', 'delete')->whereNumber('archive')->name('delete');
            Route::get('/{archive}/parts/{part}', 'download')->whereNumber(['archive','part'])->name('download');
            Route::post('/{archive}/parts/{part}/restore', 'restore')->whereNumber(['archive','part'])->name('restore');
        });
    Route::prefix('students/skipping-grade')->name('student-skipping-grade.')->controller(\App\Http\Controllers\StudentSkippingGradeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/history.csv', 'historyCsv')->name('history.csv');
        Route::get('/import-export', 'importExport')->name('import-export');
        Route::post('/history.csv', 'importHistoryCsv')->name('history.import');
        Route::get('/my-approvals', 'myApprovals')->name('my-approvals');
        Route::get('/approval-flow', 'approvalFlow')->name('approval-flow');
        Route::post('/approval-flow', 'saveApprovalFlow')->name('approval-flow.save');
        Route::get('/print-report', 'printReport')->name('report.print');
        Route::get('/print-statistics', 'printStatistics')->name('statistics.print');
        Route::get('/reports/{kind}/export/{format}', 'exportReport')->where('kind', 'list|statistics')->where('format', 'pdf|xlsx')->name('report.export');
        Route::get('/campus-settings', 'campusSettings')->name('campus-settings');
        Route::post('/campus-settings', 'saveCampusSettings')->name('campus-settings.save');
        Route::get('/settings', 'settings')->name('settings');
        Route::post('/settings', 'saveSettings')->name('settings.save');
        Route::get('/templates/{form}', 'templateEditor')->name('template');
        Route::get('/templates/{form}/preview', 'templatePreview')->name('template.preview');
        Route::post('/templates/{form}', 'saveTemplate')->name('template.save');
        Route::get('/students', 'students')->name('students');
        Route::get('/source-classes', 'sourceClasses')->name('source-classes');
        Route::get('/enrollment/{enrollment}', 'enrollment')->name('enrollment');
        Route::get('/classes', 'targetClasses')->name('classes');
        Route::post('/', 'store')->name('store');
        Route::get('/{skipping}/edit', 'edit')->name('edit');
        Route::post('/{skipping}/update', 'update')->name('update');
        Route::delete('/{skipping}', 'destroy')->name('destroy');
        Route::post('/{skipping}/submit', 'submit')->name('submit');
        Route::post('/{skipping}/approve', 'approve')->name('approve');
        Route::post('/{skipping}/approval-flow', 'updateDraftFlow')->name('flow.update');
        Route::post('/{skipping}/approval-number', 'updateApprovalNumber')->name('approval-number.update');
        Route::post('/{skipping}/reject', 'reject')->name('reject');
        Route::post('/{skipping}/review', 'review')->name('review');
        Route::post('/{skipping}/reviewers/{step}/reassign', 'reassignReviewer')->whereNumber('step')->name('reviewer.reassign');
        Route::post('/{skipping}/attachments', 'uploadAttachments')->name('attachments.upload');
        Route::get('/{skipping}/attachments/{index}', 'attachment')->whereNumber('index')->name('attachment');
        Route::get('/{skipping}/signed-request', 'signedRequest')->name('signed-request');
        Route::get('/{skipping}/share/approval', 'shareApproval')->name('share-approval');
        Route::get('/{skipping}/print/{form}', 'printForm')->name('print');
        Route::get('/{skipping}', 'show')->name('show');
    });
    Route::prefix('students/western-scholarship')->name('western-scholarship.')->controller(\App\Http\Controllers\ScholarshipController::class)->group(function () {
        Route::prefix('answer-sheets')->name('answer-sheets.')->controller(\App\Http\Controllers\ScholarshipAnswerSheetController::class)->group(function(){
            Route::post('/exams/{exam}/papers','paper')->name('paper');
            Route::post('/papers/{paper}/key','key')->name('key');
            Route::post('/papers/{paper}/update','update')->name('update');
            Route::post('/papers/{paper}/delete','delete')->name('delete');
            Route::post('/papers/{paper}/approve','approve')->name('approve');
            Route::post('/papers/{paper}/link','link')->name('link');
            Route::post('/papers/{paper}/unlink','unlink')->name('unlink');
            Route::get('/papers/{paper}/clear-scans-preview','clearScansPreview')->name('clear-scans-preview');
            Route::post('/papers/{paper}/clear-scans','clearScans')->name('clear-scans');
            Route::get('/papers/{paper}/accept-all-preview','acceptAllPreview')->name('accept-all-preview');
            Route::post('/papers/{paper}/accept-all','acceptAll')->name('accept-all');
            Route::post('/papers/{paper}/teacher-key','teacherKeyIssue')->name('teacher-key-issue');
            Route::post('/papers/{paper}/teacher-key-scan','teacherKeyScan')->name('teacher-key-scan');
            Route::get('/teacher-key-print/{token}','teacherKeyPrint')->where('token','[a-f0-9]{32}')->name('teacher-key-print');
            Route::post('/papers/{paper}/issue','issue')->name('issue');
            Route::get('/print/{token}','print')->where('token','[a-f0-9]{32}')->name('print');
            Route::post('/exams/{exam}/scans','scan')->name('scan');
            Route::get('/scans/{scan}','details')->name('details');
            Route::get('/scans/{scan}/marked','marked')->name('marked');
            Route::get('/scans/{scan}/marked-image','markedImage')->name('marked-image');
            Route::get('/scans/{scan}/image','image')->name('image');
            Route::post('/scans/{scan}/verify','verify')->name('verify');
            Route::post('/scans/{scan}/recheck','recheck')->name('recheck');
        });
        Route::get('/', 'index')->name('index');
        Route::get('/exams/{exam}/scholarship-results/{format}','publishedResultReport')->where('format','print|xlsx|pdf')->name('published-results.report');
        Route::prefix('certificates')->name('certificates.')->controller(\App\Http\Controllers\ScholarshipCertificateController::class)->group(function(){
            Route::post('/{year}/settings','settings')->name('settings');
            Route::post('/{year}/layout','layout')->name('layout');
            Route::post('/{year}/image','image')->name('image');
            Route::get('/{year}/plan','plan')->name('plan');
            Route::post('/{year}/assign','assign')->name('assign');
            Route::post('/cancel/{certificate}','cancel')->name('cancel');
            Route::get('/{year}/report','report')->name('report');
            Route::post('/{year}/report','report');
        });
        Route::get('/students', 'students')->name('students');
        Route::get('/rank-filters', 'rankFilters')->name('rank-filters');
        Route::get('/exam-center-campuses', 'examCenterCampuses')->name('exam-center-campuses');
        Route::get('/transfer/sample', [\App\Http\Controllers\ScholarshipTransferController::class,'sample'])->name('transfer.sample');
        Route::get('/transfer/{exam}/export', [\App\Http\Controllers\ScholarshipTransferController::class,'export'])->name('transfer.export');
        Route::post('/transfer/preview', [\App\Http\Controllers\ScholarshipTransferController::class,'preview'])->name('transfer.preview');
        Route::post('/transfer/import', [\App\Http\Controllers\ScholarshipTransferController::class,'import'])->name('transfer.import');
        Route::get('/ranks/print-settings','rankPrintSettings')->name('ranks.print-settings');
        Route::post('/ranks/print-settings','saveRankPrintSettings')->name('ranks.print-settings.save');
        Route::get('/seats/print-settings','seatPrintSettings')->name('seats.print-settings');
        Route::post('/seats/print-settings','saveSeatPrintSettings')->name('seats.print-settings.save');
        Route::get('/results/print-settings','resultPrintSettings')->name('results.print-settings');
        Route::post('/results/print-settings','saveResultPrintSettings')->name('results.print-settings.save');
        Route::get('/exams/{exam}/result-reports/{format}','resultReport')->where('format','print|xlsx|pdf')->name('results.report');
        Route::post('/exams/{exam}/center-locations','saveCenterLocations')->name('exams.center-locations');
        Route::post('/exams/{exam}/subject-order','saveSubjectOrder')->name('exams.subject-order');
        Route::get('/ranks/report/{format}', 'rankReport')->where('format','print|xlsx|pdf')->name('ranks.report');
        Route::post('/ranks', 'saveRank')->name('ranks.save');
        Route::post('/ranks/{rank}/remove', 'removeRank')->name('ranks.remove');
        Route::post('/exams', 'saveExam')->name('exams.save');
        Route::post('/exams/{exam}/examination-type','saveExaminationType')->name('exams.examination-type');
        Route::post('/exams/{exam}/seats/confirm', 'lockPlan')->name('seats.confirm');
        Route::post('/exams/{exam}/seats/reopen', 'reopenPlan')->name('seats.reopen');
        Route::get('/exams/{exam}/reseating-reset/preview','reseatingPreview')->name('seats.reset-preview');
        Route::post('/exams/{exam}/reseating-reset','reseatingReset')->name('seats.reset');
        Route::get('/exams/{exam}/seat-reports/{document}/{format}', 'seatReport')->where('document','candidates|attendance|attendance-cover|envelope-cover|seat-labels|room-plan')->where('format','print|xlsx|pdf')->name('seats.report');
        Route::post('/exams/{exam}/scores', 'saveScoreDrafts')->name('scores.save-drafts');
        Route::get('/exams/{exam}/score-list/{format}', 'scoreReport')->where('format','print|xlsx|pdf')->name('scores.report');
        Route::post('/exams/{exam}/scores/review', 'reviewScores')->name('scores.review-all');
        Route::post('/exams/{exam}/scores/{candidate}', 'saveScores')->name('scores.save');
        Route::post('/exams/{exam}/scores/{candidate}/review', 'review')->name('scores.review');
        Route::post('/exams/{exam}/publish', 'publish')->name('results.publish');
        Route::post('/exams/{exam}/awards/{grade}', 'saveAwards')->whereNumber('grade')->name('awards.save');
        Route::post('/exams/{exam}/results/reopen', 'reopenResults')->name('results.reopen');
        Route::post('/exams/{exam}/committee', 'addCommittee')->name('committee.add');
        Route::post('/exams/{exam}/committee/{member}/remove', 'removeCommittee')->name('committee.remove');
        Route::prefix('exams/{exam}/invigilators')->name('invigilators.')->controller(\App\Http\Controllers\ScholarshipInvigilatorController::class)->group(function(){
            Route::get('/download','download')->name('download');
            Route::post('/preview','preview')->name('preview');
            Route::post('/import','import')->name('import');
            Route::post('/sessions','sessions')->name('sessions');
            Route::post('/session-links','link')->name('link');
            Route::post('/session-links/{link}/remove','unlink')->name('unlink');
            Route::post('/assign','assign')->name('assign');
            Route::post('/duties/{duty}/remove','unassign')->name('unassign');
            Route::post('/','store')->name('store');
            Route::post('/{person}/update','update')->name('update');
            Route::post('/{person}/remove','remove')->name('remove');
        });
        Route::get('/exams/{exam}/reports/{kind}/{format}', 'report')->where('kind','seats|results')->where('format','print|xlsx|csv')->name('report');
    });
    Route::get('/students/id-card-qr', [StudentIdCardQrController::class, 'index'])->name('student-id-card-qr.index');
    Route::post('/students/id-card-qr/template', [StudentIdCardQrController::class, 'saveTemplate'])->name('student-id-card-qr.template');
    Route::post('/students/id-card-qr/generate', [StudentIdCardQrController::class, 'generateQr'])->name('student-id-card-qr.generate');
    Route::get('/students/id-card-qr/print', [StudentIdCardQrController::class, 'printCards'])->name('student-id-card-qr.print');
    Route::get('/students/id-card-qr/{student}/qr.svg', [StudentIdCardQrController::class, 'qr'])->name('student-id-card-qr.qr');

    Route::prefix('attendance')->name('attendance.')->middleware('permission:attendance.view')->controller(\App\Http\Controllers\AttendanceController::class)->group(function(){
        Route::controller(\App\Http\Controllers\AttendanceTransferController::class)->prefix('import-export')->name('transfer.')->group(function(){
            Route::get('/','index')->name('index');
            Route::get('/template','template')->name('template');
            Route::post('/preview','preview')->name('preview');
            Route::get('/history','history')->name('history');
            Route::get('/export','export')->name('export');
            Route::get('/{batch}','inspect')->whereUuid('batch')->name('inspect');
            Route::post('/{batch}/confirm','confirm')->whereUuid('batch')->name('confirm');
            Route::get('/{batch}/review','review')->whereUuid('batch')->name('review');
        });
        Route::match(['GET','POST'],'/calendar',[\App\Http\Controllers\AttendanceLeaveController::class,'calendar'])->name('calendar');
        Route::get('/leaves',[\App\Http\Controllers\AttendanceLeaveController::class,'listing'])->name('leaves');
        Route::post('/leaves',[\App\Http\Controllers\AttendanceLeaveController::class,'create'])->name('leaves.create');
        Route::post('/leaves/{leave}/cancel',[\App\Http\Controllers\AttendanceLeaveController::class,'cancel'])->whereNumber('leave')->name('leaves.cancel');
        Route::post('/leaves/{leave}/shorten',[\App\Http\Controllers\AttendanceLeaveController::class,'shorten'])->whereNumber('leave')->name('leaves.shorten');
        Route::get('/leaves/{leave}/attachment',[\App\Http\Controllers\AttendanceLeaveController::class,'attachment'])->whereNumber('leave')->name('leaves.attachment');
        Route::get('/daily',[\App\Http\Controllers\DailyAttendanceController::class,'show'])->name('daily.show');
        Route::post('/daily',[\App\Http\Controllers\DailyAttendanceController::class,'save'])->name('daily.save');
        Route::delete('/daily',[\App\Http\Controllers\DailyAttendanceController::class,'delete'])->name('daily.delete');
        Route::get('/','index')->name('index');
        Route::get('/admin-daily-attendance','index')->defaults('workspace','daily')->name('admin-daily');
        Route::get('/settings','index')->defaults('workspace','settings')->name('settings');
        Route::get('/reports','index')->defaults('workspace','reports')->name('reports');
        Route::get('/reports/options',[\App\Http\Controllers\AttendanceReportController::class,'options'])->name('reports.options');
        Route::get('/reports/details',[\App\Http\Controllers\AttendanceReportController::class,'details'])->name('reports.details');
        Route::get('/reports/statistics',[\App\Http\Controllers\AttendanceReportController::class,'statistics'])->name('reports.statistics');
        Route::get('/reports/statistics/export/{format}',[\App\Http\Controllers\AttendanceReportController::class,'statisticsExport'])->where('format','print|xlsx|pdf')->name('reports.statistics.export');
        Route::get('/reports/export/{format}',[\App\Http\Controllers\AttendanceReportController::class,'export'])->where('format','print|xlsx|pdf')->name('reports.export');
        Route::get('/reports/years',[\App\Http\Controllers\AttendanceReportController::class,'years'])->name('reports.years');
        Route::get('/meta','meta')->name('meta');
        Route::get('/sessions','list')->name('sessions');
        Route::get('/assignments','assignmentList')->name('assignments');
        Route::get('/history','history')->name('history');
        Route::get('/sessions/{assignment}','show')->whereNumber('assignment')->name('show');
        Route::post('/sessions/{assignment}','save')->whereNumber('assignment')->name('save');
        Route::post('/sessions/{assignment}/reopen','reopen')->whereNumber('assignment')->name('reopen');
    });

    Route::prefix('schedules')->name('schedules.')->middleware('permission:schedules.view')->controller(\App\Http\Controllers\TeachingScheduleController::class)->group(function(){
        Route::get('/session-setup',[\App\Http\Controllers\SchedulePeriodController::class,'index'])->name('session-setup');
        Route::get('/periods',[\App\Http\Controllers\SchedulePeriodController::class,'listing'])->name('periods');
        Route::post('/periods',[\App\Http\Controllers\SchedulePeriodController::class,'save'])->name('periods.save');
        Route::get('/','index')->name('index');
        Route::get('/meta','meta')->name('meta');
        Route::get('/sessions','listing')->name('sessions');
        Route::post('/sessions','save')->name('save');
        Route::post('/sessions/{schedule}/publish','publish')->whereNumber('schedule')->name('publish');
    });

    Route::view('/grading-system', 'academic-module-placeholder', [
        'title' => 'Grading System',
        'pretitle' => 'Student Grading',
        'icon' => 'ti-report',
        'description' => 'Use this module for teachers to enter student scores and grading records.',
    ])->middleware('permission:grading-system.view')->name('grading-system.index');

    Route::prefix('g9-national-exams')->name('g9-national-exams.')->group(function () {
        Route::get('/scoring',[\App\Http\Controllers\G9ScoringController::class,'index'])->name('scoring');
        Route::get('/scoring/options',[\App\Http\Controllers\G9ScoringController::class,'options'])->name('scoring.options');
        Route::get('/scoring/list',[\App\Http\Controllers\G9ScoringController::class,'listing'])->name('scoring.list');
        Route::get('/scoring/reports/verify/{format}',[\App\Http\Controllers\G9ScoringController::class,'report'])->where('format','print|pdf')->name('scoring.report');
        Route::get('/scoring/reports/scores/{format}',[\App\Http\Controllers\G9ScoringController::class,'collectionReport'])->where('format','print|pdf')->name('scoring.report-scores');
        Route::post('/scoring/{candidate}',[\App\Http\Controllers\G9ScoringController::class,'save'])->whereNumber('candidate')->name('scoring.save');
        Route::post('/scoring/{candidate}/attendance',[\App\Http\Controllers\G9ScoringController::class,'attendance'])->whereNumber('candidate')->name('scoring.attendance');
        Route::get('/eoy-average',[\App\Http\Controllers\G9EoyAverageController::class,'index'])->name('eoy-average');
        Route::get('/eoy-average/options',[\App\Http\Controllers\G9EoyAverageController::class,'options'])->name('eoy-average.options');
        Route::get('/eoy-average/list',[\App\Http\Controllers\G9EoyAverageController::class,'listing'])->name('eoy-average.list');
        Route::get('/eoy-average/reports/{type}/{format}',[\App\Http\Controllers\G9EoyAverageController::class,'report'])->where('type','cover|card')->where('format','print|pdf')->name('eoy-average.report');
        Route::post('/eoy-average/{candidate}',[\App\Http\Controllers\G9EoyAverageController::class,'save'])->whereNumber('candidate')->name('eoy-average.save');
        Route::get('/',function(\Illuminate\Http\Request $request){
            foreach(\App\Support\G9NationalExamPermissions::PATHS as $section=>$path)if(\App\Support\G9NationalExamPermissions::allows($request->user(),$section))return redirect()->route('g9-national-exams.'.$path);
            abort(403);
        })->name('index');
        Route::get('/bulk-photos',[\App\Http\Controllers\G9BulkPhotoController::class,'index'])->name('bulk-photos');
        Route::post('/bulk-photos/preview',[\App\Http\Controllers\G9BulkPhotoController::class,'preview'])->name('bulk-photos.preview');
        Route::post('/bulk-photos/confirm',[\App\Http\Controllers\G9BulkPhotoController::class,'confirm'])->name('bulk-photos.confirm');
        Route::get('/settings',[\App\Http\Controllers\G9ExamSettingController::class,'index'])->name('settings');
        Route::get('/settings/eoy-campus',[\App\Http\Controllers\G9EoySettingController::class,'show'])->name('settings.eoy-campus');
        Route::get('/settings/eoy-campus/list',[\App\Http\Controllers\G9EoySettingController::class,'listing'])->name('settings.eoy-campus.list');
        Route::post('/settings/eoy-campus',[\App\Http\Controllers\G9EoySettingController::class,'save'])->name('settings.eoy-campus.save');
        Route::delete('/settings/eoy-campus',[\App\Http\Controllers\G9EoySettingController::class,'destroy'])->name('settings.eoy-campus.destroy');
        Route::get('/settings/dates',[\App\Http\Controllers\G9ExamSettingController::class,'show'])->name('settings.dates');
        Route::get('/settings/center',[\App\Http\Controllers\G9ExamSettingController::class,'showCenter'])->name('settings.center');
        Route::post('/settings/center',[\App\Http\Controllers\G9ExamSettingController::class,'saveCenter'])->name('settings.center.save');
        Route::post('/settings/dates',[\App\Http\Controllers\G9ExamSettingController::class,'save'])->name('settings.save');
        Route::get('/imports-exports',[\App\Http\Controllers\G9ExamImportController::class,'index'])->name('imports-exports');
        Route::get('/imports-exports/download/{kind}',[\App\Http\Controllers\G9ExamImportController::class,'download'])->where('kind','template|all')->name('imports-exports.download');
        Route::post('/imports-exports/preview',[\App\Http\Controllers\G9ExamImportController::class,'preview'])->name('imports-exports.preview');
        Route::post('/imports-exports/confirm',[\App\Http\Controllers\G9ExamImportController::class,'confirm'])->name('imports-exports.confirm');
        Route::get('/imports-exports/history',[\App\Http\Controllers\G9ExamImportController::class,'history'])->name('imports-exports.history');
        Route::get('/candidates',[\App\Http\Controllers\G9NationalExamController::class,'index'])->name('candidates');
        Route::get('/exam-language',[\App\Http\Controllers\G9ExamLanguageController::class,'index'])->name('exam-language');
        Route::get('/exam-language/print',[\App\Http\Controllers\G9ExamLanguageController::class,'print'])->name('exam-language.print');
        Route::get('/exam-language/blank-contract/{language}',[\App\Http\Controllers\G9ExamLanguageController::class,'blankContract'])->where('language','khmer|english')->name('exam-language.blank-contract');
        Route::get('/exam-language/reports/{type}/{format}',[\App\Http\Controllers\G9ExamLanguageController::class,'report'])->where('type','list|campus|all|moeys|moeys-list|moeys-statistics')->where('format','print|excel|pdf')->name('exam-language.report');
        Route::post('/exam-language/{enrollment}',[\App\Http\Controllers\G9ExamLanguageController::class,'save'])->whereNumber('enrollment')->name('exam-language.save');
        Route::get('/candidates/list',[\App\Http\Controllers\G9NationalExamController::class,'listing'])->name('candidates.list');
        Route::get('/candidates/options',[\App\Http\Controllers\G9NationalExamController::class,'options'])->name('candidates.options');
        Route::get('/candidates/student-links',[\App\Http\Controllers\G9NationalExamController::class,'studentLinks'])->name('candidates.student-links');
        Route::get('/candidates/reports/{type}/{format}',[\App\Http\Controllers\G9NationalExamController::class,'report'])->where('type','candidates|cover|attendance-1|attendance-2|profile-cover|profile|seat-stickers|room-seat-plan')->where('format','print|excel|pdf')->name('candidates.report');
        Route::get('/candidates/{candidate}',[\App\Http\Controllers\G9NationalExamController::class,'show'])->whereNumber('candidate')->name('candidates.show');
        Route::post('/candidates',[\App\Http\Controllers\G9NationalExamController::class,'save'])->name('candidates.store');
        Route::post('/candidates/{candidate}',[\App\Http\Controllers\G9NationalExamController::class,'save'])->whereNumber('candidate')->name('candidates.update');
        Route::get('/results',[\App\Http\Controllers\G9ExamResultController::class,'index'])->name('results');
        Route::get('/results/options',[\App\Http\Controllers\G9ExamResultController::class,'options'])->name('results.options');
        Route::get('/results/data',[\App\Http\Controllers\G9ExamResultController::class,'data'])->name('results.data');
        Route::get('/results/reports/{type}/{format}',[\App\Http\Controllers\G9ExamResultController::class,'report'])->where('type','list|room|subject|doeys|branch|wis')->where('format','print|excel|pdf')->name('results.report');
        Route::get('/certificates',[\App\Http\Controllers\G9CertificateTrackingController::class,'index'])->name('certificates');
        Route::get('/certificates/{candidate}/print',[\App\Http\Controllers\G9CertificateTrackingController::class,'print'])->whereNumber('candidate')->name('certificates.print');
        Route::get('/certificates/print',[\App\Http\Controllers\G9CertificateTrackingController::class,'printFiltered'])->name('certificates.print-filtered');
        Route::get('/certificates/options',[\App\Http\Controllers\G9CertificateTrackingController::class,'options'])->name('certificates.options');
        Route::get('/certificates/data',[\App\Http\Controllers\G9CertificateTrackingController::class,'data'])->name('certificates.data');
        Route::get('/certificates/numbers/settings',[\App\Http\Controllers\G9CertificateNumberController::class,'settings'])->name('certificates.numbers.settings');
        Route::post('/certificates/numbers/settings',[\App\Http\Controllers\G9CertificateNumberController::class,'save'])->name('certificates.numbers.settings.save');
        Route::post('/certificates/numbers/preview',[\App\Http\Controllers\G9CertificateNumberController::class,'preview'])->name('certificates.numbers.preview');
        Route::post('/certificates/numbers/generate',[\App\Http\Controllers\G9CertificateNumberController::class,'generate'])->name('certificates.numbers.generate');
        Route::get('/certificates/files/{file}',[\App\Http\Controllers\G9CertificateTrackingController::class,'file'])->whereNumber('file')->name('certificates.file');
        Route::get('/certificates/{candidate}',[\App\Http\Controllers\G9CertificateTrackingController::class,'show'])->whereNumber('candidate')->name('certificates.show');
        Route::post('/certificates/{candidate}',[\App\Http\Controllers\G9CertificateTrackingController::class,'save'])->whereNumber('candidate')->name('certificates.save');
    });

    Route::get('/exam-language-signoffs/{module}',[\App\Http\Controllers\ExamLanguageSignoffController::class,'edit'])->name('exam-language-signoff.edit');
    Route::post('/exam-language-signoffs/{module}',[\App\Http\Controllers\ExamLanguageSignoffController::class,'save'])->name('exam-language-signoff.save');
    Route::prefix('g12-national-exams')->name('g12-national-exams.')->controller(\App\Http\Controllers\G12NationalExamController::class)->group(function(){
        Route::post('/graph/pdf',[\App\Http\Controllers\G12GraphExportController::class,'pdf'])->name('graph.pdf');
        Route::get('/grade-a-certificate/editor',[\App\Http\Controllers\G12GradeACertificateController::class,'show'])->name('grade-a-certificate.editor');
        Route::post('/grade-a-certificate/settings',[\App\Http\Controllers\G12GradeACertificateController::class,'save'])->name('grade-a-certificate.save');
        Route::post('/grade-a-certificate/assign-numbers',[\App\Http\Controllers\G12GradeACertificateController::class,'assignNumbers'])->name('grade-a-certificate.assign-numbers');
        Route::post('/grade-a-certificate/pdf',[\App\Http\Controllers\G12GradeACertificateController::class,'pdf'])->name('grade-a-certificate.pdf');
        Route::get('/exam-language',[\App\Http\Controllers\G12ExamLanguageController::class,'index'])->defaults('section','exam-language')->name('exam-language');
        Route::get('/exam-date-settings',[\App\Http\Controllers\G12ExamDateSettingsController::class,'edit'])->name('exam-date-settings');
        Route::post('/exam-date-settings',[\App\Http\Controllers\G12ExamDateSettingsController::class,'save'])->name('exam-date-settings.save');
        Route::get('/exam-language/print-survey',[\App\Http\Controllers\G12ExamLanguageController::class,'printSurvey'])->name('exam-language.print-survey');
        Route::get('/exam-language/blank-contract/{language}',[\App\Http\Controllers\G12ExamLanguageController::class,'blankContract'])->where('language','khmer|english')->name('exam-language.blank-contract');
        Route::get('/exam-language/reports/{type}/{format}',[\App\Http\Controllers\G12ExamLanguageController::class,'report'])->where('type','campus|all|list|moeys|moeys-combined|moeys-list|moeys-statistics|moeys-repeaters|moeys-repeater-list|g9-verification|g9-verification-provinces')->where('format','print|excel|pdf')->name('exam-language.report');
        Route::post('/exam-language/{enrollment}',[\App\Http\Controllers\G12ExamLanguageController::class,'save'])->whereNumber('enrollment')->name('exam-language.save');
        Route::post('/exam-language/{enrollment}/g9-history',[\App\Http\Controllers\G12ExamLanguageController::class,'saveG9History'])->whereNumber('enrollment')->name('exam-language.g9-history.save');
        foreach(\App\Support\G12NationalExamPermissions::PATHS as $section=>$path)if($section!=='exam-language')Route::get('/'.$path,'index')->defaults('section',$section)->name($section);
        Route::get('/','index')->name('index');Route::get('/meta','meta')->name('meta');Route::get('/list','list')->name('list');Route::get('/report','report')->name('report');
        Route::post('/records','save')->name('store');Route::get('/records/{record}','show')->name('show');Route::post('/records/{record}','save')->name('update');Route::post('/records/{record}/exam-assignment','saveExamAssignment')->name('assignment.update');Route::post('/records/{record}/scores','saveScores')->name('scores.update');
        Route::get('/scoring/csv/export','scoringCsvExport')->name('scoring.csv.export');Route::post('/scoring/csv/preview','scoringCsvPreview')->name('scoring.csv.preview');Route::get('/scoring/csv/{batch}','scoringCsvInspect')->name('scoring.csv.inspect');Route::post('/scoring/csv/{batch}/confirm','scoringCsvConfirm')->name('scoring.csv.confirm');
        Route::get('/scoring/ocr/settings','ocrSettings')->name('scoring.ocr.settings');Route::post('/scoring/ocr/settings','saveOcrSettings')->name('scoring.ocr.settings.update');Route::post('/scoring/ocr/upload','ocrUpload')->name('scoring.ocr.upload');Route::get('/scoring/ocr/{batch}','ocrInspect')->name('scoring.ocr.inspect');Route::post('/scoring/ocr/{batch}/process','ocrProcess')->name('scoring.ocr.process');Route::post('/scoring/ocr/{batch}/confirm','ocrConfirm')->name('scoring.ocr.confirm');
        Route::get('/records/{record}/photo','photo')->name('photo');Route::post('/records/{record}/files','upload')->name('upload');
        Route::post('/records/{record}/certificates/{type}','collection')->name('collection');Route::get('/files/{file}','file')->name('file');
        Route::get('/centers','centers')->name('centers.list');Route::post('/centers','saveCenter')->name('centers.store');Route::post('/centers/{center}/status','centerStatus')->name('centers.status');Route::post('/centers/{center}','saveCenter')->name('centers.update');
        Route::get('/imports','history')->name('history');Route::get('/imports/template','template')->name('template');Route::post('/imports/preview','preview')->name('preview');
        Route::post('/imports/{batch}/inspect','inspect')->name('inspect');Route::post('/imports/{batch}/confirm','confirm')->name('confirm');
        Route::post('/photos/preview','photoPreview')->name('photos.preview');Route::post('/photos/{batch}/{index}','photoProcess')->whereNumber('index')->name('photos.process');
    });
    Route::middleware(\App\Http\Middleware\EnsureWmiPermission::class)->group(function () {
    Route::get('/wmi-management', [\App\Http\Controllers\WmiManagementController::class,'index'])->name('wmi-management.index');
    Route::post('/wmi-management/exam-committees',[\App\Http\Controllers\WmiExamCommitteeController::class,'save'])->name('wmi-management.committees.save');
    Route::post('/wmi-management/policy-documents',[\App\Http\Controllers\WmiPolicyDocumentController::class,'save'])->name('wmi-management.policies.save');
    Route::post('/wmi-management/policy-documents/{document}/{action}',[\App\Http\Controllers\WmiPolicyDocumentController::class,'transition'])->whereIn('action',['approve','revise'])->name('wmi-management.policies.transition');
    Route::get('/wmi-management/policy-documents/{document}/{format}',[\App\Http\Controllers\WmiPolicyDocumentController::class,'report'])->whereIn('format',['print','pdf'])->name('wmi-management.policies.report');
    Route::post('/wmi-management/exam-committees/{committee}/test-notification',[\App\Http\Controllers\WmiExamCommitteeController::class,'testNotification'])->whereNumber('committee')->middleware('throttle:6,1')->name('wmi-management.committees.test-notification');
    Route::get('/wmi-management/exam-committees/{committee}/assignment-preview',[\App\Http\Controllers\WmiExamCommitteeController::class,'assignmentPreview'])->whereNumber('committee')->name('wmi-management.committees.assignment-preview');
    Route::post('/wmi-management/exam-committees/{committee}/{action}',[\App\Http\Controllers\WmiExamCommitteeController::class,'transition'])->whereNumber('committee')->whereIn('action',['approve','issue','draft','revise'])->name('wmi-management.committees.transition');
    Route::get('/wmi-management/exam-committees/{committee}/{format}',[\App\Http\Controllers\WmiExamCommitteeController::class,'report'])->whereNumber('committee')->whereIn('format',['print','pdf'])->name('wmi-management.committees.report');
    Route::put('/wmi-management/online-registration/{year}',[\App\Http\Controllers\WmiOnlineController::class,'settings'])->name('wmi-management.online.settings');
    Route::get('/wmi-management/online-registration/{setting}/qr.svg',[\App\Http\Controllers\WmiOnlineController::class,'qr'])->name('wmi-management.online.qr');
    Route::get('/wmi-management/online-application-reports/{format}',[\App\Http\Controllers\WmiOnlineController::class,'export'])->whereIn('format',['print','excel','pdf'])->name('wmi-management.online.export');
    Route::get('/wmi-management/online-applications/{application}',[\App\Http\Controllers\WmiOnlineController::class,'show'])->name('wmi-management.online.show');
    Route::get('/wmi-management/online-applications/{application}/reference-documents/{index}',[\App\Http\Controllers\WmiOnlineController::class,'referenceDocument'])->whereNumber('index')->name('wmi-management.online.reference-document');
    Route::get('/wmi-management/online-applications/{application}/receipt',[\App\Http\Controllers\WmiOnlineController::class,'receipt'])->name('wmi-management.online.receipt');
    Route::post('/wmi-management/online-applications/{application}/confirmation-contact',[\App\Http\Controllers\WmiOnlineController::class,'confirmationContact'])->whereNumber('application')->name('wmi-management.online.confirmation-contact');
    Route::post('/wmi-management/online-applications/{application}/review',[\App\Http\Controllers\WmiOnlineController::class,'review'])->name('wmi-management.online.review');
    Route::get('/wmi-management/students/template', [\App\Http\Controllers\WmiStudentCsvController::class,'template'])->name('wmi-management.students.template');
    Route::get('/wmi-management/students/export', [\App\Http\Controllers\WmiStudentCsvController::class,'export'])->name('wmi-management.students.export');
    Route::post('/wmi-management/students/import', [\App\Http\Controllers\WmiStudentCsvController::class,'import'])->name('wmi-management.students.import');
    Route::get('/wmi-management/registrations/enrollments', [\App\Http\Controllers\WmiRegistrationController::class,'enrollments'])->name('wmi-management.registrations.enrollments');
    Route::get('/wmi-management/registrations/export', [\App\Http\Controllers\WmiRegistrationController::class,'export'])->name('wmi-management.registrations.export');
    Route::get('/wmi-management/scoring/csv/template',[\App\Http\Controllers\WmiScoringController::class,'template'])->name('wmi-management.scoring.template');
    Route::post('/wmi-management/scoring/csv/import',[\App\Http\Controllers\WmiScoringController::class,'import'])->name('wmi-management.scoring.import');
    Route::prefix('wmi-management/answer-sheets')->name('wmi-management.answer-sheets.')->controller(\App\Http\Controllers\WmiAnswerSheetController::class)->group(function(){
        Route::get('/papers/{paper}/preview','preview')->name('preview');
        Route::post('/papers/{paper}/print-summary','printSummary')->name('print-summary');
        Route::post('/papers/{paper}/link','link')->name('link');Route::post('/papers/{paper}/unlink','unlink')->name('unlink');Route::post('/papers/{paper}/remove','remove')->name('remove');
        Route::post('/papers','paper')->name('paper');
        Route::post('/papers/{paper}/key','key')->name('key');Route::post('/papers/{paper}/approve','approve')->name('approve');
        Route::post('/papers/{paper}/issue','issue')->name('issue');Route::get('/print/{token}','print')->name('print');
        Route::post('/papers/{paper}/scan','upload')->name('upload');Route::get('/scans/{scan}','detail')->name('detail');
        Route::get('/scans/{scan}/image','image')->name('image');Route::post('/scans/{scan}/accept','accept')->name('accept');Route::post('/scans/{scan}/recheck','recheck')->name('recheck');
    });
    Route::put('/wmi-management/scoring/top-scorers/{year}',[\App\Http\Controllers\WmiScoringController::class,'topScorers'])->whereNumber('year')->name('wmi-management.scoring.top-scorers');
    Route::put('/wmi-management/scoring/{registration}',[\App\Http\Controllers\WmiScoringController::class,'update'])->whereNumber('registration')->name('wmi-management.scoring.update');
    Route::get('/wmi-management/candidate-reports/{format}', [\App\Http\Controllers\WmiCandidateReportController::class,'export'])->whereIn('format',['print','excel','pdf'])->name('wmi-management.candidate-reports');
    Route::get('/wmi-management/result-reports/{format}', [\App\Http\Controllers\WmiResultController::class,'export'])->whereIn('format',['print','excel','pdf'])->name('wmi-management.result-reports');
    Route::get('/wmi-management/registration-reports/{format}', [\App\Http\Controllers\WmiRegistrationReportController::class,'export'])->whereIn('format',['print','excel','pdf'])->name('wmi-management.registration-reports');
    Route::put('/wmi-management/date-time/{year}', [\App\Http\Controllers\WmiDateTimeController::class,'update'])->whereNumber('year')->name('wmi-management.date-time.update');
    Route::post('/wmi-management/invigilators/{year}',[\App\Http\Controllers\WmiInvigilatorController::class,'save'])->whereNumber('year')->name('wmi-management.invigilators.save');
    Route::post('/wmi-management/invigilators/{year}/import',[\App\Http\Controllers\WmiInvigilatorController::class,'import'])->whereNumber('year')->name('wmi-management.invigilators.import');
    Route::get('/wmi-management/invigilators/{year}/csv',[\App\Http\Controllers\WmiInvigilatorController::class,'download'])->whereNumber('year')->name('wmi-management.invigilators.download');
    Route::delete('/wmi-management/invigilators/{year}/{assignment}',[\App\Http\Controllers\WmiInvigilatorController::class,'remove'])->whereNumber(['year','assignment'])->name('wmi-management.invigilators.remove');
    Route::post('/wmi-management/certificate-templates/{year}/{type}',[\App\Http\Controllers\WmiCertificateTemplateController::class,'save'])->whereNumber('year')->name('wmi-management.certificate-templates.save');
    Route::get('/wmi-management/certificates/{format}',[\App\Http\Controllers\WmiCertificateController::class,'export'])->whereIn('format',['print','pdf'])->name('wmi-management.certificates.export');
    Route::get('/wmi-management/certificates/candidates/{registration}/{format}',[\App\Http\Controllers\WmiCertificateController::class,'candidate'])->whereNumber('registration')->whereIn('format',['preview','print','pdf'])->name('wmi-management.certificates.candidate');
    Route::get('/wmi-management/certificate-templates/{year}/{type}',[\App\Http\Controllers\WmiCertificateTemplateController::class,'preview'])->whereNumber('year')->name('wmi-management.certificate-templates.preview');
    Route::post('/wmi-management/registrations/import-ids', [\App\Http\Controllers\WmiRegistrationController::class,'importIds'])->name('wmi-management.registrations.import-ids');
    Route::post('/wmi-management/registrations/allocate', [\App\Http\Controllers\WmiRegistrationController::class,'allocate'])->name('wmi-management.registrations.allocate');
    Route::post('/wmi-management/registrations', [\App\Http\Controllers\WmiRegistrationController::class,'store'])->name('wmi-management.registrations.store');
    Route::get('/wmi-management/registrations/{registration}/documents/{index}', [\App\Http\Controllers\WmiRegistrationController::class,'document'])->whereNumber('registration')->whereNumber('index')->name('wmi-management.registrations.document');
    Route::put('/wmi-management/registrations/{registration}', [\App\Http\Controllers\WmiRegistrationController::class,'update'])->whereNumber('registration')->name('wmi-management.registrations.update');
    Route::delete('/wmi-management/registrations/{registration}', [\App\Http\Controllers\WmiRegistrationController::class,'destroy'])->whereNumber('registration')->name('wmi-management.registrations.destroy');
    Route::post('/wmi-management/schools', [\App\Http\Controllers\WmiSchoolController::class,'store'])->name('wmi-management.schools.store');
    Route::put('/wmi-management/schools/{school}', [\App\Http\Controllers\WmiSchoolController::class,'update'])->whereNumber('school')->name('wmi-management.schools.update');
    Route::delete('/wmi-management/schools/{school}', [\App\Http\Controllers\WmiSchoolController::class,'destroy'])->whereNumber('school')->name('wmi-management.schools.destroy');
    Route::post('/wmi-management/exam-centers', [\App\Http\Controllers\WmiExamCenterController::class,'store'])->name('wmi-management.centers.store');
    Route::put('/wmi-management/exam-centers/{center}', [\App\Http\Controllers\WmiExamCenterController::class,'update'])->whereNumber('center')->name('wmi-management.centers.update');
    Route::delete('/wmi-management/exam-centers/{center}', [\App\Http\Controllers\WmiExamCenterController::class,'destroy'])->whereNumber('center')->name('wmi-management.centers.destroy');
    Route::post('/wmi-management/awards', [\App\Http\Controllers\WmiAwardController::class,'store'])->name('wmi-management.awards.store');
    Route::put('/wmi-management/awards/{award}', [\App\Http\Controllers\WmiAwardController::class,'update'])->whereNumber('award')->name('wmi-management.awards.update');
    Route::patch('/wmi-management/awards/{award}/status', [\App\Http\Controllers\WmiAwardController::class,'status'])->whereNumber('award')->name('wmi-management.awards.status');
    Route::delete('/wmi-management/awards/{award}', [\App\Http\Controllers\WmiAwardController::class,'destroy'])->whereNumber('award')->name('wmi-management.awards.destroy');
    Route::post('/wmi-management/years', [\App\Http\Controllers\WmiYearController::class,'store'])->name('wmi-management.years.store');
    Route::put('/wmi-management/years/{year}', [\App\Http\Controllers\WmiYearController::class,'update'])->whereNumber('year')->name('wmi-management.years.update');
    Route::delete('/wmi-management/years/{year}', [\App\Http\Controllers\WmiYearController::class,'destroy'])->whereNumber('year')->name('wmi-management.years.destroy');
    Route::get('/wmi-management/{section}', [\App\Http\Controllers\WmiManagementController::class,'section'])
        ->whereIn('section',['preliminary-round','final-round','settings','import-export'])->name('wmi-management.section');
    });
    Route::prefix('student-discipline')->name('student-discipline.')->controller(\App\Http\Controllers\StudentSupportController::class)->group(function(){
        Route::post('/discipline-options',[\App\Http\Controllers\StudentDisciplineController::class,'option'])->name('policy.save');
        Route::post('/discipline-options/status',[\App\Http\Controllers\StudentDisciplineController::class,'status'])->name('policy.status');
        Route::post('/discipline-relationships/delete',[\App\Http\Controllers\StudentDisciplineController::class,'deleteRelationship'])->name('relationships.delete');
        Route::get('/referral-filters',[\App\Http\Controllers\StudentSupportController::class,'referralFilters'])->name('referral-filters');
        Route::get('/report-students',[\App\Http\Controllers\StudentSupportController::class,'reportStudents'])->name('report-students');
        Route::get('/referral-student',[\App\Http\Controllers\StudentSupportController::class,'referralStudent'])->name('referral-student');
        Route::get('/referral-images/{document}',[\App\Http\Controllers\StudentSupportController::class,'referralImage'])->whereNumber('document')->name('referral-image');
        Route::post('/cases/{case}/encounters',[\App\Http\Controllers\StudentDisciplineController::class,'record'])->whereNumber('case')->name('encounters.store');
        Route::post('/encounters/{encounter}/decision',[\App\Http\Controllers\StudentDisciplineController::class,'decision'])->whereNumber('encounter')->name('encounters.decision');
        Route::get('/discipline-summary',[\App\Http\Controllers\StudentDisciplineController::class,'report'])->name('discipline.summary');
        Route::get('/case-categories',[\App\Http\Controllers\StudentDisciplineController::class,'categories'])->name('categories.export');
        Route::get('/specific-issues',[\App\Http\Controllers\StudentDisciplineController::class,'issues'])->name('issues.export');
        Route::get('/disciplinary-levels',[\App\Http\Controllers\StudentDisciplineController::class,'levels'])->name('levels.export');
        Route::get('/consequences',[\App\Http\Controllers\StudentDisciplineController::class,'consequences'])->name('consequences.export');
        Route::get('/','index')->middleware('permission:student-discipline.view')->name('index');
        Route::get('/students','students')->name('students');
        Route::get('/appointment-cases','appointmentCases')->name('appointment-cases');
        Route::get('/contacts','contacts')->name('contacts');
        Route::get('/calendar-events','calendar')->name('calendar');
        Route::post('/cases','createCase')->name('cases.store');
        Route::get('/cases/{case}','show')->whereNumber('case')->name('cases.show');
        Route::post('/cases/{case}/update','updateCase')->whereNumber('case')->name('cases.update');
        Route::post('/cases/{case}/assign','assign')->whereNumber('case')->name('cases.assign');
        Route::post('/cases/{case}/notes','note')->whereNumber('case')->name('cases.note');
        Route::post('/cases/{case}/actions','action')->whereNumber('case')->name('cases.action');
        Route::post('/actions/{action}','updateAction')->whereNumber('action')->name('actions.update');
        Route::post('/cases/{case}/documents','upload')->whereNumber('case')->name('cases.upload');
        Route::get('/documents/{document}','download')->whereNumber('document')->name('documents.download');
        Route::get('/documents/{document}/view','viewDocument')->whereNumber('document')->name('documents.view');
        Route::post('/appointments','createAppointment')->name('appointments.store');
        Route::get('/appointments/{appointment}','meeting')->whereNumber('appointment')->name('meeting');
        Route::post('/appointments/{appointment}/reschedule','reschedule')->whereNumber('appointment')->name('appointments.reschedule');
        Route::post('/appointments/{appointment}/status','meetingStatus')->whereNumber('appointment')->name('appointments.status');
        Route::post('/settings','settings')->name('settings');
        Route::post('/availability','availability')->name('availability');
        Route::get('/print/{type}/{id}','printRecord')->whereNumber('id')->name('print');
        Route::get('/export','export')->name('export');
    });
    Route::get('/homeroom-activities', [HomeroomController::class, 'index'])->middleware('permission:homeroom.view')->name('homeroom-activities.index');
    Route::post('/homeroom-activities/assignments', [HomeroomController::class, 'storeAssignment'])->middleware('permission:homeroom.manage-assignments')->name('homeroom-activities.assignments.store');
    Route::patch('/homeroom-activities/assignments/{assignment}', [HomeroomController::class, 'updateAssignment'])->middleware('permission:homeroom.manage-assignments')->name('homeroom-activities.assignments.update');
    Route::delete('/homeroom-activities/assignments/{assignment}', [HomeroomController::class, 'destroyAssignment'])->middleware('permission:homeroom.manage-assignments')->name('homeroom-activities.assignments.destroy');
    Route::post('/homeroom-activities/records', [HomeroomController::class, 'storeRecord'])->middleware('permission:homeroom.view')->name('homeroom-activities.records.store');
    Route::patch('/homeroom-activities/records/{record}', [HomeroomController::class, 'updateRecord'])->middleware('permission:homeroom.view')->name('homeroom-activities.records.update');

    Route::get('/hrm/staff-management', [StaffManagementController::class, 'index'])->middleware('permission:staff.view')->name('staff-management.index');
    Route::get('/hrm/staff-management/address-options', [StaffManagementController::class, 'addressOptions'])->middleware('permission:staff.view')->name('staff-management.address-options');
    Route::post('/hrm/staff-management', [StaffManagementController::class, 'save'])->middleware('permission:staff.view')->name('staff-management.save');
    Route::delete('/hrm/staff-management/{staff}', [StaffManagementController::class, 'delete'])->middleware('permission:staff.delete')->name('staff-management.delete');
    Route::view('/hrm/staff-attendance', 'academic-module-placeholder', [
        'title' => 'Staff Attendance',
        'pretitle' => 'HRM',
        'icon' => 'ti-user-check',
        'description' => 'Use this module to manage staff attendance records.',
    ])->middleware(['permission:hrm.view','permission:hrm-staff-attendance.view'])->name('hrm.staff-attendance');
    Route::get('/hrm/settings', [HrmSettingsController::class, 'index'])->name('hrm.settings.index');
    Route::get('/hrm/settings/staff-data/template', [\App\Http\Controllers\StaffDataController::class, 'template'])->name('hrm.settings.staff-data.template');
    Route::get('/hrm/settings/staff-data/excel', [\App\Http\Controllers\StaffDataController::class, 'excel'])->name('hrm.settings.staff-data.excel');
    Route::post('/hrm/settings/staff-data/import', [\App\Http\Controllers\StaffDataController::class, 'import'])->name('hrm.settings.staff-data.import');
    Route::get('/hrm/settings/staff-data/errors', [\App\Http\Controllers\StaffDataController::class, 'errors'])->name('hrm.settings.staff-data.errors');
    Route::get('/hrm/settings/staff-data/failed-records', [\App\Http\Controllers\StaffDataController::class, 'failedRecords'])->name('hrm.settings.staff-data.failed-records');
    Route::post('/hrm/settings/departments', [DepartmentManagementController::class, 'save'])->name('hrm.settings.departments.save');
    Route::delete('/hrm/settings/departments/{department}', [DepartmentManagementController::class, 'delete'])->name('hrm.settings.departments.delete');
    Route::post('/hrm/settings/positions', [PositionManagementController::class, 'save'])->name('hrm.settings.positions.save');
    Route::delete('/hrm/settings/positions/{position}', [PositionManagementController::class, 'delete'])->name('hrm.settings.positions.delete');
    Route::redirect('/hrm/departments', '/hrm/settings?tab=departments')->name('hrm.departments');
    Route::redirect('/hrm/positions', '/hrm/settings?tab=positions')->name('hrm.positions');
    Route::view('/hrm/payroll', 'academic-module-placeholder', [
        'title' => 'Payroll',
        'pretitle' => 'HRM',
        'icon' => 'ti-cash-banknote',
        'description' => 'Use this module to manage staff salary, allowances, deductions, and payroll records.',
    ])->middleware(['permission:hrm.view','permission:hrm-payroll.view'])->name('hrm.payroll');
    Route::view('/hrm/leave-requests', 'academic-module-placeholder', [
        'title' => 'Leave Requests',
        'pretitle' => 'HRM',
        'icon' => 'ti-calendar-minus',
        'description' => 'Use this module to submit, approve, and review staff leave requests.',
    ])->middleware(['permission:hrm.view','permission:hrm-leave-requests.view'])->name('hrm.leave-requests');
    Route::view('/hrm/performance-reviews', 'academic-module-placeholder', [
        'title' => 'Performance Reviews',
        'pretitle' => 'HRM',
        'icon' => 'ti-chart-bar',
        'description' => 'Use this module to record staff evaluations and performance reviews.',
    ])->middleware(['permission:hrm.view','permission:hrm-performance-reviews.view'])->name('hrm.performance-reviews');
    Route::view('/hrm/staff-reports', 'academic-module-placeholder', [
        'title' => 'Staff Reports',
        'pretitle' => 'HRM',
        'icon' => 'ti-report-analytics',
        'description' => 'Use this module to review and print HRM staff reports.',
    ])->middleware(['permission:hrm.view','permission:hrm-staff-reports.view'])->name('hrm.staff-reports');

    Route::view('/financial-management/school-fee', 'academic-module-placeholder', [
        'title' => 'School Fee',
        'pretitle' => 'Financial Management',
        'icon' => 'ti-cash',
        'description' => 'Use this module to manage school fee setup and payment records.',
    ])->middleware('permission:financial-management.school-fee.view')->name('financial-management.school-fee');
    Route::view('/financial-management/invoices', 'academic-module-placeholder', [
        'title' => 'Invoices',
        'pretitle' => 'Financial Management',
        'icon' => 'ti-file-invoice',
        'description' => 'Use this module to create and manage student invoices.',
    ])->middleware('permission:financial-management.invoices.view')->name('financial-management.invoices');
    Route::view('/financial-management/payments', 'academic-module-placeholder', [
        'title' => 'Payments',
        'pretitle' => 'Financial Management',
        'icon' => 'ti-credit-card-pay',
        'description' => 'Use this module to record and review fee payments.',
    ])->middleware('permission:financial-management.payments.view')->name('financial-management.payments');
    Route::view('/financial-management/expenses', 'academic-module-placeholder', [
        'title' => 'Expenses',
        'pretitle' => 'Financial Management',
        'icon' => 'ti-receipt-2',
        'description' => 'Use this module to record and track school expenses.',
    ])->middleware('permission:financial-management.expenses.view')->name('financial-management.expenses');

    Route::get('/reports', [ReportsController::class, 'index'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.index');
    Route::post('/reports/custom-student-list/preference', [ReportsController::class,'saveCustomStudentListPreference'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.custom-student-list.preference');
    Route::get('/reports/transcript-templates/{level}/{page}', [ReportsController::class, 'transcriptTemplate'])
        ->where('level', 'primary|secondary')->where('page', 'page-[1-4]\.jpg')->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.transcript-template');
    Route::post('/reports/k3-certificate-wis/settings', [ReportsController::class, 'saveK3Certificates'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.k3-certificates.save');
    Route::post('/reports/k3-certificate-wis/template', [ReportsController::class, 'saveK3CertificateTemplate'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.k3-certificates.template');
    Route::post('/reports/g9-certificate-wis/settings', [\App\Http\Controllers\G9CertificateController::class, 'saveG9Certificates'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.g9-certificates.save');
    Route::post('/reports/g9-certificate-wis/template', [\App\Http\Controllers\G9CertificateController::class, 'saveG9CertificateTemplate'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.g9-certificates.template');
    Route::post('/reports/g12-certificate-wis/settings', [\App\Http\Controllers\G12CertificateController::class, 'saveG12Certificates'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.g12-certificates.save');
    Route::post('/reports/g12-certificate-wis/template', [\App\Http\Controllers\G12CertificateController::class, 'saveG12CertificateTemplate'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.g12-certificates.template');
    Route::view('/reports/hrm-reports', 'academic-module-placeholder', [
        'title' => 'HRM Reports',
        'pretitle' => 'Reports',
        'icon' => 'ti-users-group',
        'description' => 'Use this module to review, print, and export HRM reports.',
    ])->middleware('permission:reports.hrm.view')->name('reports.hrm');
    Route::view('/reports/financial-reports', 'academic-module-placeholder', [
        'title' => 'Financial Reports',
        'pretitle' => 'Reports',
        'icon' => 'ti-report-money',
        'description' => 'Use this module to review, print, and export financial reports.',
    ])->middleware('permission:reports.financial.view')->name('reports.financial');
    Route::get('/reports/{type}', [ReportsController::class, 'show'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.show');
    Route::post('/reports/{type}/generate-id-book-list-codes', [ReportsController::class, 'generateIdBookListCodes'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.id-book-list-codes.generate');
    Route::get('/reports/{type}/excel', [ReportsController::class, 'excel'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.excel');
    Route::get('/reports/{type}/pdf', [ReportsController::class, 'pdf'])->middleware(\App\Http\Middleware\EnsureAcademicReportPermission::class)->name('reports.pdf');
});

Route::middleware(['auth', 'campus.context', 'campus.access'])->prefix('access')->group(function () {
    Route::get('/campuses', function (\Illuminate\Http\Request $request) {
        return response()->json([
            'data' => $request->user()->accessibleCampuses()->get(['tb_school_info.id', 'campus_name_en', 'campus_name_kh']),
            'active_campus_id' => $request->attributes->get('campus_id'),
        ]);
    })->name('access.campuses');

    Route::post('/active-campus/{campus}', function (\Illuminate\Http\Request $request, int $campus, CampusContext $context) {
        $activeCampus = $context->set($request, $request->user(), $campus);

        return response()->json(['data' => $activeCampus, 'message' => 'Active campus changed successfully.']);
    })->name('access.active-campus');
});

Route::post('/status/toggle', [StatusController::class, 'toggle'])->name('status.toggle');
Route::get('/settings/locations', [LocationController::class, 'index'])->name('locations.index');
Route::get('/settings/branding', [BrandingSettingController::class, 'index'])->name('branding-settings.index');
Route::post('/settings/branding', [BrandingSettingController::class, 'save'])->name('branding-settings.save');
Route::get('/settings/database-backups', [DatabaseBackupController::class, 'index'])->name('database-backups.index');
Route::get('/settings/idrive-test', [\App\Http\Controllers\IdriveTestController::class, 'index'])->middleware('auth')->name('idrive-test.index');
Route::post('/settings/idrive-test/probe', [\App\Http\Controllers\IdriveTestController::class, 'probe'])->middleware(['auth', 'throttle:10,1'])->name('idrive-test.probe');
Route::post('/settings/idrive-test/files', [\App\Http\Controllers\IdriveTestController::class, 'upload'])->middleware(['auth', 'throttle:10,1'])->name('idrive-test.upload');
Route::get('/settings/idrive-test/files/{id}', [\App\Http\Controllers\IdriveTestController::class, 'download'])->middleware('auth')->whereUuid('id')->name('idrive-test.download');
Route::delete('/settings/idrive-test/files/{id}', [\App\Http\Controllers\IdriveTestController::class, 'delete'])->middleware('auth')->whereUuid('id')->name('idrive-test.delete');
Route::post('/settings/database-backups', [DatabaseBackupController::class, 'create'])->name('database-backups.create');
Route::post('/settings/database-backups/storage-usage', [DatabaseBackupController::class, 'storageUsage'])->middleware('auth')->name('database-backups.storage-usage');
Route::post('/settings/database-backups/idrive-storage-usage', [DatabaseBackupController::class, 'idriveStorageUsage'])->middleware(['auth', 'throttle:60,1'])->name('database-backups.idrive-storage-usage');
Route::post('/settings/database-backups/storage-cleanup/review', [\App\Http\Controllers\StorageCleanupController::class, 'review'])->middleware('auth')->name('database-backups.storage-cleanup.review');
Route::post('/settings/database-backups/storage-cleanup/clean', [\App\Http\Controllers\StorageCleanupController::class, 'clean'])->middleware('auth')->name('database-backups.storage-cleanup.clean');
Route::post('/settings/database-backups/storage-sync/manifest', [\App\Http\Controllers\StorageSyncController::class, 'manifest'])->middleware('auth')->name('database-backups.storage-sync.manifest');
Route::post('/settings/database-backups/storage-sync/chunk', [\App\Http\Controllers\StorageSyncController::class, 'chunk'])->middleware('auth')->name('database-backups.storage-sync.chunk');
Route::get('/settings/database-backups/{filename}/download', [DatabaseBackupController::class, 'download'])->where('filename', '[A-Za-z0-9_.-]+')->name('database-backups.download');
Route::delete('/settings/database-backups/{filename}', [DatabaseBackupController::class, 'delete'])->where('filename', '[A-Za-z0-9_.-]+')->name('database-backups.delete');
Route::get('/settings/access', [AccessManagementController::class, 'index'])->name('access-management.index');
Route::get('/settings/access/users/{user}/permissions', [AccessManagementController::class, 'userPermissionEditor'])->middleware('auth')->name('access-management.users.editor');
Route::get('/settings/access/reports/{type}/print', [AccessManagementController::class, 'printReport'])->where('type', 'permissions|departments|roles|users')->name('access-management.reports.print');
Route::get('/settings/access/reports/{type}/excel', [AccessManagementController::class, 'exportReportExcel'])->where('type', 'permissions|departments|roles|users')->name('access-management.reports.excel');
Route::post('/settings/access/roles', [AccessManagementController::class, 'saveRole'])->name('access-management.roles.save');
Route::post('/settings/access/roles/create', [AccessManagementController::class, 'createRole'])->name('access-management.roles.create');
Route::post('/settings/access/departments', [AccessManagementController::class, 'saveDepartment'])->name('access-management.departments.save');
Route::post('/settings/access/permissions', [AccessManagementController::class, 'savePermission'])->name('access-management.permissions.save');
Route::delete('/settings/access/permissions/{permission}', [AccessManagementController::class, 'deletePermission'])->name('access-management.permissions.delete');
Route::post('/settings/access/departments/permissions', [AccessManagementController::class, 'saveDepartmentPermissions'])->name('access-management.departments.permissions.save');
Route::post('/settings/access/staff', [AccessManagementController::class, 'saveStaff'])->name('access-management.staff.save');
Route::get('/locations/options', [LocationController::class, 'options'])->name('locations.options');
Route::get('/locations/fetch', [LocationController::class, 'fetch'])->name('locations.fetch');
Route::get('/locations/print', [LocationController::class, 'print'])->name('locations.print');
Route::get('/locations/excel', [LocationController::class, 'exportExcel'])->name('locations.excel');
Route::post('/locations/save', [LocationController::class, 'save'])->name('locations.save');
Route::delete('/locations/delete/{id}', [LocationController::class, 'delete'])->name('locations.delete');

// Student search
Route::middleware('auth')->group(function () {
    Route::get('/students/search', [StudentSearchController::class, 'index'])->name('searchStudent.index');
    Route::get('/students/search/options', [StudentSearchController::class, 'options'])->name('searchStudent.options');
    Route::get('/students/search/fetch', [StudentSearchController::class, 'fetch'])->name('searchStudent.fetch');
});

Route::get('/students/enrollment', [StudentEnrollmentController::class, 'index'])->name('studentEnrollment.index');
Route::middleware(['auth','active.user'])->prefix('students/photo-imports')->name('student-photo-import.')
    ->controller(\App\Http\Controllers\StudentPhotoImportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'create')->middleware('throttle:20,1')->name('create');
        Route::get('/{batch}', 'inspect')->whereUuid('batch')->name('inspect');
        Route::post('/{batch}/upload', 'upload')->whereUuid('batch')->middleware('throttle:600,1')->name('upload');
        Route::post('/{batch}/confirm', 'confirm')->whereUuid('batch')->name('confirm');
        Route::post('/{batch}/process', 'process')->whereUuid('batch')->name('process');
        Route::get('/{batch}/review', 'review')->whereUuid('batch')->name('review');
        Route::get('/{batch}/images/{row}/{kind}', 'image')->whereUuid('batch')->whereNumber('row')->where('kind','source|current')->name('image');
    });
Route::get('/summer-school', [SummerSchoolController::class, 'index'])->name('summer-school.index');
Route::get('/summer-school/options', [SummerSchoolController::class, 'options'])->name('summer-school.options');
Route::get('/summer-school/student-options', [SummerSchoolController::class, 'studentOptions'])->name('summer-school.student-options');
Route::get('/summer-school/western-filter-options', [SummerSchoolController::class, 'westernFilterOptions'])->name('summer-school.western-filter-options');
Route::get('/summer-school/western-grade-options', [SummerSchoolController::class, 'westernGradeOptions'])->name('summer-school.western-grade-options');
Route::get('/summer-school/family-options', [SummerSchoolController::class, 'familyOptions'])->name('summer-school.family-options');
Route::get('/summer-school/period-options', [SummerSchoolController::class, 'periodOptions'])->name('summer-school.period-options');
Route::get('/summer-school/location-options', [SummerSchoolController::class, 'locationOptions'])->name('summer-school.location-options');
Route::get('/summer-school/next-student-id', [SummerSchoolController::class, 'nextStudentId'])->name('summer-school.next-student-id');
Route::get('/summer-school/fetch', [SummerSchoolController::class, 'fetch'])->name('summer-school.fetch');
Route::get('/summer-school/filter-options', [SummerSchoolController::class, 'filterOptions'])->name('summer-school.filter-options');
Route::get('/summer-school/{enrollment}/details', [SummerSchoolController::class, 'details'])->name('summer-school.details');
Route::post('/summer-school/save', [SummerSchoolController::class, 'save'])->name('summer-school.save');
Route::delete('/summer-school/{enrollment}', [SummerSchoolController::class, 'destroy'])->name('summer-school.destroy');
Route::post('/summer-school/{enrollment}/convert-to-western', [SummerSchoolController::class, 'convertToWestern'])->name('summer-school.convert-to-western');
Route::get('/student-enrollments/list-options', [StudentEnrollmentController::class, 'listOptions'])->name('student-enrollments.list-options');
Route::get('/student-enrollments/quick-options', [StudentEnrollmentController::class, 'quickOptions'])->name('student-enrollments.quick-options');
Route::get('/student-enrollments/options', [StudentEnrollmentController::class, 'options'])->name('student-enrollments.options');
Route::get('/student-enrollments/family-details', [StudentEnrollmentController::class, 'familyDetails'])->name('student-enrollments.family-details');
Route::get('/student-enrollments/unenrolled-profile', [StudentEnrollmentController::class, 'unenrolledProfile'])->middleware('auth')->name('student-enrollments.unenrolled-profile');
Route::get('/student-enrollments/filter-options', [StudentEnrollmentController::class, 'filterOptions'])->name('student-enrollments.filter-options');
Route::get('/student-enrollments/stats', [StudentEnrollmentController::class, 'stats'])->name('student-enrollments.stats');
Route::get('/student-enrollments/fetch', [StudentEnrollmentController::class, 'fetchData'])->name('student-enrollments.fetch');
Route::get('/student-enrollments/student/{student}/academic-years', [StudentEnrollmentController::class, 'studentAcademicYears'])->name('student-enrollments.student-academic-years');
Route::get('/student-enrollments/student/{student}/siblings', [StudentEnrollmentController::class, 'siblings'])->name('student-enrollments.siblings');
Route::get('/student-enrollments/student/{student}/profile', [StudentEnrollmentController::class, 'profile'])->middleware('auth')->name('student-enrollments.profile');
Route::get('/student-enrollments/{enrollment}/history', [StudentEnrollmentController::class, 'history'])->name('student-enrollments.history');
Route::post('/student-enrollments/save', [StudentEnrollmentController::class, 'save'])->name('student-enrollments.save');
Route::post('/student-enrollments/{enrollment}/repetition', [StudentEnrollmentController::class, 'reviewRepetition'])->middleware('auth')->name('student-enrollments.repetition');
Route::post('/student-enrollments/photo/background', [\App\Http\Controllers\StudentPhotoController::class, 'background'])
    ->middleware('throttle:12,1')->name('student-enrollments.photo.background');
Route::delete('/student-enrollments/delete/{id}', [StudentEnrollmentController::class, 'delete'])->name('student-enrollments.delete');
Route::get('/students/enrollment/workflows', fn () => redirect()->route('studentPromotion.index'))->name('student-enrollment-workflows.index');
Route::get('/student-enrollment-workflows/options', [EnrollmentWorkflowController::class, 'options'])->name('student-enrollment-workflows.options');
Route::get('/student-enrollment-workflows/enrollments', [EnrollmentWorkflowController::class, 'enrollmentOptions'])->name('student-enrollment-workflows.enrollments');
Route::get('/student-enrollment-workflows/fetch', [EnrollmentWorkflowController::class, 'fetch'])->name('student-enrollment-workflows.fetch');
Route::post('/student-enrollment-workflows/promote', [EnrollmentWorkflowController::class, 'promote'])->name('student-enrollment-workflows.promote');
Route::post('/student-enrollment-workflows/{workflow}/cancel-promotion', [EnrollmentWorkflowController::class, 'cancelPromotion'])->name('student-enrollment-workflows.cancel-promotion');
Route::post('/student-enrollment-workflows/{workflow}/repromote', [EnrollmentWorkflowController::class, 'repromote'])->name('student-enrollment-workflows.repromote');
Route::post('/student-enrollment-workflows/{workflow}/reverse-transfer', [EnrollmentWorkflowController::class, 'reverseTransfer'])->name('student-enrollment-workflows.reverse-transfer');
Route::post('/student-enrollment-workflows/transfer', [EnrollmentWorkflowController::class, 'transfer'])->name('student-enrollment-workflows.transfer');
Route::post('/student-enrollment-workflows/class-promote', [EnrollmentWorkflowController::class, 'promoteClass'])->name('student-enrollment-workflows.class-promote');
Route::post('/student-enrollment-workflows/selected-promote', [EnrollmentWorkflowController::class, 'promoteSelected'])->name('student-enrollment-workflows.selected-promote');
Route::post('/student-enrollment-workflows/selected-transfer', [EnrollmentWorkflowController::class, 'transferSelected'])->name('student-enrollment-workflows.selected-transfer');
Route::post('/student-enrollment-workflows/class-transfer', [EnrollmentWorkflowController::class, 'transferClass'])->name('student-enrollment-workflows.class-transfer');

Route::get('/families', [FamilyController::class, 'index'])->name('families.index');
Route::get('/families/fetch', [FamilyController::class, 'fetchData'])->name('families.fetch');
Route::get('/families/options', [FamilyController::class, 'familyOptions'])->name('families.options');
Route::get('/families/link-options', [FamilyController::class, 'linkOptions'])->name('families.link-options');
Route::get('/families/history', [FamilyController::class, 'allHistory'])->name('families.all-history');
Route::get('/families/print', [FamilyController::class, 'report'])->name('families.print');
Route::get('/families/export', [FamilyController::class, 'export'])->name('families.export');
Route::get('/families/{family}/history', [FamilyController::class, 'history'])->withTrashed()->name('families.history');
Route::delete('/families/{family}/students/{student}', [FamilyController::class, 'unlinkStudent'])->name('families.students.unlink');
Route::get('/families/{family}', [FamilyController::class, 'show'])->name('families.show');
Route::post('/families/save', [FamilyController::class, 'save'])->name('families.save');
Route::post('/families/change-student-family', [FamilyController::class, 'changeStudentFamily'])->name('families.change-student-family');
Route::delete('/families/{family}', [FamilyController::class, 'delete'])->name('families.delete');
Route::get('/families/{family}/members', [FamilyMemberController::class, 'index'])->name('families.members.index');
Route::post('/families/{family}/members/save', [FamilyMemberController::class, 'save'])->name('families.members.save');
Route::delete('/families/{family}/members/{member}', [FamilyMemberController::class, 'delete'])->name('families.members.delete');

Route::get('/settings/occupations', [OccupationController::class, 'index'])->name('occupations.index');
Route::get('/settings/academic-tracks', [AcademicTrackController::class, 'index'])->name('academic-tracks.index');
Route::get('/academic-tracks/fetch', [AcademicTrackController::class, 'fetchData'])->name('academic-tracks.fetch');
Route::get('/academic-tracks/print', [AcademicTrackController::class, 'print'])->name('academic-tracks.print');
Route::get('/academic-tracks/excel', [AcademicTrackController::class, 'exportExcel'])->name('academic-tracks.excel');
Route::post('/academic-tracks/save', [AcademicTrackController::class, 'save'])->name('academic-tracks.save');
Route::delete('/academic-tracks/{academicTrack}', [AcademicTrackController::class, 'delete'])->name('academic-tracks.delete');
Route::get('/settings/withdrawal-reasons', [WithdrawalReasonController::class, 'index'])->middleware('auth')->name('withdrawal-reasons.index');
Route::get('/withdrawal-reasons/print', [WithdrawalReasonController::class, 'print'])->middleware('auth')->name('withdrawal-reasons.print');
Route::get('/withdrawal-reasons/excel', [WithdrawalReasonController::class, 'exportExcel'])->middleware('auth')->name('withdrawal-reasons.excel');
Route::post('/settings/withdrawal-reasons', [WithdrawalReasonController::class, 'save'])->middleware('auth')->name('withdrawal-reasons.save');
Route::delete('/settings/withdrawal-reasons/{withdrawalReason}', [WithdrawalReasonController::class, 'delete'])->middleware('auth')->name('withdrawal-reasons.delete');
Route::get('/settings/student-document-types', [StudentDocumentTypeController::class, 'index'])->middleware('auth')->name('student-document-types.index');
Route::post('/settings/student-document-types', [StudentDocumentTypeController::class, 'save'])->middleware('auth')->name('student-document-types.save');
Route::delete('/settings/student-document-types/{studentDocumentType}', [StudentDocumentTypeController::class, 'delete'])->middleware('auth')->name('student-document-types.delete');
Route::get('/occupations/fetch', [OccupationController::class, 'fetchData'])->name('occupations.fetch');
Route::get('/occupations/print', [OccupationController::class, 'print'])->name('occupations.print');
Route::get('/occupations/excel', [OccupationController::class, 'exportExcel'])->name('occupations.excel');
Route::post('/occupations/save', [OccupationController::class, 'save'])->name('occupations.save');
Route::delete('/occupations/{occupation}', [OccupationController::class, 'delete'])->name('occupations.delete');

Route::get('/settings/nationalities', [NationalityController::class, 'index'])->name('nationalities.index');
Route::get('/nationalities/fetch', [NationalityController::class, 'fetchData'])->name('nationalities.fetch');
Route::get('/nationalities/options', [NationalityController::class, 'options'])->name('nationalities.options');
Route::post('/nationalities/save', [NationalityController::class, 'save'])->name('nationalities.save');
Route::delete('/nationalities/{nationality}', [NationalityController::class, 'delete'])->name('nationalities.delete');

Route::get('/students/promotion', fn () => app(\App\Http\Controllers\EnrollmentWorkflowController::class)->index('promotion'))->name('studentPromotion.index');

Route::get('/students/graduation', function () {
    return app(GraduationController::class)->index();
})->name('studentGraduation.index');
Route::get('/student-graduations/options', [GraduationController::class, 'options'])->name('student-graduations.options');
Route::get('/student-graduations/fetch', [GraduationController::class, 'fetch'])->name('student-graduations.fetch');
Route::post('/student-graduations/graduate', [GraduationController::class, 'graduate'])->name('student-graduations.graduate');
Route::post('/student-graduations/graduate-batch', [GraduationController::class, 'graduateBatch'])->name('student-graduations.graduate-batch');
Route::post('/student-graduations/{graduation}/cancel', [GraduationController::class, 'cancel'])->name('student-graduations.cancel');
Route::post('/student-graduations/{graduation}/confirm-pass', [GraduationController::class, 'confirmPass'])->middleware('auth')->name('student-graduations.confirm-pass');
Route::get('/student-graduations/confirm-pass-preview', [GraduationController::class, 'confirmPassPreview'])->middleware('auth')->name('student-graduations.confirm-pass-preview');
Route::post('/student-graduations/confirm-pass-batch', [GraduationController::class, 'confirmPassBatch'])->middleware('auth')->name('student-graduations.confirm-pass-batch');

Route::get('/students/update', function () {
    return view('dashboard');
})->name('updateStudent.index');

Route::get('/students/transfer', fn () => app(\App\Http\Controllers\EnrollmentWorkflowController::class)->index('transfer'))->name('studentTransfer.index');
Route::get('/students/documents', [StudentDocumentController::class, 'index'])->middleware(['auth', 'campus.context', 'permission:student-documents.view'])->name('student-documents.index');
Route::get('/students/council', [\App\Http\Controllers\StudentCouncilController::class, 'index'])->middleware(['auth', 'campus.context', 'permission:student-council.view'])->name('student-council.index');
Route::post('/students/council/certificates/settings', [\App\Http\Controllers\StudentCouncilCertificateController::class, 'saveSettings'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.certificates.settings');
Route::post('/students/council/certificates/template', [\App\Http\Controllers\StudentCouncilCertificateController::class, 'saveTemplate'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.certificates.template');
Route::get('/students/council/certificates/report', [\App\Http\Controllers\StudentCouncilCertificateController::class, 'report'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.certificates.report');
Route::get('/students/council/students', [\App\Http\Controllers\StudentCouncilController::class, 'students'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.students');
Route::post('/students/council/members', [\App\Http\Controllers\StudentCouncilController::class, 'store'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.store');
Route::put('/students/council/members/{member}', [\App\Http\Controllers\StudentCouncilController::class, 'update'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.update');
Route::delete('/students/council/members/{member}', [\App\Http\Controllers\StudentCouncilController::class, 'destroy'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.destroy');
Route::post('/students/council/positions', [\App\Http\Controllers\StudentCouncilController::class, 'storePosition'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.positions.store');
Route::put('/students/council/positions/{position}', [\App\Http\Controllers\StudentCouncilController::class, 'updatePosition'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.positions.update');
Route::patch('/students/council/positions/{position}/status', [\App\Http\Controllers\StudentCouncilController::class, 'togglePosition'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.positions.status');
Route::delete('/students/council/positions/{position}', [\App\Http\Controllers\StudentCouncilController::class, 'destroyPosition'])->middleware(['auth','campus.context','permission:student-council.view'])->name('student-council.positions.destroy');

Route::get('/student-photos/{student}/image', \App\Http\Controllers\StudentPhotoDeliveryController::class)->middleware(['auth', 'signed'])->whereNumber('student')->name('student-photos.image');
Route::get('/student-photo-image', [\App\Http\Controllers\StudentPhotoDeliveryController::class, 'path'])->middleware(['auth', 'signed'])->name('student-photos.path-image');
Route::get('/student-documents/options', [StudentDocumentController::class, 'options'])->middleware(['auth', 'campus.context', 'permission:student-documents.view'])->name('student-documents.options');
Route::get('/student-documents/fetch/{student}', [StudentDocumentController::class, 'fetch'])->middleware(['auth', 'campus.context', 'permission:student-documents.view'])->name('student-documents.fetch');
Route::post('/student-documents', [StudentDocumentController::class, 'save'])->middleware(['auth', 'campus.context', 'permission:student-documents.create'])->name('student-documents.save');
Route::get('/student-documents/{document}/view', [StudentDocumentController::class, 'view'])->middleware(['auth', 'campus.context', 'permission:student-documents.preview'])->name('student-documents.view');
Route::get('/student-documents/{document}/download', [StudentDocumentController::class, 'download'])->middleware(['auth', 'campus.context', 'permission:student-documents.download'])->name('student-documents.download');
Route::delete('/student-documents/{document}', [StudentDocumentController::class, 'delete'])->middleware(['auth', 'campus.context', 'permission:student-documents.delete'])->name('student-documents.delete');

Route::get('/students/withdraw', [\App\Http\Controllers\StudentWithdrawalController::class, 'index'])->name('withdrawStudent.index');
Route::get('/student-withdrawals/options', [\App\Http\Controllers\StudentWithdrawalController::class, 'options'])->name('student-withdrawals.options');
Route::get('/student-withdrawals/history-options', [\App\Http\Controllers\StudentWithdrawalController::class, 'historyOptions'])->name('student-withdrawals.history-options');
Route::get('/student-withdrawals/students', [\App\Http\Controllers\StudentWithdrawalController::class, 'students'])->name('student-withdrawals.students');
Route::get('/student-withdrawals/fetch', [\App\Http\Controllers\StudentWithdrawalController::class, 'fetch'])->name('student-withdrawals.fetch');
Route::get('/student-withdrawals/enrollments/{enrollment}/family', [\App\Http\Controllers\StudentWithdrawalController::class, 'enrollmentFamily'])->name('student-withdrawals.enrollment-family');
Route::get('/student-withdrawals/{history}', [\App\Http\Controllers\StudentWithdrawalController::class, 'show'])->name('student-withdrawals.show');
Route::patch('/student-withdrawals/{history}', [\App\Http\Controllers\StudentWithdrawalController::class, 'update'])->name('student-withdrawals.update');
Route::post('/student-withdrawals/{history}/principal-approved', [\App\Http\Controllers\StudentWithdrawalController::class, 'markPrincipalApproved'])->name('student-withdrawals.principal-approved');
Route::post('/student-withdrawals/{history}/approve', [\App\Http\Controllers\StudentWithdrawalController::class, 'approve'])->name('student-withdrawals.approve');
Route::post('/student-withdrawals/{history}/reject', [\App\Http\Controllers\StudentWithdrawalController::class, 'reject'])->name('student-withdrawals.reject');
Route::post('/student-withdrawals/{history}/cancel', [\App\Http\Controllers\StudentWithdrawalController::class, 'cancel'])->name('student-withdrawals.cancel');
Route::get('/student-withdrawals/{history}/form', [\App\Http\Controllers\StudentWithdrawalController::class, 'form'])->name('student-withdrawals.form');
Route::post('/student-withdrawals/withdraw', [\App\Http\Controllers\StudentWithdrawalController::class, 'withdraw'])->name('student-withdrawals.withdraw');
Route::post('/student-withdrawals/withdraw-selected', [\App\Http\Controllers\StudentWithdrawalController::class, 'withdrawSelected'])->name('student-withdrawals.withdraw-selected');
Route::post('/student-withdrawals/withdraw-class', [\App\Http\Controllers\StudentWithdrawalController::class, 'withdrawClass'])->name('student-withdrawals.withdraw-class');
Route::get('/students/re-entry', [StudentReentryController::class, 'index'])->middleware('auth')->name('student-reentry.index');
Route::post('/gep/student-reentry', [\App\Http\Controllers\GepReentryController::class, 'store'])->middleware('auth')->name('gep.reentries.store');
Route::get('/student-reentry/options', [StudentReentryController::class, 'options'])->middleware('auth')->name('student-reentry.options');
Route::post('/student-reentry', [StudentReentryController::class, 'reenter'])->middleware('auth')->name('student-reentry.save');
Route::get('/students/data-transfer', [StudentDataTransferController::class, 'index'])->name('student-data-transfer.index');
Route::get('/students/data-transfer/{type}/template', [StudentDataTransferController::class, 'template'])->name('student-data-transfer.template');
Route::get('/students/data-transfer/{type}/export', [StudentDataTransferController::class, 'export'])->name('student-data-transfer.export');
Route::post('/students/data-transfer/{type}/import', [StudentDataTransferController::class, 'import'])->name('student-data-transfer.import');
Route::get('/students/data-transfer/{type}/failed-rows', [StudentDataTransferController::class, 'failedRows'])->middleware(['auth', 'permission:student-data-transfer.import'])->name('student-data-transfer.failed-rows');

// Academic Year Routes
Route::get('/academic-years', [AcademicYearController::class, 'index'])->name('academic-years.index');
Route::get('/academic-years/fetch', [AcademicYearController::class, 'fetchData'])->name('academic-years.fetch');
Route::get('/academic-years/pdf', [AcademicYearController::class, 'exportPdf'])->name('academic-years.pdf');
Route::get('/academic-years/print', [AcademicYearController::class, 'print'])->name('academic-years.print');
Route::get('/academic-years/excel', [AcademicYearController::class, 'exportExcel'])->name('academic-years.excel');
Route::post('/academic-years/save', [AcademicYearController::class, 'save'])->name('academic-years.save');
Route::post('/academic-years/{academicYear}/create-next', [AcademicYearController::class, 'createNext'])->name('academic-years.create-next');
Route::post('/academic-years/{id}/restore', [AcademicYearController::class, 'restore'])->name('academic-years.restore');
Route::post('/academic-years/{academicYear}/set-current', [AcademicYearController::class, 'setCurrent'])->name('academic-years.set-current');
Route::post('/academic-years/{academicYear}/finish-summer', [AcademicYearController::class, 'finishSummer'])->name('academic-years.finish-summer');
Route::delete('/academic-years/delete/{id}', [AcademicYearController::class, 'delete'])->name('academic-years.delete');

// Settings placeholder routes
Route::get('/settings/grades', [GradeController::class, 'index'])->name('grades.index');
Route::get('/grades/fetch', [GradeController::class, 'fetchData'])->name('grades.fetch');
Route::get('/grades/pdf', [GradeController::class, 'exportPdf'])->name('grades.pdf');
Route::get('/grades/print', [GradeController::class, 'print'])->name('grades.print');
Route::get('/grades/excel', [GradeController::class, 'exportExcel'])->name('grades.excel');
Route::post('/grades/save', [GradeController::class, 'save'])->name('grades.save');
Route::delete('/grades/delete/{id}', [GradeController::class, 'delete'])->name('grades.delete');

Route::get('/settings/classes', [SchoolClassController::class, 'index'])->name('classes.index');
Route::get('/classes/fetch', [SchoolClassController::class, 'fetchData'])->name('classes.fetch');
Route::get('/classes/pdf', [SchoolClassController::class, 'exportPdf'])->name('classes.pdf');
Route::get('/classes/print', [SchoolClassController::class, 'print'])->name('classes.print');
Route::get('/classes/excel', [SchoolClassController::class, 'exportExcel'])->name('classes.excel');
Route::post('/classes/save', [SchoolClassController::class, 'save'])->name('classes.save');
Route::delete('/classes/delete/{id}', [SchoolClassController::class, 'delete'])->name('classes.delete');

Route::get('/settings/sessions', [SessionController::class, 'index'])->name('sessions.index');
Route::get('/sessions/fetch', [SessionController::class, 'fetchData'])->name('sessions.fetch');
Route::get('/sessions/pdf', [SessionController::class, 'exportPdf'])->name('sessions.pdf');
Route::post('/sessions/save', [SessionController::class, 'save'])->name('sessions.save');
Route::delete('/sessions/delete/{id}', [SessionController::class, 'delete'])->name('sessions.delete');

Route::get('/settings/education-levels', [EducationLevelController::class, 'index'])->name('education-levels.index');
Route::get('/education-levels/fetch', [EducationLevelController::class, 'fetchData'])->name('education-levels.fetch');
Route::post('/education-levels/save', [EducationLevelController::class, 'save'])->name('education-levels.save');
Route::delete('/education-levels/delete/{id}', [EducationLevelController::class, 'delete'])->name('education-levels.delete');

Route::get('/settings/programs', [ProgramController::class, 'index'])->name('programs.index');
Route::get('/programs/options', [ProgramController::class, 'options'])->name('programs.options');
Route::get('/programs/fetch', [ProgramController::class, 'fetchData'])->name('programs.fetch');
Route::post('/programs/save', [ProgramController::class, 'save'])->name('programs.save');
Route::delete('/programs/delete/{id}', [ProgramController::class, 'delete'])->name('programs.delete');

Route::get('/settings/groups', [SchoolGroupController::class, 'index'])->name('groups.index');
Route::get('/groups/options', [SchoolGroupController::class, 'options'])->name('groups.options');
Route::get('/groups/fetch', [SchoolGroupController::class, 'fetchData'])->name('groups.fetch');
Route::post('/groups/save', [SchoolGroupController::class, 'save'])->name('groups.save');
Route::delete('/groups/delete/{id}', [SchoolGroupController::class, 'delete'])->name('groups.delete');

Route::get('/settings/terms', function () {
    return view('dashboard');
})->name('terms.index');

Route::get('/settings/school-info', [SchoolInfoController::class, 'index'])->name('schoolInfo.index');
Route::get('/school-info/fetch', [SchoolInfoController::class, 'fetchData'])->name('schoolInfo.fetch');
Route::get('/school-info/pdf', [SchoolInfoController::class, 'exportPdf'])->name('schoolInfo.pdf');
Route::get('/school-info/print', [SchoolInfoController::class, 'print'])->name('schoolInfo.print');
Route::get('/school-info/excel', [SchoolInfoController::class, 'exportExcel'])->name('schoolInfo.excel');
Route::post('/school-info/save', [SchoolInfoController::class, 'save'])->name('schoolInfo.save');
Route::delete('/school-info/delete/{id}', [SchoolInfoController::class, 'delete'])->name('schoolInfo.delete');

Route::get('/settings/campuses', function () {
    return view('dashboard');
})->name('campuses.index');

});
