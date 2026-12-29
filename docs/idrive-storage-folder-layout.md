# Preserve Storage/Public and Storage/Private layout in IDrive

Use lowercase `public/` and `private/` object prefixes to match `storage/app/public`
and `storage/app/private`. For example:

```text
storage/app/public/student_photos/Student_Name.webp
    -> IDrive public/student_photos/Student_Name.webp
storage/app/private/backups/database.zip
    -> IDrive private/backups/database.zip
```

The word `public` is a folder label, not an access setting. All objects created by
this tool have private ACLs. Keep the bucket private. The tool uses the existing
IDrive test connection and does not change local/public disks or production routes.

## First copy

Deploy the command and updated staging service. No migration, frontend build or new
environment variable is required. Preview a small known folder:

```bash
cd /var/www/wis_school_system
php artisan idrive:copy-folders public --path=student-documents
```

Review the source path, IDrive object path, file count and bytes, then copy:

```bash
php artisan idrive:copy-folders public --path=student-documents --copy
```

The same folders and original filenames are used under `public/`. For a private
file, use `private` and a path relative to `storage/app/private`:

```bash
php artisan idrive:copy-folders private --path=backups/example.zip
```

Replace that example with a real reviewed filename. Some existing business files
have a second literal `private/` directory inside the local disk. Those files map
to `private/private/...` because that matches their actual server structure; this
tool does not silently flatten real directories.

Root selections, links, redirected paths, traversal and unreadable sources are
rejected. Limit each run to 1,000 files and 250 MiB. Select smaller subfolders/files
instead of the whole student photo directory. Rebuildable runtime environments
should not be selected; this explicit selection tool does not apply the browser
backup's exclusion configuration automatically.

## Integrity and existing data

The [active Student Document alignment](idrive-document-folder-alignment.md) now offers
a separate reviewed step to switch selected document records and future uploads to
matching paths. The copy tool below still only creates additional copies by itself.

The default command reads/hashes selected source files and makes no cloud requests.
`--copy` snapshots and streams each selected file, privately writes missing objects,
then reads them back and compares SHA-256. Matching existing objects are verified
and skipped. A differing existing object causes a stop instead of an overwrite.
No local or remote deletion is performed, and there is no automatic schedule or
deletion mirroring. A failed run may have copied earlier files. Retrying verifies
those copies. Provider errors are not printed with signed URLs or credentials.

This creates **additional folder-preserving copies**. It does not rename or replace
active `student-documents/`, `student-photos/`, `wis-sis-staging/` or connection-test
objects. Existing database mappings, cloud photo delivery and cloud backups continue
working. It is not yet the production upload layout: changing all ongoing upload
destinations and migrating those mappings is a separate step. Copies consume extra
trial capacity until that migration and retention work is complete.

## Restore shape

If exporting these object prefixes using a tool that preserves object keys, place
the resulting `public` and `private` folders under the target system's `storage/app`.
Review contents and back up the target before merging; copying over an existing
system can replace newer files. An S3 console's single-file Download may not retain
folder structure, so do not assume a browser download recreates every directory.

The existing browser local-folder backup already has server `public/` and `private/`
trees plus separate cloud copies under `idrive-documents` and `idrive-photos`. It does
not enumerate this new mirror prefix; its server originals remain included normally.
Do not copy `idrive-photos` directly onto `student_photos`: its older versioned names
require the mapping table in the database to recover original paths.

Restoring folders alone does not rewrite a database record's storage disk. Current
IDrive document records still require their cloud configuration. A complete restore
needs a matching database backup, storage configuration and file set, followed by
application access checks. Empty directories and operating-system permissions are
not preserved in object storage. Do not free server originals merely because this
copy succeeded.
