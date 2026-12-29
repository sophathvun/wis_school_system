# G12 national-exam documents: cloud readiness

## Reviewed local removal

Deploy `app/Services/G12DocumentLocalCleanup.php` and `app/Console/Commands/CleanupG12LocalDocuments.php`. First verify compatibility with the saved complete exact-path preview, without deleting anything:

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:cleanup-local-documents --through-id=6173
```

The record count, local file count, bytes and fingerprint must match the earlier complete preview. The initial reviewed live totals were 3,845 records, 7,686 files and 1,377,095,733 bytes. Later changes must be reviewed instead of accepting different totals automatically.

The command defaults to read-only. Actual removal additionally requires `--delete`, the exact complete review fingerprint in `--confirm`, exact `--expect-files` and `--expect-bytes`, and `--backup-confirmed`. That acknowledgement means the independent backup is restorable and prior reference results and their filename-only/external-reference limitations have been reviewed. The earlier fingerprint is not a saved executable plan: the cleanup rebuilds and verifies the entire plan and compares it before removal. The general sync configuration, receipt migration and enabled G12 cloud reader are required.

The removal service serializes its own runs, verifies the selected ID set before the first unlink, locks each document during its final fresh local/cloud check, verifies local bytes again before each unlink and removes only the exact master/thumbnail paths in that review. It does not delete directories, IDrive objects, upload receipts, database mappings, portraits, independent backups, untracked files or quarantine copies. IDs above the reviewed upper bound are retained. The prior pilot restore remains separate; it does not restore bulk cleanup files.

A private `storage/idrive-g12-local-cleanup/{uuid}/plan.json` records every mapping/path/hash and the review identity before removal. `events.jsonl` is flushed for each removal intent and completion. The console prints that journal path. These files are outside `storage/app`, so the general upload worker and browser backup do not enumerate them. A failed or interrupted run can have partial local removals: database transactions cannot undo filesystem unlinks. Do not blindly rerun a failed operation. Inspect the journal and exact path existence, and restore needed paths from `Before_IDrive_Cleanup` or a separately verified recovery copy. An intent without completion after a crash needs manual inspection. No bulk restore command is provided.

Keep the independent backup and logs. Once local copies are removed, IDrive outages or receipt failures can prevent viewing/downloading until local files are restored. Retest thumbnail, full JPG preview and both download formats after removal. Live edits and new rows are not a frozen snapshot; fresh validation stops detected conflicts but does not replace application-level coordination or external-reference review. Reported bytes represent file contents, not guaranteed filesystem block reclamation.

## Exact read-only local cleanup preview

After byte verification and reference review, deploy `app/Console/Commands/PreviewG12DocumentCleanup.php`. It uses the already deployed `G12ExamDocumentQuarantine` and `G12ExamDocumentReader` services for fresh verification without moving files. Run the complete previously verified live range and retain the output:

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:preview-local-cleanup --all --through-id=6173 2>&1 | tee "storage/logs/g12-cleanup-preview-$(date +%Y%m%d-%H%M%S).log"
```

The ID upper bound is specific to the reviewed live installation. The command processes 100 records at a time, printing exact local master/thumbnail paths, bytes, hashes and totals. Without `--all`, it previews at most `--limit=100` records and prints a continuation. It stops on shared G12 paths, missing or changed local/cloud bytes, missing receipts, disabled cloud serving or changed mappings. Partial output after a failure is not a completed plan.

The review fingerprint binds the storage scope, database identity, range, selected mappings and verified file rows. It is not a deletion token or a persisted executable plan. No preview files, manifests, receipts or database records are written by the command itself (the optional shell `tee` stores console output). There is no delete option. The preview is not a frozen snapshot or a scan of every physical file: untracked folder contents, portraits, quarantine recovery copies and backups are excluded. New IDs above 6173 and edits after verification require separate fresh checks. Earlier folder-reference results do not cover filename-only/external links. Review those limitations and the exact output before implementing any later cleanup.

## Database folder-reference review

Deploy `app/Console/Commands/AuditG12DocumentReferences.php`. It uses the existing `app/Services/StudentDocumentReferenceAudit.php` bounded scanner, which must also be present on the server.

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:audit-document-references
```

Save all output segments and follow the exact printed continuation table/cursor. The scanner reads text/JSON columns in batches of 100 rows, with a 30-second cooperative budget between database reads. A single slow query can exceed that budget. No database values are printed, only matching table/column counts. Expected `tb_g12_exam_file.path/thumbnail_path` and `idrive_upload_receipts.object_key` mappings are reported separately; all other matching columns are potential dependencies requiring review. A possible dependency returns failure. Incomplete segments without dependencies return success and print a continuation: success alone does not mean the entire scan is complete. Normal queue/cache/session/security tables are excluded by the shared scanner.

This search matches the literal folder name `g12_national_exam_documents` in database text/JSON. It does not resolve filename-only references, binary/encoded data, external systems, dynamically assembled paths or application code. Results can change while the live database is updated. Keep all local files and backups; a separate exact cleanup inventory with fresh checks is still required. The command has no move/delete option.

## Resumable verification across all document records

After the pilot and workflow checks, deploy the updated `AuditG12ExamIdriveFiles.php` and run:

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:audit-idrive-files --batch --limit=100
```

Each run freshly verifies up to 100 non-portrait records and their thumbnails, using bounded cloud reads. Save every batch output. Run the exact printed continuation with its `--after-id` and preserved `--through-id` upper bound. A failed batch prints no continuation: resolve failures and rerun the same batch before advancing. Keep the printed storage scope consistent throughout. The last batch reports the end of that ID range, not a whole-collection certificate. There is no persistent audit ledger or frozen snapshot: retain all earlier results, and recheck edits and new records added during or after the audit. No local files are moved or deleted. Reference review and a fresh exact cleanup plan remain necessary.

The general upload sync archives this module under `private/g12_national_exam_documents/` in IDrive. Receipts and matching sizes alone do not establish fresh cloud health or permit removal of local files.

## Step 1: verify a small sample

Deploy `app/Console/Commands/AuditG12ExamIdriveFiles.php`, then run from the project directory:

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:audit-idrive-files --limit=10
```

For a specific **G12 file record ID**, use `--id=123`. This is neither a student ID nor an exam record ID. At most ten file records may be selected. Each selected master and available thumbnail is checked independently: local metadata/bytes, upload receipt, and freshly streamed cloud bytes. Thumbnails have no model hash, so the receipt supplies their expected hash. No files or database records are changed. Remote errors are reported without provider details.

Keep the output for selecting a pilot. This is a sample, not verification of the whole folder, a reference audit, or deletion approval. The command excludes portraits in `stuimages_g12_national_exam` and rejects paths outside the document folder.

## Step 2: enable authenticated cloud reading, retaining local files

Deploy `app/Services/G12ExamDocumentReader.php`, `app/Http/Controllers/G12NationalExamController.php`, and `config/g12_exam_storage.php`. Set `G12_EXAM_DOCUMENT_CLOUD_SERVE=true` in the live environment and clear cached config using `sudo -u www-data /usr/bin/php artisan config:clear`.

Existing controller authorization still applies before every read. Document masters, thumbnails and JPG conversion now try IDrive first. The reader requires a receipt in the current storage scope, matching model size (and master hash), then verifies the complete cloud size and SHA-256 before sending bytes. No signed object URLs are exposed. Remote verification errors fall back to the existing local file; new uploads continue to work locally until the general sync creates their receipts. Setting the flag to false and clearing config restores local reading. No migration or frontend build is required.

Test a certificate thumbnail, full JPG preview, original download and JPG download with the local files retained first. This confirms the enabled delivery path works, but does not prove cloud-only delivery because fallback remains available.

## Remaining work before cleanup

`G12NationalExamFiles` creates local uploads and thumbnails. Certificate renaming can now prepare local copies from freshly verified IDrive sources if the original local files are absent. With cloud serving enabled, renamed masters and thumbnails are uploaded and read back through the general sync before their database mappings change. Original cloud objects remain available. Candidate lists and reports separately read local portraits, which must remain available. This change does not automatically remove files or make all G12 storage cloud-only.

## Step 3: reversible cloud-only pilot

Deploy the updated `app/Services/G12ExamDocumentReader.php` together with `app/Services/G12ExamDocumentQuarantine.php` and `app/Console/Commands/StageG12ExamDocument.php`. Preview the verified pilot (file 457, exam record 95 on the live installation):

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:stage-local-document --id=457
```

Once the preview identifies the intended master and thumbnail, stage that pair:

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:stage-local-document --id=457 --stage
```

Staging locks the file record, verifies fresh cloud bytes without local fallback, rejects shared G12 paths, and rechecks local bytes before moving them. Recovery copies and a manifest live at `storage/idrive-g12-document-quarantine/{run-uuid}/`, outside `storage/app`. The general upload worker and browser backup do not enumerate that directory. A manifest is written before either move so an interrupted run can be restored. Nothing is permanently deleted and no disk space is freed. The copies must be on the same filesystem for atomic moves.

Save the exact printed restore command. Test only thumbnail, full preview, original download and JPG download for this pilot, using a fresh browser reload to avoid cached thumbnails. Do not rename, replace or delete this pilot while it is staged: changed mappings require manual recovery review. Restore with the printed UUID:

```sh
sudo -u www-data /usr/bin/php artisan g12-exams:stage-local-document --restore=RUN_UUID
```

Restoration verifies saved size/hash and the current mapping, refuses conflicting destinations, and supports partial/interrupted and repeated restores. It requires the same configured storage scope but does not need to read IDrive. Local parent directories must still exist. If staging fails after creating a manifest, retain it and restore that run before trying another stage. Cloud copies, database mappings and upload receipts are unchanged.

Keep the independent `Before_IDrive_Cleanup` backup and existing student-document recovery quarantine. Broader cleanup requires its own fresh verification, reference review, and exact reviewed plan. Editing/renaming workflows still require separate cloud-only review before any wider G12 cleanup.

## Step 4: workflow review and rename compatibility

Deploy the updated `app/Services/RenameG12CertificateFiles.php`. Preview only:

```sh
sudo -u www-data /usr/bin/php artisan g12:rename-certificate-files --academic-year=2025-2026
```

Do not add `--apply` until the actual changes and blockers have been reviewed. When cloud serving is enabled the general receipt migration and sync configuration are required. An apply operation must successfully verify each new cloud object before updating its database path. Cloud outages or unknown conflicting destinations block the rename. Old cloud objects are never deleted, including on rollback. Prepared new objects may remain after rollback; retained cloud objects need separate reference review before any future cleanup. The existing recovery mapping records old/new paths and whether each source was local or IDrive. Local working copies are prepared for renamed files; this operation is not disk cleanup.

Workflow findings:

- New certificate uploads create unique version directories and local thumbnails. They remain readable locally while awaiting the scheduled archive sync.
- Re-uploading identical optimized bytes reuses the existing file record; this works when that record's bytes are cloud-only.
- Uploading different bytes creates another file record and preserves the older version. The `replace` flag does not purge certificate versions. Portrait replacement is a separate local workflow.
- Collection receipts also create versioned certificate files. Database rollback cleanup removes only newly created local files; this change adds no cloud writes inside upload transactions.
- No G12 document-delete route/action was found in the reviewed application. No new delete action has been added.
- The reviewed certificate readers are the authenticated thumbnail, original and JPG endpoints. Candidate reports use separate portrait paths and remain outside document cleanup scope.

Automated checks cover cloud-only rename, fresh verification of new mappings, blocked corrupt sources, rollback on destination conflict, repeated uploads, new version fallback before sync, and preservation of older cloud versions. These checks and a successful one-document pilot do not certify every stored file or external reference; a full bounded inventory/reference review is still required before bulk cleanup.
