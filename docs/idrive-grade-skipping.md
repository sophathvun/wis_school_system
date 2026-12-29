# Grade-skipping IDrive readiness

## First step: physical inventory and fresh verification

Deploy `app/Console/Commands/AuditGradeSkippingIdriveFiles.php`, then run:

```sh
sudo -u www-data /usr/bin/php artisan grade-skipping:audit-idrive-files --all
```

The command reports local grade-skipping subfolder sizes and freshly stream-verifies retained physical files against their general upload receipts and IDrive objects. `--limit=10` without `--all` checks only a sample after inventorying the folder. Files above 256 MiB need separate review; cloud reads are capped at the expected size plus one byte. No files or database records are changed. This is a physical-file audit, not a database mapping audit: it cannot report documents referenced in the database but absent locally. Passing verification does not approve deletion or establish that existing readers use IDrive.

## Reader and workflow findings

- `StudentSkippingGrade.supporting_documents` is a JSON collection, while `signed_request_path` tracks the signed request. The controller's `attachment` and signed-request endpoints currently require local files.
- `SkippingGradeDocumentStorage` optimizes/uploads local documents and organizes approved documents into local reference-number folders, copying before changing database pointers and deleting old local paths after commit.
- `SkippingGradeDocumentArchiveService` prepares and builds ZIPs from local attachments and signed requests. It has its own retention, verified-backup, deletion and restore lifecycle. That module's archive actions must not be confused with IDrive local-copy cleanup.
- Approval settings, copied signatures/stamps and workflow signer snapshots are local files used in approvals and reports. These must stay available until their readers and copy workflows are reviewed.
- Archive ZIPs and restore uploads also live under `grade-skipping`; their space cannot be classified as disposable supporting-document copies without reviewing archive records and state.

Keep all local grade-skipping files and the independent backup. Select the next pilot only after reviewing the subfolder breakdown and mapping a document to its request record. Cloud delivery, organization, approval reports and archive build/delete/restore require their own compatibility checks before quarantine or cleanup. No grade-skipping reader has been changed in this step.

## Approval signature/stamp cloud reading

The live breakdown was 672 approval image copies (354.07 MiB), two settings files (1.05 MiB), and one attachment (0.57 MiB). Focus first on the immutable per-request approval snapshots, rather than migrating the entire folder.

Deploy `app/Services/GradeSkippingApprovalImages.php`, the updated `app/Http/Controllers/StudentSkippingGradeController.php`, and `config/grade_skipping_storage.php`. Add to the live environment:

```dotenv
GRADE_SKIPPING_APPROVAL_CLOUD_SERVE=true
```

Then clear config:

```sh
sudo -u www-data /usr/bin/php artisan config:clear
```

The already-authorized approval print and share endpoints now read signature/stamp snapshot images through this service. It limits cloud reads to `grade-skipping/approvals/{request-id}/{filename}` belonging to that request's selected snapshot field. A receipt in the current scope supplies the expected SHA-256 and size, because the snapshot itself has no hash. The complete cloud bytes are verified, capped at 20 MiB, and validated as PNG/JPEG/WebP before being embedded as a data URL. No cloud object URL or provider error is exposed. A failed read falls back to the existing local copy. When cloud serving is disabled, local behavior is preserved.

Settings images, sequential workflow signer copies, uploads, archive operations and approval creation remain local. Brand new approval snapshot copies work locally until the scheduled general sync verifies them and creates receipts. This change does not migrate attachments or authorize local cleanup.

With all local copies still present, test several approved requests' approval print pages and share/download-image flow. Inspect that both signature and stamp appear. A successful test at this stage does not prove cloud-only delivery because fallback is still available. A later pilot must identify a request, freshly verify both mapped images, quarantine them reversibly, and retest before any bulk cleanup. Do not delete settings, workflow signer images, attachments, archives or untracked files based on this update.

## Reversible approval image pilot

Deploy `app/Services/GradeSkippingApprovalQuarantine.php` and `app/Console/Commands/StageGradeSkippingApprovalImages.php`. Live pilot request 554 has reference `SG2728-554`; its `student_id=53582` is an internal student record ID, not the school-facing student ID. The preview displays the school ID stored in `student_snapshot` if present.

```sh
sudo -u www-data /usr/bin/php artisan grade-skipping:stage-approval-images --id=554
```

Preview verifies both mapped images against fresh cloud bytes and local hashes, limits paths to that request's `grade-skipping/approvals/{id}/` directory and rejects shared approval/workflow-signer references from other requests, including soft-deleted ones. It writes nothing.

After reviewing the exact pair, stage only this request:

```sh
sudo -u www-data /usr/bin/php artisan grade-skipping:stage-approval-images --id=554 --stage
```

Save the printed restore UUID/command. The command locks the request, rechecks image bytes/mapping, and moves the two copies to `storage/idrive-grade-skipping-approval-quarantine/{uuid}/` on the same filesystem. A private manifest is written before either move for interrupted-run recovery. Recovery is outside `storage/app`, so general/browser upload inventories do not include it. No bytes are permanently deleted and no disk space is freed. Settings, working signer copies, attachments, other requests, database snapshots and cloud objects remain unchanged.

Freshly reload this request's approval print and share/image-export pages and verify both signature and stamp. Do not correct, replace or delete the pilot while staged. Then restore using the exact printed command:

```sh
sudo -u www-data /usr/bin/php artisan grade-skipping:stage-approval-images --restore=RUN_UUID
```

Restore validates the current request snapshot/storage scope and saved size/hash, prechecks both destinations, refuses conflicting files and supports partial/repeated restores. Parent directories must still exist. A changed/deleted request or tampered recovery data requires manual review. Restoring needs the same configured storage scope but does not read IDrive. Keep the independent backup and recovery manifest. A successful pilot is not a cross-module reference audit or approval for bulk cleanup.

## Exact local approval-image cleanup

The user explicitly selected all 672 local approval images for removal, retaining IDrive and the independent backup. Deploy `app/Services/GradeSkippingApprovalCleanup.php` and `app/Console/Commands/CleanupGradeSkippingApprovalImages.php`. Run the read-only exact-path preview first:

```sh
sudo -u www-data /usr/bin/php artisan grade-skipping:cleanup-approval-images
```

The service inventories every physical file under `private/grade-skipping/approvals/` and requires complete coverage by approved, non-deleted request signature/stamp snapshot mappings. It freshly verifies each pair through the existing quarantine reviewer and cloud-only image reader. Shared paths, soft-deleted/unapproved owners, unmapped images, missing local mates, invalid paths or failed receipt/cloud verification block the entire plan. It does not silently discard historical/orphan files to reach the requested count. If physical coverage is not complete, inspect the reported owners before deciding how those files should be handled. The read-only preview writes no journal or database data.

The completed preview prints each path, size/hash, request count, file count, exact bytes and a fingerprint binding scope/database/current snapshots/file rows. Deletion requires `--delete`, that fingerprint in `--confirm`, matching `--expect-files` and `--expect-bytes`, and `--backup-confirmed`. Do not substitute new totals without reviewing changed scope. The pilot recovery and independent `Before_IDrive_Cleanup` backup remain separate. No backup source path is assumed or deleted by the command.

Removal rebuilds the full plan, compares the exact review before the first unlink, then locks each request and re-verifies its cloud/local pair immediately before removal. A private `storage/idrive-grade-skipping-approval-cleanup/{uuid}/plan.json` and flushed `events.jsonl` preserve the exact plan plus removal intent/completion outside `storage/app`. Only the listed local files are unlinked. There are no cloud writes/deletions or database mapping changes; settings, workflow signer copies, attachments, archive/restore ZIPs, directories, backups and quarantine are retained. Newly created or changed request images cause a changed plan or are retained if created after planning; this is not a frozen live-system snapshot.

An interrupted cleanup may have partial removals because a database rollback cannot restore filesystem bytes. Do not blindly repeat a failed run; inspect its journal and exact path existence and recover needed files from the independent backup. An intent without a completed event after a crash requires manual inspection. This command has no automatic bulk restore. Once local fallback is gone, IDrive/receipt outages can cause missing signature/stamp images until recovery. Recheck approval print and share/image export for several requests after cleanup. Byte counts represent content size, not guaranteed filesystem block reclamation.

Source review found approval snapshot images read by the authenticated print/share paths through `GradeSkippingApprovalImages`. Approvals still create new copies from local settings/workflow signer sources, which are retained. Shared approval/workflow snapshot mappings, including soft-deleted requests, are checked by the pair reviewer. This is not an exhaustive database text/JSON, filename-only or external-link scan; retain the independent backup and separately review any such dependencies before permanent removal.

### Unmapped-image blocker

The first live cleanup preview stopped before removal because eight physical approval images were not covered by current approved-request snapshot mappings. The first reported path was under request folder 2. Do not interpret an unmapped file as automatically unused, bypass the mapping checks or silently reduce the requested 672-file scope.

Deploy `app/Console/Commands/ReviewUnmappedGradeSkippingImages.php` and run:

```sh
sudo -u www-data /usr/bin/php artisan grade-skipping:review-unmapped-approval-images
```

It reports every physical approval image absent from current active approved-request signature/stamp mappings, the request ID inferred from its folder, the owner's existence/status/reference (including soft-deleted records), and reference counts in approval/workflow-signer snapshot fields across active/soft-deleted requests. It freshly compares local bytes, the scoped receipt, and cloud bytes. No data or files are changed. This is not an exhaustive text/JSON or filename-only reference scan, and a zero snapshot-reference count is not proof of non-use. Review the resulting eight exact paths before extending any cleanup scope to legacy/orphan images.

### Including the eight reviewed owner-absent images

The live review identified two images per folder for absent requests 1, 2, 3 and 4: eight images totaling 4,419,872 bytes. Each had zero approval/workflow snapshot references across active/soft-deleted requests and a freshly verified IDrive copy. The user requested all 672 local approval images, so an explicit owner-absent inclusion mode was added after reviewing those results.

Deploy the updated `GradeSkippingApprovalCleanup.php` and `CleanupGradeSkippingApprovalImages.php` and preview the combined set:

```sh
sudo -u www-data /usr/bin/php artisan grade-skipping:cleanup-approval-images --include-unmapped
```

The default still blocks every unmapped image. With inclusion selected, every additional image must have a safe request-scoped path, an absent inferred owner (including soft-deleted owners), zero known approval/workflow snapshot references, a scoped matching receipt and fresh matching local/cloud size/hash. The exact sorted extra rows and inclusion mode enter the new fingerprint and totals. No existing-owner image is eligible through this mode. Review the complete new preview before removal; adding the flag to an old review cannot pass its fingerprint comparison.

Deletion uses the same flag alongside the new fingerprint, exact totals and backup acknowledgement. Immediately before each owner-absent unlink, the owner slot is checked under the database transaction's lock where supported, known snapshot references and fresh cloud/local bytes are rechecked, and the journal records intent/completion. New ownership or references stop cleanup. Cloud objects for these images remain retained even though no active request uses the reviewed snapshot paths. This narrow ownership check does not replace examination of other database fields or external/filename-only references; the existing backup and that review limitation remain relevant.
