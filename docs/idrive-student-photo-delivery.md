# Student photo delivery pilot

## What changes

The main interactive WIS student screens now honor `Student.photo_url`: Enrollment
list/edit/sibling previews, the shared student profile viewer, Student Documents,
Families, enrollment workflows, graduation, re-entry, withdrawal history and Summer
School. The server computes these URLs without extra database/cloud lookups when
serializing student lists. An enabled delivery URL is signed, expires after 8 hours,
and requires a signed-in user. Existing screen permissions determine which student
data and signed photo links are supplied to a user. Refresh a long-open screen if its
photo link expires. A photo-path change invalidates an older photo link.

This phase does not convert every direct photo-path consumer. Print/PDF templates,
public QR cards, scholarship/public pages, attendance-specific arrays, discipline
snapshots, exam reports and separate GEP photos continue using the existing local
files. Do not remove any public photos. The pilot does not reduce server disk usage.

## Deploy and enable

Deploy changed PHP/JavaScript files and freshly built frontend assets together:

```bash
cd /var/www/wis_school_system
npm run build
```

The cloud-copy mapping migration must already be installed. No additional database
migration is introduced by this delivery step. Preserve all current copy and backup
settings. Add the live `.env` setting:

```dotenv
STUDENT_PHOTO_CLOUD_SERVE=true
```

Then run:

```bash
php artisan config:cache
php artisan route:clear
php artisan view:clear
```

Refresh the application with Ctrl+F5. Open the already-copied Student ID **2012351**
(record **49306**) in Enrollment and confirm its photo displays in the list, profile,
photo zoom, and edit form. A copied photo's image response carries
`X-Student-Photo-Source: idrive`; an uncopied photo or fallback carries `local`.
Use the browser Network panel to verify this header if needed. The bucket stays private;
the application streams verified image bytes rather than exposing provider credentials
or public bucket URLs. Do not manually remove or corrupt production objects to test
fallback. Automated tests cover missing/corrupt objects and rejected signed links.

Check another student whose photo has not been copied: its original should still
display. Test an ordinary photo edit and the relevant ID-card/PDF report to confirm
the retained paths continue working. Directly opening `/student-photos/{id}/image`
without the signed query is intentionally rejected.

## Data integrity and fallback

For an archived portrait, the route reads IDrive directly and verifies the saved
size and SHA-256 before returning it. Cloud errors are logged generically and use
the local original if it is a readable supported JPEG/PNG/WebP, at most 5 MiB. If
neither source is available, it returns 503 without provider details. Supported
responses use explicit MIME, `nosniff` and `private, no-store` headers.

The route also reads the retained local photo to select its matching cloud version,
preventing a manually changed in-place file from displaying an older archive. If
no local file exists, it uses the newest recorded version for that exact source path.
This behavior is for resilience testing; do not delete originals during the pilot.
No cloud/disk read is cached as public content. Each image request may add provider
latency, traffic and local reads, so compare load time with the old delivery before
expanding the pilot. Cloud timeouts can delay fallback.

## Rollback

Set `STUDENT_PHOTO_CLOUD_SERVE=false` and run `php artisan config:cache`, then refresh
the application. Fresh student data uses the original public URLs again. Existing
signed image links still require authentication and can serve their local originals.
This does not stop cloud copying or direct-cloud backups; those retain their independent
settings. No remote objects or local files are deleted by turning delivery off.
