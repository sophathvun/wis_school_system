## Before you start

Open **Administrator → Database Backups**. Access is available to super administrators, access-settings managers, or users with the appropriate backup permissions. Creating, downloading, and deleting have their own permission checks.

Database backup files contain sensitive school data. Keep downloaded copies in an approved secure location.

## Review storage

Check the storage information, existing backup count, dates, and file sizes. Confirm that sufficient storage is available before creating a new backup.

Server capacity loads immediately. **Application Files** shows the last calculated total, or **Not calculated**. Click **Calculate File Usage** to update it without reloading the page. This scan can take time on a large server; opening or refreshing the page never starts it automatically. The calculation time is shown beneath the storage card.

## Create a backup

1. Choose **Create Database Backup**.
2. Wait for the outcome message.
3. Review the newly created ZIP file in the backup list. It contains one SQL dump.
4. Check its filename, timestamp, and size.

If backup creation fails, read the displayed error and ask the server administrator to investigate it. Confirm the success message and completed file before relying on the backup.

Large databases can take several minutes. The dump timeout defaults to 30 minutes and can be configured with `DB_BACKUP_TIMEOUT` (seconds). The server administrator must also allow sufficient time in PHP-FPM and the web server or proxy, or run `php artisan database:backup` from the server terminal to avoid HTTP request limits. Refresh Laravel's configuration cache after changing this setting.

New dumps are written to a temporary `.sql.partial` file, compressed, and verified against the original SQL contents. Only a completed, verified ZIP appears in the backup list. The temporary SQL and partial archive are removed afterward, leaving only the ZIP on the server. Failed attempts clean up temporary files and preserve existing backups. The PHP ZIP extension and sufficient working space for the temporary SQL and archive are required. Existing SQL backups are preserved; they are not automatically converted or deleted.

## Download a copy

Use **Download** for the intended backup. Keep an approved copy on another secure computer or drive, as the page recommends. A server-only copy may be unavailable if the server itself fails.

Choose **Download ZIP** to download the stored archive directly, or **SQL** to stream the SQL dump from it without storing another uncompressed copy on the server. For older SQL backups, ZIP download still compresses a temporary archive and removes it after streaming; the existing SQL stays unchanged. Extract the SQL file from a ZIP before restoring. ZIP storage reduces retained backup space; compression and verification happen during backup creation, never while opening the page.

An SQL database backup should not be assumed to include every uploaded student photo, certificate file, or server configuration. Coordinate a complete recovery plan with the server administrator when those files are also required.

## Delete an old backup

Verify the file and confirm that the retention plan allows deletion before using **Delete**. This removes the selected backup file; it is not an operation for deleting current student records.

## Sync storage to your local computer

Before the first sync, administrators can use **Review & Clean Storage**. Reviewing is read-only and runs only when clicked. It lists the size/count of eligible files in explicitly approved temporary and testing folders, with file previews and folder selection. Files modified in the last 48 hours and the newest three completed SQL/ZIP backups are preserved. Old partial backups may also be proposed. Public uploads and private business documents/imports are outside the cleanup scope; an unfamiliar folder is never selected simply because its name contains "test" or "temp".

Select the folders to clean, check the separate-backup confirmation, and choose **Clean Selected Files**. The confirmation shows the reviewed count and size before permanently deleting those files from the server. Reviews expire after 15 minutes and can be used only once by the same administrator. Changed/new files and backups that now fall within the newest three are skipped. Empty folders are left in place. Refresh afterward to update the backup list. Actions and totals are logged; reviewing and cleanup are restricted to super administrators or settings managers.

This cleanup does not run automatically when opening the page or starting sync. On a previously synced destination, later syncs mirror server deletions for tracked files. Keep your independent database copy outside the sync destination.

Open **Administrator → Database Backups → Storage Sync to Local Computer** in Chrome or Edge over HTTPS (localhost also works).

1. Create `D:\WIS_SIS_Backup\System_files_backup` on the computer that will hold the backup.
2. Click **Choose Backup Folder**, select that folder, and allow read/write access. The browser remembers the selection on this computer; it may ask for permission again later. Browsers do not expose the full path, so verify the destination yourself in the folder picker.
3. Click **Sync Storage to Local** and keep the page open until it reports completion. The first run copies all included files; later runs download only files whose contents differ. **Stop Sync** stops the run; click Sync again to resume.

Files keep their paths relative to `storage/app`: for example, `public/student_photos/...` and `private/wmi/...`. Public and private uploaded files, imports, and saved database backups are included. Generated report/PDF work directories, temporary downloads and local QA/browser tools are excluded by `storage_sync_exclude` in `config/backups.php`. This is a file backup, not a copy of application source, `.env`, or the live database. Use **Backup Now** for a fresh database dump before syncing if you also need the latest database.

This is one-way **server → local**. Local edits/deletions never change the server. A locally deleted file is downloaded again if it still exists on the server. Server-deleted files are removed locally only if previously recorded by this sync. Unrelated local files are preserved; empty directories may remain. The hidden `.wis-storage-sync.json` records ownership and the last completed run: keep it with the backup. Do not reuse one destination for different servers.

Linux may contain names such as `Logo.png` and `logo.png` that conflict on Windows. Sync preserves both: conflicting files use unique hashed filenames in `.wis-sync-conflicts`, with their original server paths and local destinations recorded in `.wis-storage-sync.json`. The same mapping is reused on later runs, including updates and deletions. Existing sync state upgrades automatically. Keep the state file when restoring; use its `paths` map to restore mapped files to their exact original server names on Linux. Server filenames are never renamed by sync.

Each file is checked in bounded chunks, including content verification after download. Existing files are committed only after their download completes. Before local deletions, a second full scan must match the first complete server listing. Failed scans/downloads, changed listings and expired sessions stop the run without beginning the deletion phase. Completed downloads remain available for the next run. A changing server may require another run to finish.

Keep this folder dedicated to the mirror: previously synced files may be overwritten or removed to match the server. No ZIP, local installed service, upload, or server deletion endpoint is used. Browsers without the directory-access API cannot perform this action.

## Restore planning

The current page provides creation, download, and deletion actions. It does not provide a restore wizard. Restoration should be planned and performed by the authorized server administrator with a verified backup and an appropriate recovery procedure.

No backup is created or restored by opening this guide.
