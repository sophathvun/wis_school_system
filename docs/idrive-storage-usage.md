# Storage provider cards on Database Backups

The existing Server Storage card carries a DigitalOcean badge. Its capacity comes from the filesystem containing the application, as before. A separate Cloud Storage card carries an IDrive e2 badge and uses the configured `idrive_documents` bucket.

Opening the page reads only local configuration and cached cloud totals. Clicking **Calculate Cloud Usage** makes authenticated, permission-checked POST requests to `database-backups.idrive-storage-usage`, listing up to 1,000 current objects per request. No object content is downloaded, no cloud objects are written/deleted, and no upload receipt or business record is changed. Listing includes retained upload history and other objects in the bucket, even files whose local working copies were removed.

Scan state is bound to the initiating user and hashed storage/credential identity, expires after 15 minutes, and is locked while a page runs. Continuation tokens from IDrive and object keys are never sent to the browser. Individual S3 requests use a 20-second network timeout and 5-second connection timeout. The endpoint is throttled to 60 requests per minute. Very large/rapid scans can hit that limit; wait before restarting. The Stop button cancels the browser request; a cloud page already running on the server may finish, and its temporary state expires without altering files.

Only completed calculations replace saved totals. The last calculation date remains visible; page loads do not imply fresh cloud measurements. Current object bytes/counts are metadata measurements, not fresh hash verification or backup-health certification. Provider errors are sanitized. A stopped/failed scan keeps prior completed totals. Bucket listing permission (`ListBucket` for this bucket) is needed in addition to the existing cloud configuration. Database-backups view permission, settings management or super-admin access is required; the existing authorization policy is retained.

Account capacity is not inferred from receipts, local disk capacity or subscription assumptions. By default Available is **Not reported** and Configured Bucket Limit is **Not set**. If the administrator assigns a specific budget to this bucket, optionally configure the exact integer byte count:

```dotenv
IDRIVE_STORAGE_LIMIT_BYTES=YOUR_BUCKET_BUDGET_IN_BYTES
```

Replace that placeholder with a positive integer. This is a configured bucket budget, not a measured provider account quota. Available is clamped to zero if usage exceeds it; the actual percentage can exceed 100 while the progress bar is capped. Account-wide billing, other buckets, noncurrent object versions and provider billing units can differ from this current-object listing.

Deploy the changed PHP, Blade, route and configuration files together via Git, then clear/rebuild route, configuration and view caches as appropriate. Deploy the complete rebuilt `public/build` assets and manifest (assets first, manifest last) and refresh open browsers. No database migration is required. Bucket-listing behavior is tested with an SDK mock; live credentials and subscription capacity were not accessed during implementation.
