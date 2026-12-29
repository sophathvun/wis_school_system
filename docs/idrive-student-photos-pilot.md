# WIS student photo cloud-copy pilot

For large collections, use the [resumable bulk copy command](idrive-student-photos-bulk.md)
instead of entering batches manually.

## Scope and current delivery

This phase creates private, verified copies of WIS student photos in IDrive while
retaining the existing `tb_student.photo_path` and public file. All current screen
photos, editing, ID cards and PDF reports continue to use the local original. This is
a **cloud-copy and backup pilot**, not a completed cloud-delivery cutover or disk-space
cleanup. No photo URLs change and no original files are removed by this feature.

GEP-only student photos, examination-specific photos, staff photos and WMI participant
photos are separate storage workflows and are not included. Existing GEP/report flows
that reuse a WIS public photo continue to work because its path remains intact.

Cloud copies use `student-photos/{source-path-hash}/{content-sha256}.{extension}` in the
configured IDrive bucket. Mapping records in `student_photo_cloud_copies` retain the
original public path, content hash, size, MIME type and object key. JPEG, PNG and WebP
are supported up to 5 MiB. Copies are verified by reading back their exact bytes.
Keep the database backup with the file backup to retain names and source mappings.

## Deploy and preview an existing photo

Deploy all changes, run the migration, and build the frontend as usual. The new Blade
backup status does not need a new JavaScript protocol; the existing scope checks also
handle the new photo source.

```bash
cd /var/www/wis_school_system
php artisan migrate --force
php artisan config:cache
php artisan view:clear
php artisan student-photos:copy-idrive
```

The command previews the first 10 WIS student records with photo paths, showing both
**Record ID** (internal database ID) and **Student ID** (school identifier). It makes
no IDrive requests and changes nothing. A missing, unsupported, linked, redirected or
oversized source stops review. Correct that source or select another explicit record.
Use the Record ID column with `--record-id`; these are not the printed school IDs.

For subsequent batches, preview after the last reviewed Record ID, for example:

```bash
php artisan student-photos:copy-idrive --after-id=49334
```

Each preview prints the next cursor command. `--after-id` is preview-only and cannot
be combined with `--copy` or `--record-id`. It does not check cloud completion; finish
or explicitly revisit each reviewed batch before advancing the cursor.

For a selected record, replacing 123 with a real Record ID:

```bash
php artisan student-photos:copy-idrive --record-id=123
php artisan student-photos:copy-idrive --record-id=123 --copy
```

Copying requires explicit IDs, at most 10 per command. The entire batch is reviewed
before remote copying. Each completed object is read back and hash verified, then its
mapping is saved after a row-locked recheck of the student's current photo and bytes.
Rerunning verifies the existing copy without uploading again. Changed photo content
creates another version. Older versions are intentionally retained. No bucket-wide
listing or deletion is performed. A failure can leave an untracked content-addressed
object; rerunning that same photo reuses and verifies it. Do not delete such objects
without checking the mapping and other references.

## Enable copying future photo changes

After a selected photo passes, add to the live `.env`:

```dotenv
STUDENT_PHOTO_CLOUD_COPY=true
STORAGE_SYNC_IDRIVE_PHOTOS=true
```

Keep existing `IDRIVE_*` credentials and `STORAGE_SYNC_IDRIVE_DOCUMENTS=true`. Run:

```bash
php artisan config:cache
php artisan view:clear
```

The WIS `Student` model schedules a synchronous best-effort copy after committing
photo-path changes. This covers ordinary Enrollment photo uploads/edits, WIS bulk-photo
imports and Summer School when they save WIS Student models. It does not catch raw SQL
updates, file changes made in place without saving a changed path, `saveQuietly`, or
separate GEP/exam/staff models. No background queue worker is required. A provider outage
does not undo a committed enrollment or remove its usable public photo. The warning
`Student photo cloud copy needs retry` records the internal student ID. Retry explicitly
with `student-photos:copy-idrive --record-id=... --copy`; no automatic retry is scheduled.
Enrollment saves may wait for cloud calls to finish, including configured provider
timeouts. Monitor this before enabling during a busy enrollment period.

## Backup and restore check

Run Storage Sync to Local in Database Backups after copying. The new scope is added to
the current backup folder without changing its server identity. Photo copies appear as:

```text
System_files_backup/idrive-photos/student-photos/{path-hash}/{content-hash}.webp
```

The extension can also be `.jpg` or `.png`. All recorded versions are included so replacing
a student photo does not silently remove the previous cloud backup. Reads come directly
from IDrive, verify complete hashes, and stop sync on missing/corrupt copies. This does
not fall back to public files. Existing server copies are backed up under their normal
paths too. Do not create a physical `storage/app/idrive-photos` folder; it is a reserved
virtual destination. Two full cloud scans per sync add read traffic and time.

Keep `.wis-storage-sync.json` and the database backup. Restore a sample to a separate
folder, compare hashes with the original and open it before planning any cutover.
Once the photo scope has been recorded in the local sync folder, disabling it stops sync
before writes/deletions. Restore the same configuration to continue, as for cloud documents.

## Next cutover work

[Matching photo folder paths](idrive-photo-folder-alignment.md) can now be enabled
separately for future copies, with reviewed alignment of existing mappings. This keeps
original filenames under `public/student_photos` while retaining old cloud objects.

An optional [interactive screen delivery pilot](idrive-student-photo-delivery.md) now
adds signed authenticated IDrive delivery with local fallback for the main WIS student
screens. It is independently disabled by default. It does not convert report/public
photo consumers or authorize removal of originals.

This preserves existing display and report behavior by using the originals, rather than
claiming those consumers already read from IDrive. A later phase must convert photo URL
delivery, authenticated/report image loading, editor source reads, export rendering and
all direct public-path consumers. It also needs a queue/reconciliation policy, retention
rules for old versions, provider-outage tests and a verified restore procedure before
local originals can be removed. Monitor free-trial usage: historical versions consume space.

Turning `STUDENT_PHOTO_CLOUD_COPY=false` stops future copy attempts and does not remove
existing files. Keep `STORAGE_SYNC_IDRIVE_PHOTOS=true` to back up already copied versions.
The migration refuses to discard nonempty mapping data during rollback.
