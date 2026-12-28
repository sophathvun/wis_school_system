# Student Documents: IDrive pilot

## Scope

New uploads from **Student Documents** and the **Student Enrollment document uploader**
can now use IDrive. They share `StudentDocumentController`. The default remains `public`.
Existing rows with no `storage_disk` continue using the public disk; no files are moved.
Summer School's separate enrollment attachment flow continues using public storage.
Photos, WMI files, certificates and other modules are outside this pilot.

Each cloud document records its disk, object path, SHA-256, size and private local mirror
path. Objects use `student-documents/{uuid}.{extension}` in the configured IDrive bucket,
separate from connection-test and staging prefixes. The mirror is under
`storage/app/private/idrive-student-documents/`. The bucket and objects must remain private.
Only authenticated view/download routes deliver files. Existing action permissions and
campus mutation rules apply; authorized reading remains across campuses as before.

## Deploy, then enable

Deploy all changed files, including the new migration and config files, before enabling:

```bash
cd /var/www/wis_school_system
php artisan migrate --force
php artisan config:cache
```

There is no frontend change or build requirement. Confirm the isolated IDrive test still
passes. In the live `.env`, add or change this single setting:

```dotenv
STUDENT_DOCUMENT_STORAGE=idrive_documents
```

Keep the existing `IDRIVE_*` credentials, endpoint, region and bucket settings. Do not
change `FILESYSTEM_DISK`, or the public/local disk definitions. Then run:

```bash
php artisan config:cache
```

This changes the destination of **all subsequent uploads through these two document
uploaders**, including attachments for real students. Test first with a small approved
sample and remove that document afterward. The code does not migrate old records or
point them at previously staged objects. Keep an eye on the free trial's total usage.

## Test in the application

1. Open Students -> Student Documents, or the document section in Student Enrollment.
2. Select an authorized student and upload a small PNG or PDF. No frontend changes are
   needed. Saving succeeds only after both remote and local copies match the SHA-256.
3. Use View and Download. Verify the file content. DOC/DOCX are downloaded as attachments;
   the browser does not supply a built-in Microsoft Word viewer.
4. Open an old document and confirm legacy access still works.
5. Test action permissions and a campus user who must not change another campus's files.
6. Delete the pilot document. Normal deletion removes the IDrive object and local mirror.

Cloud files are downloaded into a temporary snapshot and verified before delivery.
This bounds memory and avoids sending corrupted partial content. It adds one IDrive
read per view/download. If that read fails, the service uses the verified private local
mirror. If both copies fail verification, the response is a generic 503. Provider details
and credentials are not returned. Temporary disk space must accommodate the largest
document (upload limit remains 20 MiB). A stalled request may wait for the provider's
configured connection/read timeout before fallback.

## Deletions and outages

A cloud document is soft-deleted and marked for cleanup in the database first, so its
view/download routes stop working even when IDrive is down. If deleting the stored
copies fails, the UI reports that an administrator must retry file removal. Run:

```bash
php artisan student-documents:retry-cleanup
```

This command only retries already-deleted, pending cloud records. It never purges active
documents. It can be rerun safely. It is not scheduled automatically. A successful upload
followed by a failed database insert triggers best-effort object cleanup; if the provider
also fails during that cleanup, a warning records the generated path for administrator
review. Such uncommitted objects have no database record and are not included in the
deleted-record retry command. Review that exact generated object before manual removal.

## Rollback and local backup

To send future uploads back to the previous storage, set:

```dotenv
STUDENT_DOCUMENT_STORAGE=public
```

Then `php artisan config:cache`. Existing cloud documents continue using their recorded
disk and fallback. Keep IDrive credentials and code deployed while these records exist.
The migration refuses to remove storage tracking if any cloud rows exist, including
soft-deleted records. Reverting the setting is the supported pilot rollback.

The existing local-folder sync includes the private mirror directory (it is outside its
temporary-file exclusions), so these pilot documents are copied locally through the
current server-files backup. [Direct IDrive document backup](idrive-local-folder-backup.md)
can now be enabled separately to verify and copy cloud files into the same folder. Keep the
database backup with the file backup to preserve document mappings. Do not clean out
the mirror directory: it holds active uploaded documents, not disposable testing files.

This pilot deliberately retains a server copy and therefore **does not reduce server
disk usage yet**. Removing mirrors or migrating historical documents requires a later
verified cloud backup, restore test and separate cutover plan.
