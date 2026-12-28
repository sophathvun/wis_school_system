# Migrate selected existing Student Documents

The live pilot and a local byte-for-byte restoration test have passed. This command
converts explicit existing Student Document records, keeping their public originals.
It does not migrate photos, WMI uploads, certificates, or arbitrary storage folders.
It also does not reuse the earlier `wis-sis-staging` objects.

## Deploy and preview

Deploy the command, services, model change and migration, then run:

```bash
cd /var/www/wis_school_system
php artisan migrate --force
php artisan student-documents:migrate-idrive
```

No frontend build or change to the upload switch is required. Without IDs, this shows
the first 10 active legacy records. It reads and hashes local files only. Missing,
unreadable, linked, redirected and oversized sources stop preflight. File types are
checked again before remote copying. Supported types match the document uploader:
PDF, JPEG, PNG, DOC and DOCX, at most 20 MiB each.

Choose one document ID from the preview. For example, if ID 123 appears:

```bash
php artisan student-documents:migrate-idrive --id=123
php artisan student-documents:migrate-idrive --id=123 --copy
```

Replace 123 with an actual selected ID. `--copy` requires explicit IDs, at most 10 per
run (up to 200 MiB of source data). Repeat `--id` for additional records. Review bucket
capacity first: originals, local fallback mirrors and cloud objects coexist. This step
does not free server space. No automatic full migration is scheduled.

## Verification and retry

The service snapshots a source file, verifies it against the reviewed hash, writes a
private cloud copy and private local fallback, and verifies both. Under a database row
lock it rechecks the original path and bytes before switching the record. The record
retains `legacy_public_path` and `cloud_migrated_at`. These fields preserve provenance;
the database backup must include them. Original filename and document ID stay unchanged.

Check View and Download in the existing application after each batch. Run local-folder
backup again: migrated records now appear under `idrive-documents/student-documents`,
with their mirror and original files still included at their server paths.

Rerunning an already-cloud ID skips it without another upload. If a batch stops,
earlier records may have completed; rerun the same IDs to continue. A failed database
switch triggers best-effort cleanup of the new generated objects, leaving the original
record and public file intact. Provider failures during cleanup require administrator
review of the generated path in the warning log, as with ordinary pilot uploads.

Turning `STUDENT_DOCUMENT_STORAGE` back to `public` affects new uploads only; migrated
records continue to use their recorded cloud location. This command does not provide
a reverse-migration operation. Keep the cloud configuration and tracking fields.

Deleting a migrated document through the application removes its cloud object and
private mirror with the existing cleanup workflow. Its retained public original remains
for this migration phase, including the pre-existing public URL's accessibility. Retaining
originals is not an access-revocation mechanism. Plan later original cleanup separately;
do not remove original directories until backup/restore and module checks are complete.
