# GEP duplicate withdrawal cleanup

For a blank withdrawn enrollment created by reimport, preview a targeted correction:

```sh
php artisan gep:remove-duplicate-withdrawal DUPLICATE_ID --keep=GENUINE_ID --student=STUDENT_IDENTIFIER
```

After reviewing the preview, repeat the command with `--apply --by="responsible-login-email"`.

The cleanup removes the blank duplicate from current enrollments using a recoverable soft deletion and restores the genuine dated withdrawal if it was archived. Both changes happen in one database transaction. It does not delete student identities, original withdrawal events, or other enrollment terms. Thus enrollment statistics retain one genuine withdrawal and the statistics report deduplicates its matching event by the same enrollment ID. Historical reports now reflect the corrected record.

The command validates matching student, term, campus, placement and enrollment date; a genuine dated withdrawal event; a duplicate without withdrawal details, recorded payments, meaningful activity, transfer/re-entry links or dependent records; and the responsible user's campus enrollment-deletion permission. It stops if another current enrollment exists in the same term. Paid data on the genuine retained record remains untouched. Copies of both original records and their relevant history are written to a private recovery JSON before changes, with its path printed after success. Cleanup events are added to enrollment history.

For the previously inspected student 24191633, the candidate IDs were duplicate 56699 and genuine 42501. Confirm those IDs against the live preview before applying. The local development database does not contain this pair. No production cleanup is performed by deploying the command or running migrations.
