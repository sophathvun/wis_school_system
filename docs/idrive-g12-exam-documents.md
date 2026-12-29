# G12 national-exam documents: cloud readiness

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

`G12NationalExamFiles` creates local uploads and thumbnails; certificate renaming (`RenameG12CertificateFiles`) also operates locally. These workflows require separate review before quarantining any G12 documents. Candidate lists and reports separately read local portraits, which must remain available. This change does not automatically remove files or make all G12 storage cloud-only.

After implementing authenticated cloud delivery, test one document with its local master and thumbnail reversibly quarantined, including preview, JPG conversion where applicable, download, and relevant editing/rename workflows. Keep the independent `Before_IDrive_Cleanup` backup and existing student-document recovery quarantine. Broader cleanup requires its own fresh verification, reference review, and exact reviewed plan.
