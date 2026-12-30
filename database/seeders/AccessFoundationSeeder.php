<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\K3CertificatePermissions;
use App\Support\G9CertificatePermissions;
use App\Support\G12CertificatePermissions;
use App\Support\AcademicReportPermissions;
use Illuminate\Database\Seeder;

class AccessFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['code' => 'dashboard.view', 'module' => 'dashboard', 'action' => 'view', 'name' => 'View dashboard'],
            ['code' => 'dashboard.customize', 'module' => 'dashboard', 'action' => 'customize', 'name' => 'Customize Own Dashboard'],
            ['code' => 'dashboard.reset', 'module' => 'dashboard', 'action' => 'reset', 'name' => 'Reset Own Dashboard'],
            ['code' => 'pr-request.view', 'module' => 'pr-request', 'action' => 'view', 'name' => 'View PR Request menu'],
            ['code' => 'students.view', 'module' => 'students', 'action' => 'view', 'name' => 'View students'],
            ['code' => 'students.manage', 'module' => 'students', 'action' => 'manage', 'name' => 'Manage students'],
            ['code' => 'settings.view', 'module' => 'settings', 'action' => 'view', 'name' => 'View Settings menu'],
            ['code' => 'settings.manage', 'module' => 'settings', 'action' => 'manage', 'name' => 'Manage settings'],
            ['code' => 'reports.view', 'module' => 'reports', 'action' => 'view', 'name' => 'View reports'],
            ['code' => 'reports.export', 'module' => 'reports', 'action' => 'export', 'name' => 'Export reports'],
            ['code' => 'administrator.view', 'module' => 'administrator', 'action' => 'view', 'name' => 'View Administrator menu'],
            ['code' => 'communication.view', 'module' => 'communication', 'action' => 'view', 'name' => 'View Communication menu'],
            ['code' => 'registrar-doc.view', 'module' => 'registrar-doc', 'action' => 'view', 'name' => 'View Registrar DOC'],
            ['code' => 'photo-editor.view', 'module' => 'photo-editor', 'action' => 'view', 'name' => 'Use Photo Editor (Crop, Adjust, Background and Download)'],
            ['code' => 'database-backups.view', 'module' => 'database-backups', 'action' => 'view', 'name' => 'View database backups'],
            ['code' => 'database-backups.create', 'module' => 'database-backups', 'action' => 'create', 'name' => 'Create database backups'],
            ['code' => 'database-backups.download', 'module' => 'database-backups', 'action' => 'download', 'name' => 'Download database backups'],
            ['code' => 'database-backups.delete', 'module' => 'database-backups', 'action' => 'delete', 'name' => 'Delete database backups'],
        ];

        // Keep the permission catalog in sync with the modules exposed by the
        // application. updateOrCreate below makes this safe to run on existing
        // installations without changing current assignments.
        $moduleActions = [
            'users' => ['view' => 'View users', 'manage' => 'Manage users', 'export' => 'Export users', 'delete' => 'Delete users'],
            'departments' => ['view' => 'View departments', 'manage' => 'Manage departments', 'export' => 'Export departments', 'delete' => 'Delete departments'],
            'positions' => ['view' => 'View positions', 'manage' => 'Manage positions', 'export' => 'Export positions', 'delete' => 'Delete positions'],
            'roles' => ['view' => 'View roles', 'manage' => 'Manage roles', 'export' => 'Export roles', 'delete' => 'Delete roles'],
            'dashboard-templates' => ['view' => 'View dashboard templates', 'manage' => 'Manage dashboard templates', 'delete' => 'Delete dashboard templates'],
            'branding' => ['view' => 'View branding settings', 'manage' => 'Manage branding settings'],
            'chat' => ['view' => 'View chat', 'manage' => 'Manage chat', 'download' => 'Download chat media'],
            'notifications' => ['view' => 'View notifications', 'manage' => 'Manage notifications', 'send' => 'Send notifications', 'delete' => 'Delete notifications'],
            'feedback' => ['view' => 'View feedback list'],
            'academic-years' => ['view' => 'View academic years', 'manage' => 'Manage academic years', 'export' => 'Export academic years', 'delete' => 'Delete academic years'],
            'grades' => ['view' => 'View grades', 'manage' => 'Manage grades', 'export' => 'Export grades', 'delete' => 'Delete grades'],
            'classes' => ['view' => 'View classes', 'manage' => 'Manage classes', 'export' => 'Export classes', 'delete' => 'Delete classes'],
            'sessions' => ['view' => 'View sessions', 'manage' => 'Manage sessions', 'export' => 'Export sessions', 'delete' => 'Delete sessions'],
            'education-levels' => ['view' => 'View education levels', 'manage' => 'Manage education levels', 'delete' => 'Delete education levels'],
            'programs' => ['view' => 'View programs', 'manage' => 'Manage programs', 'delete' => 'Delete programs'],
            'groups' => ['view' => 'View school groups', 'manage' => 'Manage school groups', 'delete' => 'Delete school groups'],
            'terms' => ['view' => 'View terms', 'manage' => 'Manage terms', 'delete' => 'Delete terms'],
            'school-info' => ['view' => 'View school information', 'manage' => 'Manage school information', 'export' => 'Export school information'],
            'locations' => ['view' => 'View locations', 'manage' => 'Manage locations', 'export' => 'Export locations', 'delete' => 'Delete locations'],
            'occupations' => ['view' => 'View occupations', 'manage' => 'Manage occupations', 'export' => 'Export occupations', 'delete' => 'Delete occupations'],
            'nationalities' => ['view' => 'View nationalities', 'manage' => 'Manage nationalities', 'delete' => 'Delete nationalities'],
            'academic-tracks' => ['view' => 'View academic tracks', 'manage' => 'Manage academic tracks', 'export' => 'Export academic tracks', 'delete' => 'Delete academic tracks'],
            'withdrawal-reasons' => ['view' => 'View withdrawal reasons', 'manage' => 'Manage withdrawal reasons', 'export' => 'Export withdrawal reasons', 'delete' => 'Delete withdrawal reasons'],
            'student-document-types' => ['view' => 'View student document types', 'manage' => 'Manage student document types', 'delete' => 'Delete student document types'],
            'students.search' => ['view' => 'Search students', 'export' => 'Export student search results'],
            'students.enrollment' => ['view' => 'View student enrollment', 'manage' => 'Manage student enrollment', 'delete' => 'Delete enrollments'],
            'summer-school' => ['view' => 'View summer school', 'manage' => 'Manage summer school'],
            'families' => ['view' => 'View families', 'manage' => 'Manage families', 'delete' => 'Delete families'],
            'students.promotion' => ['view' => 'View student promotion and transfer', 'manage' => 'Manage student promotion and transfer'],
            'students.graduation' => ['view' => 'View student graduation', 'manage' => 'Manage student graduation'],
            'student-reentry' => ['view' => 'View student re-entry', 'manage' => 'Manage student re-entry'],
            'student-id-card-qr' => \App\Support\StudentIdCardPermissions::catalog(),
            'student-documents' => ['view' => 'View student documents', 'manage' => 'Manage student documents', 'preview' => 'View student document files', 'download' => 'Download student documents', 'delete' => 'Delete student documents'],
            'student-council' => ['view' => 'View Student Council','create'=>'Add Student Council Members','update'=>'Edit Student Council Members','delete'=>'Delete Student Council Members','settings'=>'Manage Student Council Settings','print'=>'Print Student Council Members','export'=>'Export Student Council Members','certificates'=>'Manage Student Council Certificates','certificate-template'=>'Edit Student Council Certificate Template'],
            'student-data-transfer' => ['view' => 'View student data transfer', 'import' => 'Import student data', 'export' => 'Export student data'],
            'student-withdrawals' => ['view' => 'View student withdrawals', 'manage' => 'Manage student withdrawals', 'approve' => 'Approve student withdrawals', 'delete' => 'Delete student withdrawals'],
            'campuses' => ['view' => 'View campuses', 'manage' => 'Manage campuses'],
        ];

        // Keep the catalog in sync with the granular actions introduced by
        // the current application workflows.  This merge is intentionally
        // additive so existing permission assignments remain untouched.
        $moduleActions = array_replace_recursive($moduleActions, [
            'users' => ['create' => 'Create Users', 'update' => 'Update Users', 'status' => 'Activate / Deactivate Users', 'permissions' => 'Assign User Permissions', 'campuses' => 'Assign User Campuses'],
            'departments' => ['create' => 'Create Departments', 'update' => 'Update Departments', 'status' => 'Activate / Deactivate Departments', 'permissions' => 'Assign Department Permissions'],
            'positions' => ['create' => 'Create Positions', 'update' => 'Update Positions', 'status' => 'Activate / Deactivate Positions'],
            'roles' => ['create' => 'Create Roles', 'update' => 'Update Roles', 'status' => 'Activate / Deactivate Roles', 'permissions' => 'Assign Role Permissions'],
            'notifications' => ['create' => 'Create Notifications', 'update' => 'Update Notifications', 'send' => 'Send Notifications'],
            'chat' => ['send' => 'Send Messages', 'attach' => 'Attach Files and Photos', 'voice' => 'Send Voice Messages'],
            'branding' => ['update' => 'Update Branding'],
            'database-backups' => ['restore' => 'Restore Database Backups'],
            'students.search' => ['view' => 'View Student Search'],
            'students.enrollment' => ['create' => 'Create Student Enrollment', 'update' => 'Update Student Enrollment', 'status' => 'Change Enrollment Status', 'export' => 'Export Enrollment'],
            'students.promotion' => ['execute' => 'Promote or Transfer Students', 'cancel' => 'Cancel Promotion or Transfer', 'export' => 'Export Promotion History'],
            'students.transfer' => ['view' => 'View Student Transfer', 'manage' => 'Manage Student Transfer', 'execute' => 'Transfer Students', 'cancel' => 'Cancel Student Transfer', 'export' => 'Export Transfer Records'],
            'students.graduation' => ['execute' => 'Graduate Students', 'cancel' => 'Cancel Graduation', 'export' => 'Export Graduation Records'],
            'student-reentry' => ['create' => 'Create Student Re-entry', 'update' => 'Update Student Re-entry', 'cancel' => 'Cancel Student Re-entry'],
            'student-documents' => ['create' => 'Upload Student Documents', 'update' => 'Update Student Documents', 'preview' => 'View Student Document Files'],
            'student-withdrawals' => ['approve' => 'Approve student withdrawals'],
        ]);

        foreach (['academic-years' => 'Academic Years', 'grades' => 'Grades', 'classes' => 'Classes', 'sessions' => 'Groups', 'education-levels' => 'Education Levels', 'programs' => 'Programs', 'school-info' => 'School Information', 'locations' => 'Locations', 'occupations' => 'Occupations', 'academic-tracks' => 'Academic Tracks', 'withdrawal-reasons' => 'Withdrawal Reasons', 'student-document-types' => 'Document Types'] as $module => $label) {
            $moduleActions[$module] = array_replace($moduleActions[$module] ?? [], [
                'create' => "Create {$label}", 'update' => "Update {$label}", 'status' => "Activate / Deactivate {$label}",
            ]);
        }

        foreach ($moduleActions as $module => $actions) {
            foreach ($actions as $action => $name) {
                $permissions[] = [
                    'code' => "{$module}.{$action}",
                    'module' => $module,
                    'action' => $action,
                    'name' => $name,
                ];
            }
        }

        foreach (\App\Support\StudentEnrollmentPermissions::catalog() as $action => $name) {
            $permissions[] = ['code' => 'students.enrollment.'.$action, 'module' => 'students.enrollment', 'action' => $action, 'name' => $name];
        }
        foreach (\App\Support\SummerSchoolPermissions::catalog() as $action => $name) {
            $permissions[] = ['code' => 'summer-school.'.$action, 'module' => 'summer-school', 'action' => $action, 'name' => $name];
        }
        foreach (\App\Support\FamilyPermissions::catalog() as $action => $name) {
            $permissions[] = ['code' => 'families.'.$action, 'module' => 'families', 'action' => $action, 'name' => $name];
        }

        $permissions = array_merge($permissions, AcademicReportPermissions::catalog(), AcademicReportPermissions::statisticsListExportCatalog());
        foreach (\App\Support\WmiPermissions::catalog() as $code=>$name) {
            $permissions[]=['code'=>$code,'module'=>'wmi-management','action'=>substr($code,strlen('wmi-management.')),'name'=>$name];
        }
        foreach (\App\Support\G9NationalExamPermissions::catalog() as $action=>$name) {
            $permissions[]=['code'=>'g9-national-exams.'.$action,'module'=>'g9-national-exams','action'=>$action,'name'=>$name];
        }
        foreach (\App\Support\AttendancePermissions::catalog() as $action=>$name) {
            $permissions[]=['code'=>'attendance.'.$action,'module'=>'attendance','action'=>$action,'name'=>$name];
        }
        foreach (\App\Support\ScholarshipPermissions::catalog() as $action => $name) {
            $permissions[] = ['code' => 'western-scholarship.'.$action, 'module' => 'western-scholarship', 'action' => $action, 'name' => $name];
        }
        foreach (\App\Support\StudentSkippingGradePermissions::catalog() as $action => $name) {
            $permissions[] = ['code' => 'student-skipping-grade.'.$action, 'module' => 'student-skipping-grade', 'action' => $action, 'name' => $name];
        }
        foreach (K3CertificatePermissions::catalog() as $code => $name) {
            $permissions[] = ['code' => $code, 'module' => 'reports.k3', 'action' => substr($code, strlen('reports.k3.')), 'name' => $name];
        }
        foreach (G9CertificatePermissions::catalog() as $code => $name) {
            $permissions[] = ['code' => $code, 'module' => 'reports.g9', 'action' => substr($code, strlen('reports.g9.')), 'name' => $name];
        }
        foreach (G12CertificatePermissions::catalog() as $code => $name) {
            $permissions[] = ['code' => $code, 'module' => 'reports.g12', 'action' => substr($code, strlen('reports.g12.')), 'name' => $name];
        }
        foreach (\App\Support\StudentSupportPermissions::ACTIONS as $action=>$name) $permissions[]=['code'=>'student-discipline.'.$action,'module'=>'student-discipline','action'=>$action,'name'=>$name];
        $permissions = [...$permissions, ...\App\Support\AdditionalMenuPermissions::catalog()];
        $permissions = [...$permissions, ...\App\Support\ProgramWorkspace::catalog()];
        $permissions = [...$permissions, ...\App\Support\GepSettingsPermissions::catalog(), ...\App\Support\GepStudentPermissions::catalog()];
        foreach ($permissions as $permission) {
            Permission::updateOrCreate(['code' => $permission['code']], $permission);
        }

        foreach (\App\Support\HrmPermissions::catalog() as $module=>$actions) {
            foreach ($actions as $action=>$name) Permission::updateOrCreate(['code'=>$module.'.'.$action],['module'=>$module,'action'=>$action,'name'=>$name]);
        }

        $roles = [
            ['code' => 'super-admin', 'name' => 'Super Administrator', 'is_global' => true],
            ['code' => 'central-office-admin', 'name' => 'Central Office Administrator', 'is_global' => true],
            ['code' => 'campus-admin', 'name' => 'Campus Administrator', 'is_global' => false],
            ['code' => 'registrar', 'name' => 'Registrar', 'is_global' => false],
            ['code' => 'teacher', 'name' => 'Teacher', 'is_global' => false],
        ];

        $allPermissions = Permission::all();
        $reportTabCodes = array_column(AcademicReportPermissions::catalog(), 'code');
        $skippingCentralCodes = array_map(fn ($action) => 'student-skipping-grade.'.$action, \App\Support\StudentSkippingGradePermissions::CENTRAL_ACTIONS);
        $idCardActionCodes = array_map(fn ($action) => 'student-id-card-qr.'.$action, array_diff(array_keys(\App\Support\StudentIdCardPermissions::catalog()), ['view']));

        foreach ($roles as $roleData) {
            $role = Role::updateOrCreate(['code' => $roleData['code']], $roleData + ['is_system' => true, 'status' => 1]);
            // These shared certificate actions require an explicit grant to non-super roles.
            $rolePermissions = $role->code === 'super-admin' ? $allPermissions : $allPermissions->filter(
                fn ($permission) => $permission->code === 'pr-request.view' || in_array($permission->code, array_column(\App\Support\AdditionalMenuPermissions::catalog(), 'code'), true) || $permission->module === 'student-discipline' || $permission->module === 'western-scholarship' || $permission->module === 'wmi-management' || isset(\App\Support\HrmPermissions::catalog()[$permission->module])
                    ? $role->permissions->contains('id', $permission->id)
                    : (in_array($permission->code, $reportTabCodes, true)
                    // New seeded roles keep the standard defaults; existing roles keep their selected tabs.
                    ? ($role->wasRecentlyCreated || $role->permissions->contains('id', $permission->id))
                    : ((!in_array($permission->code, $skippingCentralCodes, true) && !in_array($permission->code, $idCardActionCodes, true) && !array_key_exists($permission->code, K3CertificatePermissions::catalog()) && !array_key_exists($permission->code, G9CertificatePermissions::catalog()) && !array_key_exists($permission->code, G12CertificatePermissions::catalog())) || $role->permissions->contains('id', $permission->id)))
            );
            if ($role->code !== 'super-admin') {
                $rolePermissions = $rolePermissions->reject(fn ($p) => in_array($p->code, array_column(AcademicReportPermissions::statisticsListExportCatalog(), 'code'), true)
                    && !$role->permissions->contains('id', $p->id)
                    && !($role->wasRecentlyCreated && ($p->code === AcademicReportPermissions::STATISTICS_LIST_CAMPUS_EXPORT || $role->is_global)));
                $rolePermissions=$rolePermissions->reject(fn($p)=>(str_starts_with($p->module,'gep-settings') || str_starts_with($p->module,'gep-students')) && !$role->permissions->contains('id',$p->id));
                if($role->wasRecentlyCreated && $role->code==='central-office-admin')$rolePermissions=$rolePermissions->merge($allPermissions->filter(fn($p)=>(str_starts_with($p->module,'gep-settings') || str_starts_with($p->module,'gep-students'))));
                $rolePermissions = $rolePermissions->reject(fn($p)=>str_starts_with($p->module,'program-workspaces'))
                    ->merge($allPermissions->filter(fn($p)=>str_starts_with($p->module,'program-workspaces')
                        && ($role->permissions->contains('id',$p->id)
                            || ($role->wasRecentlyCreated && ($p->code!=='program-workspaces.gep.view' || $role->code==='central-office-admin')))));
            }
            $role->permissions()->sync($rolePermissions->modelKeys());
        }
    }
}
