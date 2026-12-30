@extends('layouts.app')

@section('title', 'Database Backups')
@section('content')
    <div class="database-backups-page">
    @php
        $formatStorageSize = static function (int $bytes): string {
            $units = ['B', 'KB', 'MB', 'GB', 'TB'];
            $value = max(0, $bytes);
            $unit = 0;
            while ($value >= 1024 && $unit < count($units) - 1) {
                $value /= 1024;
                $unit++;
            }
            return number_format($value, $unit === 0 ? 0 : 2).' '.$units[$unit];
        };
    @endphp
    <header class="backup-page-heading">
        <div><span class="backup-eyebrow">Administrator / Data Protection</span><h2>Database &amp; File Backups</h2><p>Create database snapshots and keep your server files synced to this computer.</p></div>
    </header>
    @if(auth()->user() && (auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('settings.manage')))
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border rounded-3 p-3"><div><strong>IDrive e2 Storage Trial</strong><div class="text-secondary small">Test your separate bucket before moving school uploads.</div></div><a class="btn btn-outline-primary" href="{{ route('idrive-test.index') }}">Open IDrive Test</a></div>
        <section class="card storage-cleanup-card" data-storage-cleanup
                 data-review-url="{{ route('database-backups.storage-cleanup.review') }}"
                 data-clean-url="{{ route('database-backups.storage-cleanup.clean') }}" aria-labelledby="storageCleanupTitle">
            <div class="card-body">
                <div class="storage-cleanup-intro"><span class="storage-cleanup-symbol"><i class="ti ti-sparkles" aria-hidden="true"></i></span><div><h3 class="card-title mb-1" id="storageCleanupTitle">Review Storage Before Sync</h3><p class="text-secondary mb-0">Review old backups, known testing files and temporary reports. Keep the newest 3 backups and all files modified within 48 hours.</p></div><button type="button" class="btn btn-outline-primary" data-cleanup-review><i class="ti ti-list-search me-2" aria-hidden="true"></i>Review &amp; Clean Storage</button></div>
                <p class="storage-cleanup-status" data-cleanup-status role="status">Optional. Active uploads in public and private storage are protected. Reviewing does not delete files.</p>
                <div data-cleanup-results hidden>
                    <div class="storage-cleanup-summary" data-cleanup-summary></div>
                    <div class="storage-cleanup-groups" data-cleanup-groups></div>
                    <div class="storage-cleanup-footer"><label><input type="checkbox" class="form-check-input me-2" data-cleanup-confirm>I reviewed the selected folders and have a separate database backup.</label><button type="button" class="btn btn-outline-danger" data-cleanup-delete disabled><i class="ti ti-trash me-2" aria-hidden="true"></i>Clean Selected Files</button></div>
                    <p class="text-secondary small mb-0 mt-2">Only accessible, reviewed files are included. Locked folders and changed files are skipped; empty folders may remain. This review expires after 15 minutes.</p>
                </div>
            </div>
        </section>
    @endif
    @if(auth()->user() && (auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('settings.manage') || auth()->user()->hasPermission('database-backups.download')))
        <section class="card storage-sync-card" data-storage-sync data-sync-phase="idle"
                 data-manifest-url="{{ route('database-backups.storage-sync.manifest') }}"
                 data-chunk-url="{{ route('database-backups.storage-sync.chunk') }}" aria-labelledby="storageSyncTitle">
            <div class="card-header storage-sync-heading">
                <div class="storage-sync-heading-icon"><svg class="storage-sync-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M20 10V7a2 2 0 0 0-2-2h-6l-2-2H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8M17 13v8m-3-3 3 3 3-3" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
                <div><h3 class="card-title" id="storageSyncTitle">Storage Sync to Local Computer</h3><p>Keep a direct copy of your server files. No ZIP files needed.</p></div>
                <span class="storage-sync-state" data-sync-state>Not connected</span>
            </div>
            <div class="card-body">
                <div class="storage-sync-grid">
                <div class="storage-sync-setup">
                <div class="storage-sync-direction"><span><i class="ti ti-server" aria-hidden="true"></i> Server storage</span><svg class="storage-sync-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 12h16m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg><span><i class="ti ti-device-desktop" aria-hidden="true"></i> This computer</span><small>One-way sync</small></div>
                <div class="storage-sync-destination"><svg class="storage-sync-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="18" height="13" rx="2"/><path d="M8 21h8m-4-5v5" stroke-linecap="round"/></svg><div><span class="storage-sync-label">Backup destination</span><code>D:\WIS_SIS_Backup\<strong>System_files_backup</strong></code><small data-sync-folder>No folder selected</small></div></div>
                <div class="storage-sync-actions">
                    <button type="button" class="btn btn-outline-primary" data-sync-choose><svg class="storage-sync-icon me-2" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 7V5a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z" stroke-linejoin="round"/></svg>Choose Backup Folder</button>
                    <button type="button" class="btn btn-primary" data-sync-start><svg class="storage-sync-icon me-2" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M20 7a9 9 0 0 0-15-2L2 8m0-6v6h6M4 17a9 9 0 0 0 15 2l3-3m0 6v-6h-6" stroke-linecap="round" stroke-linejoin="round"/></svg>Sync Storage to Local</button>
                    <button type="button" class="btn btn-outline-secondary" data-sync-cancel hidden>Stop Sync</button>
                </div>
                <p class="storage-sync-hint">Select the destination once and allow folder access. Keep this page open while syncing.</p>
                </div>
                <div class="storage-sync-activity">
                <div class="storage-sync-activity-title"><strong>Sync activity</strong><span data-sync-percent>Ready to set up</span></div>
                <progress class="storage-sync-progress" data-sync-progress max="100" value="0" aria-label="Storage sync progress"></progress>
                <div class="storage-sync-status" data-sync-status role="status" aria-live="polite">Choose your backup folder to begin. No ZIP files are created.</div>
                <div class="storage-sync-totals"><div><strong data-sync-downloaded>—</strong><span>Downloaded</span></div><div><strong data-sync-skipped>—</strong><span>Unchanged</span></div><div><strong data-sync-deleted>—</strong><span>Removed locally</span></div></div>
                <div class="storage-sync-last"><i class="ti ti-clock-check" aria-hidden="true"></i><span data-sync-last>No completed sync recorded in this folder.</span></div>
                </div>
                </div>
                <div class="storage-sync-rule"><svg class="storage-sync-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M12 3 3 7v5c0 5 9 9 9 9s9-4 9-9V7l-9-4Z" stroke-linejoin="round"/><path d="m8 12 3 3 5-6" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Server deletions remove synced local copies. <strong>Local edits or deletions never change the server.</strong></span></div>
                @if(config('backups.idrive_student_documents_sync'))<div class="alert alert-primary mt-3 mb-0"><i class="ti ti-cloud-check me-1" aria-hidden="true"></i> IDrive Student Documents are included and verified directly from cloud storage.</div>@endif
                @if(config('backups.idrive_student_photos_sync'))<div class="alert alert-primary mt-3 mb-0"><i class="ti ti-photo me-1" aria-hidden="true"></i> IDrive student photo copies are included and verified directly from cloud storage. Original photos remain available for reports and editing.</div>@endif
                <details class="storage-sync-details"><summary>What gets synced?</summary><p>Public and private uploads, imports and saved database backups keep their folder structure from <code>storage/app</code>. Generated reports, temporary files and local test tools are excluded. Unchanged files are skipped; unrelated local files are preserved. Names that conflict on Windows use distinct paths in <code>.wis-sync-conflicts</code>; original paths are recorded in <code>.wis-storage-sync.json</code>. Keep this mapping file with your backup for restoration. Use Chrome or Edge over HTTPS or localhost.</p><p class="mb-0">@if(config('backups.idrive_student_documents_sync'))<strong>IDrive document backup is enabled.</strong> Active Student Documents are read directly from IDrive and verified into <code>idrive-documents/student-documents</code> in your backup folder. Test and staging objects are excluded. If cloud verification fails, sync stops before local deletions.@else IDrive document backup is not enabled. Server copies of pilot documents are included with private uploads.@endif</p></details>
            </div>
        </section>
    @endif
    <section class="card database-storage-card" aria-labelledby="databaseStorageTitle" data-storage-usage data-usage-url="{{ route('database-backups.storage-usage') }}">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="card-title mb-1 d-flex flex-wrap align-items-center gap-2" id="databaseStorageTitle"><span><i class="ti ti-server-2 me-2" aria-hidden="true"></i>Server Storage</span><span class="badge bg-blue-lt storage-provider-badge">DigitalOcean</span></h3>
                    <p class="text-secondary mb-0">Storage available on the server disk containing this system.</p>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" data-storage-usage-refresh><i class="ti ti-refresh me-1" aria-hidden="true"></i>Calculate File Usage</button>
            </div>
            @if($storageUsage['total'] > 0)
                <div class="database-storage-progress mb-3">
                    <div class="progress" role="progressbar" aria-label="Server storage used" aria-valuenow="{{ $storageUsage['used_percent'] }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" style="width: {{ min(100, $storageUsage['used_percent']) }}%"></div>
                    </div>
                    <div class="d-flex justify-content-between gap-3 mt-2 text-secondary small">
                        <span>{{ $storageUsage['used_percent'] }}% used</span>
                        <span>{{ $formatStorageSize($storageUsage['used']) }} of {{ $formatStorageSize($storageUsage['total']) }}</span>
                    </div>
                </div>
            @endif
            <div class="database-storage-stats">
                <div><span>Available</span><strong>{{ $formatStorageSize($storageUsage['available']) }}</strong><small>Space that can still be used</small></div>
                <div><span>Server Used</span><strong>{{ $formatStorageSize($storageUsage['used']) }}</strong><small>System, database, logs and files</small></div>
                <div><span>Application Files</span><strong data-storage-usage-bytes>{{ $storageUsage['application_bytes'] !== null ? $formatStorageSize($storageUsage['application_bytes']) : 'Not calculated' }}</strong><small data-storage-usage-files>{{ $storageUsage['application_files'] !== null ? number_format($storageUsage['application_files']).' files in storage/app' : 'Calculate when needed' }}</small></div>
                <div><span>Database Backups</span><strong>{{ $formatStorageSize($storageUsage['backup_bytes']) }}</strong><small>{{ number_format($storageUsage['backup_files']) }} backup file(s)</small></div>
            </div>
            <p class="small text-secondary mt-3 mb-0" data-storage-usage-status role="status">{{ !empty($storageUsage['measured_at']) ? 'File usage last calculated: '.\Carbon\Carbon::parse($storageUsage['measured_at'])->timezone('Asia/Phnom_Penh')->format('d-M-Y H:i') : 'Server capacity is live. File usage is calculated on request to keep this page fast.' }}</p>
        </div>
    </section>
    <section class="card database-storage-card idrive-storage-card" data-idrive-storage-usage
             data-usage-url="{{ route('database-backups.idrive-storage-usage') }}" aria-labelledby="idriveStorageTitle">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div>
                    <h3 class="card-title mb-1 d-flex flex-wrap align-items-center gap-2" id="idriveStorageTitle"><span><i class="ti ti-cloud me-2" aria-hidden="true"></i>Cloud Storage</span><span class="badge bg-cyan-lt storage-provider-badge">IDrive e2</span></h3>
                    <p class="text-secondary mb-0">Files stored in this system's IDrive e2 bucket, including retained upload history.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-idrive-usage-refresh @disabled(!$idriveStorage['configured'])><i class="ti ti-refresh me-1" aria-hidden="true"></i>Calculate Cloud Usage</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-idrive-usage-stop hidden>Stop</button>
                </div>
            </div>
            <div class="database-storage-progress mb-3" data-idrive-usage-progress @if($idriveStorage['used_percent'] === null) hidden @endif>
                <div class="progress" role="progressbar" aria-label="IDrive configured bucket limit used" aria-valuenow="{{ min(100, $idriveStorage['used_percent'] ?? 0) }}" aria-valuemin="0" aria-valuemax="100" data-idrive-usage-progressbar>
                    <div class="progress-bar" style="width: {{ min(100, $idriveStorage['used_percent'] ?? 0) }}%" data-idrive-usage-fill></div>
                </div>
                <div class="small text-secondary mt-2" data-idrive-usage-percent>{{ $idriveStorage['used_percent'] }}% of configured bucket limit</div>
            </div>
            <div class="database-storage-stats">
                <div><span>Bucket Used</span><strong data-idrive-usage-bytes>{{ $idriveStorage['bytes'] !== null ? $formatStorageSize($idriveStorage['bytes']) : 'Not calculated' }}</strong><small>Current objects in this bucket</small></div>
                <div><span>Available</span><strong data-idrive-usage-available>{{ $idriveStorage['available'] !== null ? $formatStorageSize($idriveStorage['available']) : 'Not reported' }}</strong><small>Based on a configured bucket limit</small></div>
                <div><span>Stored Objects</span><strong data-idrive-usage-objects>{{ $idriveStorage['objects'] !== null ? number_format($idriveStorage['objects']) : 'Not calculated' }}</strong><small>Files and retained upload history</small></div>
                <div><span>Configured Bucket Limit</span><strong data-idrive-usage-limit>{{ $idriveStorage['limit'] !== null ? $formatStorageSize($idriveStorage['limit']) : 'Not set' }}</strong><small>Check IDrive for your account's capacity</small></div>
            </div>
            <p class="small text-secondary mt-3 mb-0" data-idrive-usage-status role="status" aria-live="polite">@if(!$idriveStorage['configured']) IDrive storage is not configured. @elseif($idriveStorage['measured_at']) Cloud usage last calculated: {{ \Carbon\Carbon::parse($idriveStorage['measured_at'])->timezone('Asia/Bangkok')->format('d-M-Y H:i') }}. @else Calculate cloud usage when needed. No cloud scan runs when opening this page. @endif</p>
            <p class="small text-secondary mt-2 mb-0">Bucket usage covers current objects. Account-wide billing and older object versions may differ. Files are counted without downloading or changing them.</p>
        </div>
    </section>
    <div class="alert alert-info database-backup-notice"><i class="ti ti-info-circle me-2"></i><span>Backups contain sensitive school data and are stored
        privately in <code>storage/app/private/backups</code>. Download a copy to another secure computer or drive.</span></div>
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <section class="card database-backup-section" aria-labelledby="databaseFilesTitle">
    <header class="card-header database-backup-section-heading">
        <div class="database-backup-header-copy"><h3 class="card-title" id="databaseFilesTitle">Database Backup Files</h3><p>New backups are stored as compressed ZIP files to save space. SQL downloads remain available.</p></div>
        <div class="database-backup-header-actions">
            <span class="badge database-backup-count">{{ number_format($backups->count()) }} saved</span>
            @if(auth()->user() && (auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('settings.manage') || auth()->user()->hasPermission('database-backups.create')))
                <form method="POST" action="{{ route('database-backups.create') }}">@csrf<button type="submit" class="btn btn-light"><i class="ti ti-database-export me-2" aria-hidden="true"></i>Create Database Backup</button></form>
            @endif
        </div>
    </header>
    <div class="database-backup-table-card database-backup-list-card">
        <div class="table-responsive">
            <table class="table table-vcenter card-table database-backup-table">
                <thead>
                    <tr>
                        <th>Backup File</th>
                        <th>Created</th>
                        <th>Size</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($backups as $backup)
                        <tr>
                            <td><i class="ti {{ str_ends_with($backup['filename'], '.zip') ? 'ti-file-zip' : 'ti-file-database' }} me-2" aria-hidden="true"></i>{{ $backup['filename'] }} <span class="badge bg-blue-lt ms-1">{{ str_ends_with($backup['filename'], '.zip') ? 'ZIP' : 'SQL' }}</span></td>
                            <td>{{ \Carbon\Carbon::createFromTimestamp($backup['modified'])->timezone('Asia/Phnom_Penh')->format('Y-m-d H:i:s') }}</td>
                            <td>{{ number_format($backup['size'] / 1048576, 2) }} MB</td>
                            <td class="text-end"><a class="btn btn-sm btn-primary" href="{{ route('database-backups.download', ['filename'=>$backup['filename'],'format'=>'zip']) }}"><i class="ti ti-file-zip me-1" aria-hidden="true"></i>Download ZIP</a> <a class="btn btn-sm btn-outline-primary"
                                    href="{{ route('database-backups.download', ['filename'=>$backup['filename'],'format'=>'sql']) }}"><i
                                        class="ti ti-download"></i> SQL</a>
                                <form class="d-inline" method="POST"
                                    action="{{ route('database-backups.delete', $backup['filename']) }}"
                                    data-database-backup-delete-form>@csrf @method('DELETE')<button
                                        class="btn btn-sm btn-outline-danger"><i class="ti ti-trash me-1"></i><span>Delete</span></button></form>
                            </td>
                        </tr>
                    @empty<tr>
                            <td colspan="4" class="text-center text-secondary py-4">No database backups created yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="database-backup-mobile-list">
        @forelse($backups as $backup)
            <article class="card database-backup-mobile-card">
                <div class="database-backup-mobile-title"><i class="ti {{ str_ends_with($backup['filename'], '.zip') ? 'ti-file-zip' : 'ti-file-database' }}" aria-hidden="true"></i><span>{{ $backup['filename'] }} <span class="badge bg-blue-lt">{{ str_ends_with($backup['filename'], '.zip') ? 'ZIP' : 'SQL' }}</span></span></div>
                <div class="database-backup-mobile-meta">
                    <div><span>Created</span><strong>{{ \Carbon\Carbon::createFromTimestamp($backup['modified'])->timezone('Asia/Phnom_Penh')->format('Y-m-d H:i:s') }}</strong></div>
                    <div><span>Size</span><strong>{{ number_format($backup['size'] / 1048576, 2) }} MB</strong></div>
                </div>
                <div class="database-backup-mobile-actions">
                    <a class="btn btn-primary" href="{{ route('database-backups.download', ['filename'=>$backup['filename'],'format'=>'zip']) }}"><i class="ti ti-file-zip me-1" aria-hidden="true"></i>Download ZIP</a>
                    <a class="btn btn-outline-primary" href="{{ route('database-backups.download', ['filename'=>$backup['filename'],'format'=>'sql']) }}"><i class="ti ti-download me-1"></i>SQL</a>
                                    <form method="POST" action="{{ route('database-backups.delete', $backup['filename']) }}" data-database-backup-delete-form>@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit"><i class="ti ti-trash me-1"></i>Delete</button></form>
                </div>
            </article>
        @empty
            <div class="card database-backup-mobile-card text-center text-secondary">No database backups created yet.</div>
        @endforelse
    </div>
    </section>
    <div class="card backup-reminder-card">
        <div class="card-body">
            <h3 class="card-title">Backup reminder</h3>
            <p class="text-secondary mb-0">A database backup does not include uploaded logos, photos, or documents. Use
                <strong>Storage Sync to Local Computer</strong> above to copy uploaded files and saved database backups to your local backup folder.</p>
        </div>
    </div>
    </div>
@endsection
@vite('resources/js/databaseBackups.js')
@vite('resources/css/pages/database-backups.css')
