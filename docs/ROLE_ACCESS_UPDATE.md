# Role Access Update

Run `migrations/20261119_role_access_control.sql` once against the database configured by `config/app.php` before deploying this update. The migration is additive: it retains student, grade, advising, and curriculum records while replacing the legacy last-name account identifier with unique Program Head IDs. Back up the database first; the existing `cs_advising.program_heads` table still uses the legacy schema in this environment.

After the migration, use the Super Admin account to update any `LEGACY-*` Program Head IDs, create new accounts, and securely provide generated initial passwords. A Program Head with a generated or reset password must change it after the first successful sign-in.

Super Admin accounts are restricted to `index.php?page=admin` and curriculum viewing. Student pages, student-data JSON endpoints, and student-record POST actions require the `program_head` role on the server.
