# Match student photo cloud folders to server paths

This step changes selected cloud photo mapping keys to `public/{photo_path}`, preserving
the original name and directory. For example, `student_photos/Student_Name.webp` becomes
IDrive `public/student_photos/Student_Name.webp`. Objects remain private. Student records,
local file paths, signed image links and report/editor source paths remain unchanged.

## Deploy and preview

Deploy the new command, services, config and migration. No frontend build is needed.

```bash
cd /var/www/wis_school_system
php artisan migrate --force
php artisan config:cache
php artisan student-photos:align-folders
```

The command previews up to 10 students that have existing photo-copy mappings. It reads
and hashes the current local image and compares it with its mapping; it does not make
cloud requests or change mappings. A current uncopied photo must first be copied with
`student-photos:copy-idrive --record-id=... --copy`. Only `student_photos/` and `students/`
source folders with safe JPEG/PNG/WebP names are accepted for folder alignment. Root,
traversal, linked/redirected local paths and unsupported formats are rejected.

For the already-tested Student ID 2012351, use its internal Record ID 49306 after
confirming it in the preview:

```bash
php artisan student-photos:align-folders --record-id=49306 --copy
```

Copying requires explicit Record IDs, maximum 10 per run. Each source portrait is at
most 5 MiB. The old cloud object must be readable and match the reviewed hash. The
destination is privately copied if absent, or read back and verified if already present.
Different destination contents stop alignment rather than being overwritten. Before
saving the mapping, the service locks and rechecks the student row/current image.

Previous cloud keys are retained in `previous_object_keys`; the objects themselves are
not removed. A failed run can leave an unmapped target copy, which is reused on retry.
Previously completed records remain aligned. Repeating an aligned record verifies it
without adding another history entry. Local originals remain untouched throughout.

## Check, then enable future folder-layout photo copies

Test the student's Enrollment image, zoom and Edit Photo. Existing signed URLs still
work; its response header should show `X-Student-Photo-Source: idrive`. Then set:

```dotenv
STUDENT_PHOTO_CLOUD_LAYOUT=folders
```

Run `php artisan config:cache`. Retain `STUDENT_PHOTO_CLOUD_COPY=true`,
`STUDENT_PHOTO_CLOUD_SERVE=true`, `STORAGE_SYNC_IDRIVE_PHOTOS=true` and the existing
credentials. Future ordinary Enrollment uploads/edits and WIS bulk imports create new
local filenames and privately copy them under the matching `public/` cloud path.
Do not manually overwrite a portrait in place: a changed image at an existing cloud
filename is refused. Use the normal photo editor/upload flow to create its new filename.

Turning the layout setting back to `legacy` affects future, previously unmapped photo
copies only. Already aligned mappings remain aligned. Delivery still supports both
layouts. The history migration refuses rollback if previous keys would be lost.

## Backup and restore

Run Storage Sync to Local again. An aligned photo appears directly under
`public/student_photos/...` (or `public/students/...`) in the backup folder. The complete
local/server scan and direct cloud read must agree on byte size and chunk hashes before
using that single destination. Cloud bytes are verified against the stored full SHA-256.
A mismatching original stops sync before local deletions. Direct cloud backup never
silently uses the server original as a replacement for an unavailable IDrive object.

After the new backup is complete, the successful sync may remove its formerly tracked
local copy under `idrive-photos/`; it does not remove the old IDrive object. Unaligned
and historical photo versions keep their previous backup paths. The destination folder
identity and cloud scope remain unchanged, so retain `.wis-storage-sync.json` and reuse
the same backup folder. Do not reset the folder or delete its mapping file.

The database backup retains original names, hashes and cloud key history. Copying the
backup `public` folder into `storage/app/public` recreates the photo filesystem paths;
cloud delivery still needs the matching database and provider configuration. Routine
browser photo listings use saved verified hashes for one-chunk portraits; downloaded
photos remain byte-verified. To audit unchanged cloud objects separately use
`php artisan student-photos:verify-cloud`. See the bulk guide for details. This is
not a whole-system restore or authorization to delete server originals. Reports and
other direct local consumers still need those originals.
