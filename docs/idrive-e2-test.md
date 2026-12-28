# IDrive e2 trial deployment

This adds an isolated `idrive_test` disk. It does not change `FILESYSTEM_DISK`, migrate uploads, or extend storage sync to IDrive yet.

1. Deploy the code and updated `composer.json` / `composer.lock` to the live application.
2. Keep these values privately in `/var/www/wis_school_system/.env`:

   ```dotenv
   IDRIVE_ACCESS_KEY_ID=your-key
   IDRIVE_SECRET_ACCESS_KEY=your-secret
   IDRIVE_DEFAULT_REGION=ap-southeast-1
   IDRIVE_BUCKET=wis-sis-storage-test
   IDRIVE_ENDPOINT=https://s3.ap-southeast-1.idrivee2.com
   ```

3. From the project directory, using the deployment account, run:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   npm ci
   npm run build
   php artisan config:cache
   php artisan route:clear
   php artisan view:clear
   ```

4. Sign in as a super administrator or settings manager. Open **Administrator → Database Backups → Open IDrive Test**, or `/settings/idrive-test`.
5. Confirm Credentials: Configured and S3 adapter: Installed. Click **Test Connection**. A private text object is written, downloaded and compared, then deleted and checked for absence. The displayed time is a server-to-IDrive round trip, not browser upload latency.
6. Upload a non-sensitive sample image and PDF, each under 10 MB. Click **Refresh Test File List** after each upload. Test **View**, **Download**, and **Remove Test File**. Verify the downloaded file and compare browser timings with current storage.

Files are restricted to the current administrator under `wis-sis-connection-tests/{user-id}/`. Existing bucket objects are not listed or modified. Test-file tracking lasts 30 days in the server cache. If tracking is lost or network cleanup fails, remove only the leftover trial objects from that prefix in the IDrive console. Keep the bucket private. Access keys are never returned in the page or provider error response.

The five-file limit is for sequential trial uploads, not a production quota. Do not use this screen for school records. After testing, follow the [staged migration guide](idrive-e2-migration.md) to preview and verify selected copy-only batches. Production migration still requires changes to local path consumers, private access, upload/download flows, and local sync. Retain all DigitalOcean originals until verified.
