# Bulk student photo copy

## Compare completion counts

After the bulk run and local sync complete, run:

```bash
php artisan student-photos:audit-idrive
```

This is read-only and makes no IDrive requests. It hashes current local portraits and
compares path, hash, size and MIME with saved cloud mappings. It counts distinct current
paths separately from student records, historical mapping rows, local image files in
`student_photos/` and `students/`, and images not referenced by current WIS photo paths.
It shows at most 20 affected Record IDs/Student IDs for missing or invalid sources and
missing current mappings. It does not alter the bulk checkpoint. Folder images are
counted by extension, not independently decoded. Linked entries are excluded and counted.

An unreferenced image is not automatically obsolete: it may be historical or used by
another workflow. Never infer permission to delete it from this report. A matching cloud
mapping records previous verification, not a fresh cloud availability check. Run while
photo editing is quiet; this is a live comparison, not a locked snapshot.

## Copy and resume

Deploy `BulkCopyStudentPhotosToIdrive.php`. No migration or frontend build is needed.
Keep the existing photo cloud settings and `STUDENT_PHOTO_CLOUD_LAYOUT=folders`.

```bash
cd /var/www/wis_school_system
php artisan config:cache
php artisan student-photos:bulk-copy-idrive
php artisan student-photos:bulk-copy-idrive --copy
```

The first command previews the number of current WIS student records with photo paths,
without reading cloud objects or creating progress. This is a record count, not a count
of distinct filenames. The copy run includes all records up to its starting maximum ID,
including earlier manually copied records. Existing objects are read back and verified,
not uploaded again. Each photo uses the existing size, MIME, source-path, private-copy,
checksum and mapping-transaction checks. Local originals and previous cloud objects
remain. No bucket-wide listing or deletion occurs.

The command reads 100 records at a time but copies only one photo at a time, at most
5 MiB. Progress is printed per record. It can take a long time for thousands of photos;
keep the terminal connected. After a disconnect, Ctrl+C, source error or cloud failure:

```bash
php artisan student-photos:bulk-copy-idrive --copy --resume
```

Only one bulk invocation runs at a time on this server. On a stopped record, resolve the
source/cloud problem and resume; failures are not skipped. If an object was uploaded
before interruption, resume reuses it and verifies it. A different existing target is
never overwritten. A changed current portrait during copying stops that record.

Progress is atomically saved after each verified mapping in
`storage/app/private/idrive-photo-bulk/progress.json`. Do not delete or edit this file.
It contains counters, a high-water ID, the last completed ID and a configuration hash;
no credentials or photo bytes are stored. Database, source-root, URL, cloud configuration
(including credentials) or layout changes block resume until the original configuration
is restored. Do not deploy config changes during a run. The lock is local to this server;
do not run a second bulk copy from another server against the same bucket/database.

Local browser backup excludes `private/idrive-photo-bulk` before directory traversal.
This operational directory can be owned by the CLI user with restrictive permissions;
do not make it publicly readable or delete it to resolve a backup scan error. Existing
backup folder identity is preserved, and any previously backed-up progress files are
preserved locally rather than deleted. Database/cloud mappings remain in normal backups.

To process a bounded number in one invocation, use `--limit=500` with `--copy` and,
after the first invocation, `--resume`. The default `--limit=0` processes the remaining
run. A pause at this limit is successful but does not mean the whole run is complete.

The run uses a fixed upper Record ID. Students inserted later, photos added to older
records, and edits behind the saved cursor are outside its completion guarantee. Keep
automatic cloud copying enabled for normal new uploads/edits. After a long-running
copy, review any failed automatic copies separately. Resuming an already complete run
does not perform a new full audit. Deleted records or cleared photo paths are omitted;
the initial total may therefore differ from the final verified count.

After `Run complete`, test Enrollment display/editing for several students and run
Storage Sync to Local to completion using the existing backup folder. The browser
first hashes server files, then reads cloud photo mapping metadata in pages of 100,
showing `Reading IDrive photo index`. Portraits up to 4 MiB use the stored SHA-256
from their verified upload as their single chunk hash; no cloud read is needed to
list them. Larger historical portraits still require cloud reads for per-chunk hashes.
The browser hashes local files, skips matches and downloads only missing/changed files.
Every actual cloud download is still read back and checked against its stored hashes.
After local file checks, another complete listing must match before local cleanup.
The saved bulk-copy checkpoint is separate from this browser scan.

Routine sync is not a fresh availability/corruption audit of every unchanged cloud
object. A missing/corrupt cloud photo can go unnoticed if its matching local backup
already exists. For a separate read-only cloud health check, run
`php artisan student-photos:verify-cloud --limit=100`, then follow its next-batch command.
This reads full cloud bytes, changes no records and fails on unreadable/mismatching
objects. In-place edits to provider objects are not supported: use application uploads.

Deploy the updated PHP controller/services and run `npm run build` for the paged-scan
frontend. Hard-refresh the backup page after deployment. No database migration is
needed for paged scanning. Actual cloud downloads still verify exact bytes and do not fall back
to server originals. This does not imply that server disk space has been freed.
