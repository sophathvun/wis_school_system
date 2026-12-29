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
