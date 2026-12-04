# Kitablar rebuild roadmap

## Goal and scope

Build the new site from scratch with Laravel in `~/projects/kitablar-laravel`. Use the legacy project only as a source of data, book files, covers, and thumbnails. Neither the legacy application code nor the GitHub repository is a source for the rebuild.

The application uses SQLite at `database/database.sqlite`. Book files and images are stored on Laravel's `local` disk under `storage/app/private/`. Keep all legacy sources read-only throughout the rebuild and migration.

## Current status

Laravel is installed in the new project, and the owner confirmed that the local welcome page opened. The new database schema and core legacy mappings have been approved in chat. The old table definitions were reviewed using the copy of `mybackup.sql` without `INSERT` statements. The full backup and asset inventory have not yet been verified in the development environment. Recording the Stage 02 prompt does not authorize its execution.

## 01 — [Setup](stages/01-setup.md)

Record the new project's environment and development tooling. Verify the existence and readability of the expected MySQL backup and book directory. Do not inspect the backup contents or analyze its schema as part of `01A`. If a separately approved read-only file inventory is already available, compare its book-file references with the actual files and report books, covers, and thumbnails separately.

**Exit gate:** Review the baseline report and identify discrepancies, unknowns, and remaining prerequisites. Read-only review does not authorize project changes or data migration. Before beginning Stage 02, the owner will review Git status and agree on which files and directories must stay out of Git separately from the OpenCode prompts.

## 02 — [Data model and migration](stages/02-domain.md)

**Legacy reference database:** With separate approval, convert `mybackup.sql` into an independent `old.sqlite`, not the application database. Preserve table names, IDs, relationships, and values wherever possible. Document unavoidable MySQL/SQLite differences and reconcile row counts and values. Keep the original dump unchanged; do not execute it directly against SQLite. Keep `old.sqlite` out of Git.

**Approved design:** Review the legacy schema and decide mappings in chat, not in OpenCode. The new database models books, languages, people with author or translator roles, tags, files, images, accounts, comments, and contact messages. A book may have at most one primary cover and any number of gallery images. A thumbnail belongs to its image row. Preserve Arabic-script and Latin-script Azerbaijani as separate language options.

**Accounts and private data:** Import legacy accounts with their original IDs but without passwords or password hashes. Preserve valid book and comment references. Do not carry over administrator permissions, email verification, or sessions. An imported account cannot log in until ownership is verified and a new password is set. Create the contact table for new messages; do not import legacy contact messages unless separately approved.

**Recorded prompt:** `02A` covers writing migrations and database tests only. Executing migrations, including through tests, requires separate approval and an isolated test database. Creating `old.sqlite`, running migrations against the application database, rehearsal or final imports, and copying assets are outside this prompt. Review their instructions separately.

**Exit gate:** Verify the new schema and its constraints in isolation. Before the final import, review the reference database and rehearsal results, and account for imported, excluded, and deferred records.

## 03 — [Application](stages/03-application.md)

Agree on the first release scope. The proposed baseline includes the catalogue, search, book pages, downloads, EPUB reading, and publication administration. Other features require explicit approval.

Implement the approved features with a mobile-friendly multilingual interface. Use synthetic fixtures to verify that unpublished books are not exposed and missing files or images are handled gracefully.

**Exit gate:** The agreed features work in the test environment, and the owner reviews the test results.

## 04 — [Asset transfer and release preparation](stages/04-infrastructure.md)

With separate approval, copy book files, covers, and thumbnails into Laravel storage without moving the originals. Record source-to-target paths and verify that the copied content matches the source. Check representative downloads, image display, and EPUB reading.

Before release, verify that backups can be restored and that rollback is feasible. The final data import and the site release each require separate approval.

**Exit gate:** Review copy and final verification results, account for missing or excluded assets, and verify recovery and rollback readiness.

## Review process

After each prompt, submit its report for review. Approval of a prompt's wording or a report does not authorize running that prompt or continuing to the next stage. Follow the approval rules in `AGENTS.md`.
