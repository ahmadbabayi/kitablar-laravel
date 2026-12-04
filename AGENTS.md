# Kitablar — Project Instructions

## Scope

- Build the new site from scratch in `~/projects/kitablar-laravel`.
- Use the legacy project only as a source of data, book files, covers, and
  thumbnails. Do not use or port the legacy application code.
- Keep `~/projects/kitablar-new` read-only during the rebuild and migration.

## Database and file storage

- Use SQLite for the new application for now, at `database/database.sqlite`.
- The legacy MySQL dump is at
  `~/projects/kitablar-new/data/backup/mybackup.sql`. Map and import its data
  into the new schema. Do not execute the MySQL dump directly against SQLite.
- Copy book files, covers, and thumbnails from
  `~/projects/kitablar-new/data/books/`; do not move them. Use Laravel's
  standard `local` disk (`storage/app/private/`) and serve files through
  Laravel as needed. Verify that each copied file matches its source.
- Keep `.env` files containing secrets, SQL backups, SQLite databases,
  book files, covers, and thumbnails out of Git.

## Approvals and reviews

- Execute only the task the owner has approved. Read-only approval does not
  authorize changes. Get separate approval before running migrations,
  importing data, copying legacy files, publishing, deploying, or committing.
- Preserve existing working-tree changes. Keep each approved change in a
  separate, scoped commit; do not commit until explicitly approved.
- After each prompt, report what was checked, what changed, and what remains
  unresolved. Wait for review and approval before starting the next prompt.
