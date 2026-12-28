# IDrive Student Documents to local-folder backup

## Enable after deployment

Deploy the PHP changes, configuration, Blade views and newly built frontend assets
together. The Student Documents pilot migration must already be installed. No further
database migration is required. Build with `npm ci` and `npm run build` as usual.

In the live `.env`, add:

```dotenv
STORAGE_SYNC_IDRIVE_DOCUMENTS=true
```

Then run:

```bash
cd /var/www/wis_school_system
php artisan config:cache
php artisan view:clear
```

Keep the `IDRIVE_*` connection settings and `idrive_documents` disk configured. This
backup setting is independent of `STUDENT_DOCUMENT_STORAGE`: switching future uploads
back to public does not disable backup of cloud documents already in the database.

Open Administrator -> Database Backups and refresh with Ctrl+F5. The sync card shows
that IDrive Student Documents are included. Choose the existing
`D:\WIS_SIS_Backup\System_files_backup` folder and click **Sync Storage to Local**.
Keep the page open. The backup extends the same server identity and preserves existing
local destinations; a separate folder is not required for this upgrade.

## Included files

The usual server files are copied as before. Active database records with
`storage_disk = idrive_documents` are additionally downloaded **directly from IDrive** to:

```text
System_files_backup/
  idrive-documents/
    student-documents/
      {uuid}.pdf
      {uuid}.png
```

The `idrive-documents` prefix is reserved for this virtual source. A real server file
with that top-level name stops the scan to avoid ambiguity. Private server mirrors
remain included under their normal server paths; during the pilot, the local backup
therefore contains both mirror and direct-cloud copies. Keep a database backup and
`.wis-storage-sync.json` with these files to retain document names and record mappings.

This is **Student Documents backup**, not a whole-bucket mirror. Connection-test files,
staged migration objects, orphaned uploads and soft-deleted document records are excluded.
No remote object listing, upload, update or deletion is performed by sync.

## Verification and deletion behavior

Each full scan reads cloud contents in bounded chunks, checks the complete byte count
and SHA-256 against the document record, and supplies individual chunk hashes. Browser
downloads are checked again before being committed. Unchanged local files skip download.
Cloud chunks never fall back to the server mirror: missing/corrupt/unreadable cloud files
fail the scan or download, ensuring that this test exercises IDrive itself.

The complete source is scanned again before owned local deletions. A failure or change
stops deletion. If a document is deleted through the application, a successful sync
removes its previously owned cloud backup copy locally. Deleting/editing that local
copy never changes the server or IDrive; the next sync restores active records.
Unrelated local files remain untouched. A direct manual deletion of an active object
in the IDrive console is treated as an error, not as permission to delete its local backup.

Every scan reads all active cloud documents to verify them. Two scans per sync add
cloud reads and time proportional to cloud document size even if local files are unchanged.
The Database Backups page itself does not trigger these scans. On the free trial,
start with a small number of documents and review storage/transfer usage in IDrive.

## Browser-rejected filenames

The photo-AI Python environment (`private/student-photo-ai/venv`), its `numba-cache`
and temporary work folder are excluded. They contain rebuildable application libraries,
including DLLs that Safe Browsing can block even after a filename change. Actual uploaded
photos and the AI model are still included. Server files are not removed. Previously
copied runtime files are left locally in place; incomplete runtime backups need not be
completed. Recreate the Python environment using `scripts/student-photo-ai/setup.py`
when restoring the application. Do not disable browser protection to copy these libraries.

If Chrome or Edge rejects a filename with `Name is not allowed`, sync stores those
bytes as `.wis-sync-conflicts/{source-path-hash}.wis-backup`. This inert filename is
only a backup representation: the original server name and destination remain recorded
in `.wis-storage-sync.json`. Keep that mapping file. Restoring such files requires an
explicit rename to the recorded original path in an appropriate restore location.
Normal files keep their current names. Sync does not rename or delete the server files.

After deploying the updated frontend, refresh with Ctrl+F5 and retry in the same folder.
Previously copied files are checked and skipped when unchanged. Do not clear the folder
or remove `.wis-storage-sync.json`. Other failures now identify the source and mapped
local path, so a remaining filename or permission problem can be diagnosed precisely.

## Configuration and rollback protection

The local state records a hash of the cloud bucket/endpoint/region identity. Once cloud
backup has been included, removing that source or changing its identity stops sync before
writes or deletions. Restore the previous configuration to continue, or choose a separate
backup location for a deliberately different source. Do not delete the mapping file to
bypass this guard.

Cloud manifests use protocol version 2 and cloud-enabled folder state uses version 3.
Older frontend assets reject them instead of applying local deletions they cannot check.
After rollback to old code, a cloud-enabled folder should therefore stop syncing; retain
the updated sync code to continue with that folder. Folder-name selection rules still
require `System_files_backup`.

This update retains all server originals and mirrors. It prepares direct-cloud backups;
it does not yet provide a bulk restore UI, migrate historical records, or remove server
copies to free space. Test restore of a sample file together with its database mapping
before planning server-copy removal.
