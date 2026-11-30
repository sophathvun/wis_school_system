# Deployment readiness

## Keep local verification separate from production

Performance measurements on a local machine do not establish live-server response
times. Use the same code and migrated database on a separate server restore, then
verify the workflows with production PHP, storage, and HTTPS configuration.

Tests use SQLite in memory. `composer test` runs each PHP test
file in a separate process with isolated temporary disks so large suites do not
accumulate memory or overwrite another process's fixture files. Read both the
exit status and the JSON test summary; skipped tests are not passed tests.

## Prepare code and configuration

- Use the committed application code and lock files with compiled Vite assets.
- Install locked dependencies with `composer install --no-dev --optimize-autoloader`.
- Confirm platform requirements with `composer check-platform-reqs --no-dev` and
  check current vulnerability advisories with `composer audit --locked`.
- Use production configuration with `APP_ENV=production`, `APP_DEBUG=false`, the
  real HTTPS `APP_URL`, and correctly configured public verification and passkey
  domains. Keep credentials and encryption keys private. Check encrypted data
  compatibility before choosing the production application key.
- Point the web-server document root to `public`. Do not expose the project root,
  private backups, import source files, review files, or diagnostics.
- The repository's existing Dockerfile/Compose placeholders are not a validated
  production deployment for this Laravel application.

## Database and storage

Restore both the database and its matching public/private uploaded files. Review
record counts, certificate numbers and issue dates, document downloads, and file
permissions. Keep original issued numbers unchanged. Do not copy temporary testing
disks, development logs, local diagnostic scripts, source imports, and old database
backups into publicly accessible storage.

Run only the pending migrations required by the deployed code. Avoid automatic
seeders or database resets when restoring the migrated dataset. Confirm public
storage linking and private-file delivery separately.

## Runtime and performance

Enable OPcache in the web PHP handler. CLI OPcache can differ from the web worker;
measure the actual web handler rather than assuming CLI timings are browser timings.
Enable compression and long-lived caching for hashed frontend assets in the server
configuration. Keep HTML, private documents, and permission-dependent JSON out of
public shared caches.

After configuration and files are final, run:

```bash
php artisan optimize
```

The local development environment may remain uncached so code/configuration changes
are visible. During production deploys, refresh caches after configuration changes.

Confirm upload limits in the active web-server and web PHP configuration. See
the README upload-limit section; request limits must accommodate the entire file
batch, not just one file. Confirm GD/WebP, Ghostscript, and any configured photo
background-removal dependencies on the server.

### Permission-query performance change

Authenticated HTTP requests now reuse the user's role, department, and direct
grants for that request through `RequestUserAccess`. Campus checks retain their
existing rules. `TrackUserPresence` discards the snapshot in a `finally` block;
the next request reloads grants, including permission revocations. No shared
cache, database migration, frontend rebuild, or permission reassignment is needed
for this PHP change. Deploy `User.php`, `TrackUserPresence.php`, and the new
`RequestUserAccess.php` together, refresh Laravel's production caches, and reload
the actual PHP web handler if OPcache timestamp checks are disabled.

For the live CPU incident, the process snapshot showed MySQL and PHP workers
using the CPU, with permission queries visible in MySQL's process list. This
identifies a source of repeated work, not proof that it explains all CPU use.
After deployment, compare CPU/load and response times at similar staff traffic,
and verify campus staff still see only authorized actions. A local query-count
test establishes reduced database round trips, not production throughput.

### Background chat and notification polling

Deploy the updated `ChatController.php` and JavaScript sources together with a
fresh Vite build (`npm run build`). Deploy the complete generated `public/build`
directory and its manifest atomically with the release, then refresh Laravel's
production caches. No database migration is required for this change. Staff must
refresh existing open pages to stop the old polling timers; an already loaded
browser tab continues running its old JavaScript after a server deployment.

Chat unread and incoming-call checks now run every 15 seconds on visible pages,
and notification checks every 30 seconds. Hidden tabs use 60 seconds for unread
and incoming calls, and 120 seconds for notifications and presence heartbeats.
Returning to a visible page triggers an immediate refresh. Incoming-call discovery
can consequently take longer, especially in hidden tabs; established call signals
keep a two-second interval even when hidden. Open chat message lists keep their
ten-second visible interval. Each polling task waits for its request to finish
before scheduling another; manual refreshes join the same in-flight task.

Chat presence updates are limited to once per minute and reuse the timestamp
already refreshed by presence middleware, avoiding a write on every incoming-call
check. After deployment compare equal-duration access-log windows and repeated
CPU samples, rather than treating cumulative request counts as a request rate or
the first frame of `top` as a steady-state measurement. Confirm the PHP-FPM pool
used by the site's Nginx configuration before reloading or disabling any service;
the live inventory currently includes both PHP 8.3 and PHP 8.4 services.

### Roles and Permissions page

Deploy `AccessPermissionCatalog`, the updated access controller and
`UserPermissionState`, the access Blade views, the new user-editor route, and
rebuilt Vite assets together. Run `php artisan optimize` after the release is in
place so route/view caches include the on-demand user editor. No database
migration or permission reassignment is needed.

Catalog repair now checks definitions in one read and writes only missing or
changed definitions in batches. Existing role/department/user grants are left
alone. Custom labels are preserved for catalogs that previously used
register-missing behavior; G9 retains its existing canonical-label refresh.
Listed users' permission trees load only when Show Permissions is opened and
remain available when the same editor is reopened on that page. Inherited-grant
and campus controls follow the existing save flow. Requests for an editor require
authentication and Settings Manage or super-admin access and are private/no-store.

An isolated ten-user fixture reduced page queries from 217 to 24 and generated
HTML from approximately 5.5 MB to 0.95 MB. These are local comparisons, not a
prediction of live-server response time. Verify initial page load, role selection,
Show Permissions, and saving role/department/user permissions after deployment.

Web Push key generation requires a working OpenSSL configuration. The isolated
Windows test runner uses the installed PHP distribution's `extras/ssl/openssl.cnf`
when `OPENSSL_CONF` is unset. Configure OpenSSL explicitly for the actual server
and command-line environment before generating production notification keys.

Pause scheduled jobs and workers during database/file replacement. Restart the
required queue workers and scheduler after verification. Prevent old queued test
notifications or tasks from running against the restored data.

## Final acceptance

Check sign-in, roles and campus permissions, student enrollment, family selection,
photos, documents, National Exam records and certificates, WIS certificates,
attendance, and report printing. Confirm HTTPS-specific passkey and QR verification
behavior on the real domains. Keep a tested rollback copy until staff accept the
restored system. Automated tests supplement this verification; they do not replace
it or prove every production workflow.
