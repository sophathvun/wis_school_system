# Store all retained uploads in IDrive

## Choose the next module for local-space cleanup

`php artisan idrive:upload-folder-usage --top=20` prints the largest retained upload
folders, file counts and local MiB. It only measures file sizes and compares recorded
receipt sizes; it makes no IDrive requests, hashes no content, and changes no files or
records. Matching size/receipts do not prove current cloud availability or unchanged
content. This is prioritization evidence, not a deletion list. Runtime exclusions and
quarantine outside storage/app are excluded. Each candidate module still needs complete
reader/editor/report migration, fresh hashes/cloud checks, independent backup and a
reviewed cleanup plan before any local file removal.

The `idrive:sync-uploads` worker archives retained files under `storage/app/public`
and `storage/app/private`. It covers photos, documents, chat/media, GEP, national exams,
grade-skipping documents, WMI uploads, branding, signatures, receipts, supporting files
and other files retained under those roots. Direct native file writes are covered too.
The 872 photos without current WIS photo references are included. Existing files are
included in the initial sync; files added later are picked up on later passes.

This is asynchronous cloud storage with local working copies. New files are initially
accepted locally; they reach IDrive after a successful worker pass. Existing reports,
PDFs, image editors and processing jobs still read local files. The worker does not
change their paths, permissions or URLs, does not free server disk space and does not
make all modules cloud-only. Student Documents and WIS student photos retain their
existing direct cloud-copy/delivery flows as well. Do not change `FILESYSTEM_DISK`.

## Deploy, preview, then run

Deploy PHP, config, command, migration and `routes/console.php`; no frontend build.

Automatic upload sync is disabled: there is no `idrive:sync-uploads` scheduler
entry, even if an older environment still sets `IDRIVE_UPLOADS_SYNC=true`.
Each inventory pass hashes retained local files and can compete with web requests.
Use the commands below only for an intentional manual archive run, preferably off peak.
Direct Student Document uploads and module cloud reads keep their existing settings.
Files written only to local storage are no longer automatically archived by this worker.
Keep the Laravel scheduler cron running for attendance, reminders and other tasks.

On the live server, pull the committed change and clear cached configuration:

```bash
cd /var/www/wis_school_system
git pull --ff-only origin main
sudo -u www-data /usr/bin/php artisan config:clear
sudo -u www-data /usr/bin/php artisan schedule:list
```

Confirm that `idrive:sync-uploads` is absent from the schedule. A previously started
run can finish; removing the schedule does not terminate an active process.
Check external cron or service definitions separately if the command still starts.

```bash
cd /var/www/wis_school_system
php artisan migrate --force
php artisan config:cache
php artisan idrive:sync-uploads
php artisan idrive:sync-uploads --copy --limit=100
```

The preview scans all retained files, hashes their local bytes, compares successful
receipts, and prints counts plus the first 20 pending paths. It makes no IDrive
requests or filesystem changes. It requires the receipts migration and existing
`IDRIVE_*` credentials, region, endpoint and bucket. It does not enumerate the bucket.

Copying handles at most the specified pending files per invocation (default 250).
Repeat the same command after interruption or failure. Successful files get a database
receipt only after exact streamed cloud read-back hash/size verification; matching
receipts are skipped on later passes. The source remains intact, and a source edited
during a copy is detected and retried. Later scans always start at the beginning, so
older records with new edits are included. This uses bounded memory and temporary disk
space for one file snapshot at a time; allow enough temporary space for the largest file.

Cloud key examples:

```text
storage/app/public/student_photos/name.webp -> public/student_photos/name.webp
storage/app/public/chat/attachments/a.pdf  -> public/chat/attachments/a.pdf
storage/app/private/grade-skipping/a.pdf   -> private/grade-skipping/a.pdf
```

All objects are private, including the `public/` prefix. A matching existing object is
read back and reused. A conflicting object without this worker's matching receipt is
refused. For changes to an object this worker owns, the old cloud bytes must match the
prior receipt, and are retained and verified under
`wis-sis-upload-history/{path-sha256}/{old-content-sha256}` before replacement. The
current object is then written/read back and the receipt updated. If the remote write
fails after replacement starts, the receipt is not advanced: a subsequent conflict may
require manual review using the retained history. No silent overwrite of unknown files.

The worker never deletes local or cloud files. Files deleted by other modules remain
in this archive until a separately implemented retention/purge procedure; this is not
an automatic cloud deletion mirror. Receipts/history do not replace the database backup.
Cloud history is not currently downloaded by browser local-folder sync, whose source is
current retained local files plus existing cloud photo/document mappings. Retain cloud
history and database backups for recovery.

## Automatic future uploads

After the initial copy test succeeds, set on the live server:

```dotenv
IDRIVE_UPLOADS_SYNC=true
```

Run `php artisan config:cache`. Check `crontab -l` for the existing Laravel scheduler.
If there is no scheduler entry, add **one** entry with `crontab -e`:

```cron
* * * * * cd /var/www/wis_school_system && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use the PHP executable path installed on that server (`which php`). Do not duplicate an
existing scheduler entry. Keep running as the established application scheduler user;
it needs read access to retained files, write access to Laravel cache/logs, and the
private `idrive-upload-sync` lock folder. The task selects up to 100 pending files every
minute. A backlog may require many passes; cloud arrival is not guaranteed within one
minute. Only one worker should run against this source/bucket. A file lock and scheduler
overlap lock prevent concurrent invocations on this server.

For a manual bulk run while the scheduler is active, use
`sudo -u www-data /usr/bin/php artisan idrive:sync-uploads --copy --limit=100000 --wait=120`.
It waits up to 120 seconds for the current scheduled worker to release its file lock.
If the wait expires, retry the same command; never delete the lock file or kill a
working scheduled copy. Scheduled invocations remain nonblocking and report contention
without copying. Other inventory failures report the stage, including directory access,
configuration or source traversal, without exposing provider exception details.

Check scheduled failures in Laravel logs (`IDrive upload sync file failed` / inventory
stopped). Run `php artisan idrive:sync-uploads` for remaining pending/failure counts.
Failures return a nonzero exit code and are retried on later runs; repeated source or
destination conflicts need attention. A matching receipt means the cloud copy was
previously verified; it does not continuously check whether someone changed/deleted the
object directly in the provider console. Keep the existing cloud verification/local
backup process as well. No automatic server-original deletion is enabled.

## Exclusions

`config/idrive_uploads.php` lists excluded runtime environments, temporary processing
folders, local test restore files, locks and progress journals. These are not uploaded
school records. Rebuildable AI environments are excluded; retained AI models are included.
Files outside `storage/app/public` and `storage/app/private` (application source, `.env`,
vendor dependencies, logs, OS temporary reports and tools) are not archived. New upload
modules must use one of the two retained roots. Symbolic links stop inventory for review.

This rollout is complete only when the live initial inventory reports zero pending
files/failures, the scheduler has been confirmed, and representative new uploads from
multiple modules appear in IDrive and still open/edit/download in the application.
