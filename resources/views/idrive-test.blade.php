@extends('layouts.app')
@section('title', 'IDrive e2 Connection Test')
@section('content')
<div class="database-backups-page" data-idrive-test>
    <header class="backup-page-heading"><div><span class="backup-eyebrow">Administrator / Storage Trial</span><h2>IDrive e2 Connection Test</h2><p>Test private sample uploads before planning a migration.</p></div><a href="{{ route('database-backups.index') }}" class="btn btn-outline-primary">Back to Backups</a></header>
    <section class="card storage-sync-card">
        <div class="card-header"><h3 class="card-title">IDrive e2 · Isolated Test Connection</h3></div>
        <div class="card-body">
            <div class="database-storage-stats">
                <div><span>Bucket</span><strong style="font-size:1rem">{{ $bucket }}</strong><small>Private test files only</small></div>
                <div><span>Region</span><strong style="font-size:1rem">{{ $region }}</strong><small>Singapore trial</small></div>
                <div><span>Credentials</span><strong style="font-size:1rem">{{ $configured ? 'Configured' : 'Not configured' }}</strong><small>Keys stay on the server</small></div>
                <div><span>S3 adapter</span><strong style="font-size:1rem">{{ $adapterInstalled ? 'Installed' : 'Install required' }}</strong><small>Existing upload storage stays unchanged</small></div>
            </div>
            <p class="text-secondary mt-3">Start with the connection check. It creates a small private test object, reads it back to verify its contents, and deletes it.</p>
            <form data-idrive-form action="{{ route('idrive-test.probe') }}" method="POST">@csrf<button class="btn btn-primary" @disabled(!$configured || !$adapterInstalled)>Test Connection</button></form>
        </div>
    </section>
    <section class="card"><div class="card-body">
        <h3 class="card-title">Upload a Sample Image or PDF</h3><p class="text-secondary small">Up to 10 MB per file, maximum 5 test files per administrator. Use sample files without student information. Delete them after testing.</p>
        <form data-idrive-form method="POST" action="{{ route('idrive-test.upload') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-center">@csrf
            <input class="form-control" style="max-width:440px" type="file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" required aria-label="Sample image or PDF" @disabled(!$configured || !$adapterInstalled)>
            <button class="btn btn-primary" @disabled(!$configured || !$adapterInstalled)>Upload &amp; Verify</button>
        </form>
        <div class="mt-3" role="status" aria-live="polite" data-idrive-status>No test has run on this page yet.</div>
        <div class="mt-3 d-grid gap-2">
        @forelse($files as $file)
            <article class="border rounded-3 p-3 d-flex flex-wrap gap-3 align-items-center justify-content-between">
                <div style="min-width:0;overflow-wrap:anywhere"><strong>{{ $file['name'] }}</strong><div class="text-secondary small">{{ number_format($file['size']/1024, 1) }} KB · Private</div></div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('idrive-test.download', $file['id']) }}" target="_blank" rel="noopener">View</a>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('idrive-test.download', ['id'=>$file['id'], 'download'=>1]) }}">Download</a>
                    <form data-idrive-form method="POST" action="{{ route('idrive-test.delete', $file['id']) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove Test File</button></form>
                </div>
            </article>
        @empty <p class="text-secondary small mb-0">No tracked test files. No school files have been migrated.</p>
        @endforelse
        </div>
        <p class="text-secondary small mt-3 mb-0">Test files use <code>wis-sis-connection-tests/</code> in the bucket. Tracking is kept for 30 days; if the server cache is cleared, remove leftover test files from that folder in the IDrive console. Local-folder backup can include active IDrive Student Documents when enabled; these connection-test files are excluded.</p>
    </div></section>
</div>
@endsection
@vite('resources/js/databaseBackups.js')
@vite('resources/css/pages/database-backups.css')
