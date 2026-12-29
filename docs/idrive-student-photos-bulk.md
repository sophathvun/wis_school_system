# Bulk student photo copy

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
Storage Sync to Local to completion using the existing backup folder. A large cloud
photo set makes the backup's verified cloud scan slower; this command does not change
that protocol or imply that server disk space has been freed.
