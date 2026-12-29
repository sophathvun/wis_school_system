# Review local Student Document copies before cleanup

Step 1 is read-only. Deploy the two audit PHP files; no migration or frontend build.

```bash
cd /var/www/wis_school_system
sudo -u www-data /usr/bin/php artisan student-documents:audit-local-copies
```

The audit selects the first 20 active cloud Student Document records, or up to 20
explicit Document IDs with repeated `--id=2 --id=3`. Student record IDs in the table
are internal foreign keys, not school student identifier numbers.

Each current IDrive object is freshly streamed and checked against the stored SHA-256
and size, without local fallback. Local current mirrors, legacy public originals and
recorded historical mirrors are checked separately. Strict local prefixes and component
checks reject traversal, symlinks and redirected paths. Matching local bytes are shown
as review candidates; missing copies are reported as already absent; divergent bytes
and references from other Student Documents (including soft-deleted records/history)
are blocked. Invalid metadata, pending cleanup or failed cloud checks block the record.

The audit makes no filesystem or database changes and has no delete option. Candidate
byte totals are before deduplication. It is not a full cross-module reference search
or approval to remove originals. The fallback is still used if IDrive is unavailable.

Next, review the exact candidate paths against other modules and recovery/rollback
needs; restore-test an independent backup and test cloud-only view/download for a
selected record before preparing any explicit, separately reviewed cleanup action.
Keep originals for other modules, all local-only/legacy-active documents, and unknown
files. This rollout does not remove current or historical mirrors, nor cloud history.

Browser local-folder sync follows server deletions for tracked files. Before future
cleanup, retain an independent snapshot outside that sync destination; an ordinary
one-way mirror alone is not protection against a later intentional source deletion.

## Step 2: Reversible cloud-only delivery test

After the user has preserved an independent database/file backup and confirmed ordinary
View/Download, deploy `StudentDocumentMirrorQuarantine` and `StageStudentDocumentMirror`.
No migration or frontend build. Preview one explicit Document ID:

```bash
sudo -u www-data /usr/bin/php artisan student-documents:stage-local-mirror --id=2
```

After reviewing that single path, run the same command with `--stage`. It freshly verifies
the cloud source and current fallback, checks other Student Document references, locks
the record, and moves only the current fallback to
`storage/idrive-document-cleanup/{run-uuid}/mirror.bin`, with a private recovery manifest.
There is no database mapping change, cloud deletion or permanent local deletion, and no
disk space is freed. Legacy originals and historical mirrors stay where they were.

The command prints the exact restore command. Save it. Reopen View and Download and
compare contents. The application only knows the active mirror path, so it cannot use
the quarantined bytes or retained legacy/historical files as its fallback. Cloud failure
while staged can make this single document unavailable; restore the fallback immediately
if needed. Restore hash-checks the recovery bytes and refuses to overwrite a different
file. It also refuses changed document mappings/source configuration. Interrupted staging
can leave a `planned` manifest: retain the recovery folder and use its UUID to restore.

The quarantine sits outside `storage/app`, is excluded from the browser sync and general
upload sync, and is not a replacement for the independent recovery backup. Keep it until
the cloud-only test has passed and a separate purge plan has been explicitly reviewed.
No automatic quarantine purge is implemented.

## Step 3: Cross-module filename references

Deploy the updated `AuditStudentDocumentLocalCopies` command and
`StudentDocumentReferenceAudit` service, then run the audit with `--references`.
It searches current-database text/JSON columns for each remaining candidate basename,
including JSON-escaped paths and Windows separators. It prints only table/column names
and counts. Other-module matches block progress and retain files. Known document/cloud
tracking tables are reported separately as metadata; shared Document references are
already checked by the local audit. Cache, sessions, queue infrastructure and token
tables are skipped. This is a potentially expensive read-only scan; run off peak.

Absence of matches cannot rule out hardcoded links, external references, binary or
encoded data, dynamic path construction or tables in another database. No deletion is
enabled by this option. Report all matches for review before preparing cleanup.

The reference scanner prints tables and batch cursors. It reads at most 100 rows per
query and inspects filename matches in process memory; record contents never appear
in console output. Whole-table LIKE scans have been removed. Numeric ID tables use
an ordered keyset cursor; tables without an integer ID use ordered offsets. It checks
a 30-second budget between batches and reports INCOMPLETE with a continuation command.
Keep all segment results and use exactly the printed cursor, including original --id
selection. A resumed segment never certifies that earlier segments were completed.

A single database query can still exceed the budget if blocked on database locks or
an unindexed/offset scan. Ctrl+C safely stops the command; report the table for review.
Avoid edits/schema changes during segmented auditing: live inserts, deletes and order
changes can affect offset coverage. This remains reference evidence, not deletion approval.

## Step 4: Exact legacy cleanup preview

After all current-mirror quarantine and cloud-only delivery tests have succeeded, run:

```bash
sudo -u www-data /usr/bin/php artisan student-documents:preview-legacy-cleanup --id=2 --id=3 --id=4 --id=6
```

Deploy `PreviewStudentDocumentLegacyCleanup.php` first. This command requires explicit
IDs, freshly verifies cloud objects and local bytes, requires current fallbacks to be
absent, rejects blocked/shared copies, and lists only remaining legacy originals and
older mirrors. It includes exact paths, hashes, sizes and a context-bound plan fingerprint.
Without flags it is read-only and never touches quarantine folders or database records.

## Step 5: Explicitly confirmed removal of reviewed legacy copies

Deploy the updated preview command. After reviewing the exact paths, preserving an
independent restore backup, completing all reference-audit segments and cloud-only
delivery tests, repeat the same ID selection with `--delete`, `--confirm=CODE` (the
exact 64-character review code), and `--backup-confirmed`. The latter acknowledges
those prerequisite checks; it does not perform them automatically. A stale/wrong code
or absent confirmation is refused. The default invocation remains read-only.

The command locks/rechecks selected document mappings, rereads cloud bytes, checks local
hashes/references again, and verifies an identical candidate list before any unlink.
It writes a private journal in `storage/idrive-document-cleanup/legacy-deletions`, then
removes only reviewed legacy originals/older mirrors. It does not remove quarantined
current fallbacks, cloud objects, unrelated files or database metadata. Cloud availability
is now required for these records unless their current fallback is manually restored.

Unlinks are permanent and cannot be rolled back by the database transaction. If a later
unlink or journal update fails, earlier files may already be gone. Keep the journal and
restore only exact needed paths from the independent backup. The journal contains paths,
hashes, sizes and completed unlinks, not recovery bytes. Rerun the read-only preview after
any partial failure, and review its new code instead of reusing a stale selection.

After success, retest View/Download and retain the recovery/quarantine copies. Regular
browser sync can remove these legacy paths from its local mirror, so keep
`Before_IDrive_Cleanup` outside that destination. This reclaims only the previewed bytes;
quarantine disk space and other modules are separate future work.
