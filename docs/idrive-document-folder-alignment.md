# Use matching public folders for active Student Documents

## Scope

This step extends the successful folder-copy test to **active Student Documents**.
It supports old cloud paths and new `public/student-documents/...` paths together.
Private object ACLs remain in force. It does not alter the photo copy/delivery layout,
other modules, `FILESYSTEM_DISK`, or the `public`/`local` disk roots.

## Deploy and preview existing records

Deploy the command, updated services/model/config and new migration, then run:

```bash
cd /var/www/wis_school_system
php artisan migrate --force
php artisan config:cache
php artisan student-documents:align-folders
```

No frontend build is required. Without IDs the command previews up to 10 active cloud
documents using older keys. It makes no cloud requests or database updates. Its table
shows current and proposed keys. For documents previously migrated from public storage,
the target is `public/{legacy_public_path}`. This reuses the original filenames copied
by `idrive:copy-folders`. A cloud-only pilot upload has no legacy public filename, so
its target is its existing UUID key with `public/` prepended.

After reviewing the table, select one document first:

```bash
php artisan student-documents:align-folders --id=2 --copy
```

Use actual IDs from the preview; repeat `--id` for up to 10 selections. Before switching
each record, the service reads and SHA-256 verifies the cloud source, copies or verifies
the target object, and copies or verifies its private local fallback. A differing target
or fallback stops alignment; existing contents are never overwritten. It then rechecks
the record inside a locked database transaction and saves the new paths plus
`previous_storage_locations` history.

Previous cloud keys, previous local fallback files and original public files are retained.
No cleanup is inferred from a successful switch. A failed run can leave verified target
objects/fallbacks, which are reused by retry. Earlier selected records may have completed;
rerunning already aligned IDs is safe. Conflicting/missing/deleted records are rejected.
Unselected documents keep their current paths. Keep an independent database backup.

Test View/Download after the first alignment, then align remaining reviewed records.
An application delete later removes only its current cloud key/fallback via the existing
cleanup mechanism; retained previous copies require separately reviewed retention work.

## Enable matching folders for future uploads

Keep `STUDENT_DOCUMENT_STORAGE=idrive_documents` and existing credentials. Set:

```dotenv
STUDENT_DOCUMENT_CLOUD_LAYOUT=folders
```

Then run `php artisan config:cache`. New Student Documents and Enrollment document
uploads use private cloud keys `public/student-documents/{uuid}.{extension}`. Original
uploaded display names still live in `original_filename`; storage filenames remain
generated to prevent collisions. The local fallback stays private under
`storage/app/private/idrive-student-documents`. This does not mirror confidential new
cloud uploads into publicly served server storage. Summer School's separate attachment
uploader remains on its previous local storage flow.

Returning this setting to `legacy` only changes the layout of future cloud uploads.
Both layouts remain readable; it does not reverse aligned database records. The new
history migration refuses rollback if it would discard saved previous locations.

## Local-folder backup and restore shape

Run local-folder sync after alignment. Older unaligned keys continue under
`idrive-documents/student-documents/...`. New/aligned keys are backed up under
`public/student-documents/...` (or `public/student_documents/...` for that original
directory), matching the key relative to `storage/app`.

If a retained physical public original occupies the same backup path, the sync service
requires matching byte counts and chunk hashes, then uses the verified **cloud source**
for that single destination. A mismatch stops scanning before local writes/deletions.
Unchanged matching files may be skipped locally, but both complete server/cloud scans
still verify the source. Server fallback files remain included at their private paths.

As paths change, a successful final scan may remove the previously owned local copy
under `idrive-documents/` after the matching public backup is complete. It does not
remove the retained old cloud object. The existing server identity, cloud bucket scope
and `.wis-storage-sync.json` remain compatible; no folder reset is necessary.

Copying the backed-up `public` and `private` folders into a restored `storage/app`
recreates those filesystem paths. It does **not** change a record whose disk is still
IDrive: restoring the application also needs the database, cloud credentials/objects,
and configuration. Reverting records to local disks is not provided by this command.
Restore and verify a selected aligned document before later server-space cleanup.
