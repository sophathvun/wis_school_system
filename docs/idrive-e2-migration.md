# IDrive e2 staged migration

## Current stage

The connection trial has passed on the live server. The staging tool copies a small,
explicit selection into private staging objects. This is **preparation**, not a
production storage switch. The application continues to read, upload and delete
files using its existing disks. No database records or original files change.

An optional [Student Documents pilot](idrive-student-documents-pilot.md) is now available
for new uploads. It is disabled by default and requires its database migration before
enabling. Staging and this pilot are independent: staged objects do not become document
records automatically.

Do not change `FILESYSTEM_DISK` or point `public` / `local` at S3. The audit found:

| Area | Existing storage dependency | Required before switching |
| --- | --- | --- |
| Student Documents | Explicit `public` upload, view, download and delete | Track a storage disk per document; preserve legacy reads and campus permissions |
| Student photos and enrollment | Public URLs plus local image processing | Remote delivery plus temporary local files for image processing |
| Discipline / Counselling documents | `local` disk and `response()->file(path(...))` | Authenticated streamed responses and per-record disk tracking |
| GEP photo reports | Local paths supplied to PDF renderer | Download selected remote images to temporary report files |
| Grade skipping | Both disks, streamed documents, embedded PDF image bytes | Route all reads and writes consistently; keep PDF temporary work local |
| WMI, G9, G12 certificates and other reports | Templates, images and temporary PDF files | Separate durable uploads from disposable rendering files |
| Local-folder sync | Scans `storage/app` only | Include a verified cloud manifest and cloud downloads before removing local originals |

Reference consumers include `StudentDocumentController`, `StudentEnrollmentController`,
`StudentSupportController`, `GepStudentPhotoReportController`,
`StudentSkippingGradeController`, `SkippingGradeDocumentStorage`, and `StorageSyncService`.
This is an initial dependency review; each module needs a full read/write/delete and
export audit when it is converted. A staging copy alone does not free server disk space.

## Deploy and preview a small selection

Deploy the staging service, command, and updated filesystem configuration. No migration
or frontend build is needed for this command. On the live server:

```bash
cd /var/www/wis_school_system
php artisan config:cache
php artisan help idrive:stage-storage
```

Choose an existing file or small folder relative to `storage/app/public`. For example,
the committee image previously shown on the server can be previewed with:

```bash
php artisan idrive:stage-storage public --path=images/wmi-examination-committee.png
```

The default is a read-only local scan: **no IDrive requests**. Review the file count,
bytes and hashes. Relative paths use forward slashes. For private storage, use `local`
with paths relative to `storage/app/private`. Repeat `--path` for multiple selections.
Root selections, traversal, linked/redirected paths, unsupported disks, unreadable files,
and batches exceeding 1,000 files or 250 MiB are rejected. The entire selection is
validated before any upload. Start with a non-sensitive image, not a whole school folder.

## Copy and verify

After reviewing the preview, run the same selection with `--copy`:

```bash
php artisan idrive:stage-storage public --path=images/wmi-examination-committee.png --copy
```

Files are streamed privately to `wis-sis-staging/v1/` using hashed source paths and
content hashes. Each file is read back and SHA-256 verified. Memory is bounded; one
temporary local snapshot is used at a time and closed afterward. Allow free temporary
disk space at least equal to the largest selected file. No full bucket listing is used.

The command never deletes objects or changes existing application files. Unrelated
bucket objects are untouched. A changed source version gets a different object key;
older staged versions remain. Rerun the same selection after interruption: existing
objects are read back and verified, and only missing objects are uploaded. A corrupt
existing object stops the command rather than being silently overwritten. A failed
copy may leave staged objects; the error is not proof that nothing was uploaded.

For a private audit report, add `--json` and redirect stdout to a file outside public
web storage. A successful copy report includes source paths, hashes, object keys and
verification totals. Paths may contain school information. The report contains no
credentials. Preserve this mapping with any copied data; staged object names are hashes.
Preview and copy each rescan current source files; if files change between commands,
the copy report reflects the later selection. This tool does not freeze a live folder.

The 250 MiB limit is per run, not a bucket quota. Repeated batches and retained versions
consume the trial allowance. Check the IDrive console's usage before each batch.

## Before production cutover

1. Convert one module first (Student Documents is a contained candidate). Add per-record
   disk tracking, keep legacy reads, stream private view/download responses, and test
   upload/view/download/delete with current permissions. Keep uploads locally mirrored
   during the pilot and test provider-outage behavior.
2. Provide an administrator review screen for batch progress, verified totals and
   per-file failures. Persist a migration ledger and handle writes occurring during migration.
3. Add IDrive objects to the local-folder backup, keeping its one-way behavior. Test
   remote failures, restore and deletion handling before using it for school records.
4. Verify record counts, complete byte hashes, private access, report rendering and
   restores. Keep a documented rollback route and independent backup.
5. Only after those checks, plan removal of verified server originals as a separate,
   reviewed operation. Never remove originals merely because staging succeeded.

The free trial can exercise these steps on small batches. It is not a capacity commitment
for a complete migration. Confirm actual upload size and the chosen plan before cutover.
