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
