## Before you start

Open **Administrator → Database Backups**. Access is available to super administrators, access-settings managers, or users with the appropriate backup permissions. Creating, downloading, and deleting have their own permission checks.

Database backup files contain sensitive school data. Keep downloaded copies in an approved secure location.

## Review storage

Check the storage information, existing backup count, dates, and file sizes. Confirm that sufficient storage is available before creating a new backup.

Server capacity loads immediately. **Application Files** shows the last calculated total, or **Not calculated**. Click **Calculate File Usage** to update it without reloading the page. This scan can take time on a large server; opening or refreshing the page never starts it automatically. The calculation time is shown beneath the storage card.

## Create a backup

1. Choose **Backup Now**.
2. Wait for the outcome message.
3. Review the newly created SQL file in the backup list.
4. Check its filename, timestamp, and size.

If backup creation fails, read the displayed error and ask the server administrator to investigate it. Do not assume that clicking Backup Now created a usable file without checking the result.

Large databases can take several minutes. The dump timeout defaults to 30 minutes and can be configured with `DB_BACKUP_TIMEOUT` (seconds). The server administrator must also allow sufficient time in PHP-FPM and the web server or proxy, or run `php artisan database:backup` from the server terminal to avoid HTTP request limits. Refresh Laravel's configuration cache after changing this setting.

New backups are written to a temporary `.partial` file and only appear as SQL downloads after the dump finishes successfully. Failed attempts remove their temporary file. SQL files left by older failed attempts may be incomplete; have the server administrator verify them before relying on them for recovery.

## Download a copy

Use **Download** for the intended backup. Keep an approved copy on another secure computer or drive, as the page recommends. A server-only copy may be unavailable if the server itself fails.

Choose **Download ZIP** to receive a compressed archive containing the SQL backup, or **SQL** for the original file. ZIP compression happens on the server and may take several minutes for large databases. The original SQL backup stays unchanged; the temporary archive is removed after streaming the download. The server requires the PHP ZIP extension and enough free disk space for the compressed archive. Extract the SQL file from the ZIP before restoring.

An SQL database backup should not be assumed to include every uploaded student photo, certificate file, or server configuration. Coordinate a complete recovery plan with the server administrator when those files are also required.

## Delete an old backup

Verify the file and confirm that the retention plan allows deletion before using **Delete**. This removes the selected backup file; it is not an operation for deleting current student records.

## Sync storage to your local computer

Open **Administrator → Database Backups → Storage Sync to Local Computer** in Chrome or Edge over HTTPS (localhost also works).

1. Create `D:\WIS_SIS_Backup\System_files_backup` on the computer that will hold the backup.
2. Click **Choose Backup Folder**, select that folder, and allow read/write access. The browser remembers the selection on this computer; it may ask for permission again later. Browsers do not expose the full path, so verify the destination yourself in the folder picker.
3. Click **Sync Storage to Local** and keep the page open until it reports completion. The first run copies all included files; later runs download only files whose contents differ. **Stop Sync** stops the run; click Sync again to resume.

Files keep their paths relative to `storage/app`: for example, `public/student_photos/...` and `private/wmi/...`. Public and private uploaded files, imports, and saved database backups are included. Generated report/PDF work directories, temporary downloads and local QA/browser tools are excluded by `storage_sync_exclude` in `config/backups.php`. This is a file backup, not a copy of application source, `.env`, or the live database. Use **Backup Now** for a fresh database dump before syncing if you also need the latest database.

This is one-way **server → local**. Local edits/deletions never change the server. A locally deleted file is downloaded again if it still exists on the server. Server-deleted files are removed locally only if previously recorded by this sync. Unrelated local files are preserved; empty directories may remain. The hidden `.wis-storage-sync.json` records ownership and the last completed run: keep it with the backup. Do not reuse one destination for different servers.

Each file is checked in bounded chunks, including content verification after download. Existing files are committed only after their download completes. Before local deletions, a second full scan must match the first complete server listing. Failed scans/downloads, changed listings and expired sessions stop the run without beginning the deletion phase. Completed downloads remain available for the next run. A changing server may require another run to finish.

Keep this folder dedicated to the mirror: previously synced files may be overwritten or removed to match the server. No ZIP, local installed service, upload, or server deletion endpoint is used. Browsers without the directory-access API cannot perform this action.

## Restore planning

The current page provides creation, download, and deletion actions. It does not provide a restore wizard. Restoration should be planned and performed by the authorized server administrator with a verified backup and an appropriate recovery procedure.

No backup is created or restored by opening this guide.
