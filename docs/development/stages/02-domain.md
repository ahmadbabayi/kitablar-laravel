# 02 — Domain

The owner approved the new schema and the core legacy mappings in chat. OpenCode implements the approved specification; it does not redesign the schema or infer legacy mappings. Recording a prompt does not authorize execution.

## Prompt 02A — Implement the approved SQLite schema and database tests

```text
Work in ~/projects/kitablar-laravel, the new Laravel 12 application.
Read AGENTS.md. Implement the approved SQLite schema using Laravel
migrations and automated database tests. This stage is schema-only.

Before editing, inspect the existing migrations and test configuration.
Account for Laravel's existing users, password_reset_tokens, and sessions
migrations rather than creating duplicate tables. Preserve unrelated changes.
If the existing migration history conflicts with this specification and
resolving it would require rewriting applied migrations or changing an
existing database, stop and report the conflict.

Schema
------
Use integer primary keys named `id` unless a composite primary key is listed.
Columns marked `?` are nullable. Enforce foreign keys, uniqueness, and the
listed value constraints in SQLite, not only in application validation.

- languages: id, code (unique), label, direction (`rtl` or `ltr`).
- books: id, title, slug (unique), language_id? → languages,
  created_by_user_id? → users, isbn?, description?, keywords?,
  status (`draft` or `published`, default `draft`), allow_comments (boolean,
  default `false`), view_count (nonnegative, default 0), created_at?, updated_at?.
- people: id, name. Do not make names unique.
- book_person: book_id → books, person_id → people,
  role (`author` or `translator`), sort_order (nonnegative, default 0).
  Composite primary key: (book_id, person_id, role).
- tags: id, name, language_id? → languages. Do not make names unique.
- book_tag: book_id → books, tag_id → tags.
  Composite primary key: (book_id, tag_id).
- book_files: id, book_id → books, original_name, format, path (unique),
  download_count (nonnegative, default 0), created_at?.
- book_images: id, book_id → books, role (`cover` or `gallery`), path,
  thumbnail_path?, alt_text?, sort_order (nonnegative, default 0),
  created_at, updated_at. Use a partial unique index on book_id where
  role = 'cover'. Allow multiple gallery images and allow books without a
  cover. A thumbnail belongs to its image row.
- users: id, username (required, unique), email? (unique when present),
  password?, role (`member` or `admin`, default `member`),
  email_verified_at?, remember_token?, deleted_at?, created_at?, updated_at?.
  Enforce ASCII case-insensitive uniqueness for username and email in SQLite.
  Nullable email and password support future import of legacy accounts.
  New signups must require both, but registration, login, and account
  activation are outside this stage.
- comments: id, book_id → books, user_id? → users, author_name, title?, body,
  status (`pending`, `approved`, or `rejected`, default `pending`),
  created_at?, updated_at?.
- contact_messages: id, user_id? → users, sender_name?, email?, phone?, body,
  status (`unread`, `read`, or `archived`, default `unread`), read_at?,
  created_at?, updated_at?. Do not add a legacy-only status at this stage.
- password_reset_tokens: use Laravel's standard schema.
- sessions: retain Laravel's standard schema if database sessions are
  configured or the standard sessions migration is already present.

Do not make ISBN unique. File and image paths are relative to Laravel's
`local` disk; do not write or copy any files to that disk.

Foreign keys and indexes
------------------------
- Hard-deleting a book cascades to its book_person, book_tag, book_files,
  book_images, and comments rows. Do not add filesystem deletion hooks.
- Hard-deleting a person or tag removes its corresponding pivot rows.
- Hard-deleting a user sets books.created_by_user_id, comments.user_id,
  and contact_messages.user_id to NULL; it does not delete those records.
- Restrict deletion of a language referenced by any book or tag.
- Add indexes for catalog filtering by language and status, reverse
  lookups by person and tag, and comment queries by
  (book_id, status, created_at). Support image ordering by
  (book_id, role, sort_order, id). Avoid redundant indexes.

Verification and scope
----------------------
Get separate approval before running migrations, including through the
written tests. Once approved, use only a verified in-memory or disposable
SQLite database with foreign keys enabled. Never run migrations, refresh,
rollback, or tests that migrate against the project's
`database/database.sqlite` or any existing database. If test isolation cannot
be verified, stop before running the tests.

Write tests that verify migrations apply and roll back in the disposable
database. Test that a book created without `allow_comments` defaults to
`false`. Test one cover per book, multiple gallery images, valid pivot roles
and unique pivot keys, case-insensitive account uniqueness, multiple NULL
emails, nullable legacy passwords, invalid status and counter rejection,
and the foreign-key delete rules.

Do not create old.sqlite, read or import the legacy backup, seed reference
or production data, copy assets, implement authentication or UI, edit .env,
commit, push, or deploy. Leave the agreed language IDs and legacy mappings
for a separately approved stage. Test fixtures may exist only in the
disposable test database.

Report the files changed, the exact test commands and results if approved
and run (otherwise state what remains unrun), and any unresolved conflicts.
Do not proceed to the next prompt or stage.
```

## Later prompts — Not yet reviewed or authorized

The reference conversion from `mybackup.sql` to `old.sqlite`, legacy import implementation and isolated rehearsal, and any migration or import against the application database must be specified and approved separately. Contact messages are excluded from the application import unless the owner decides otherwise. Asset copying remains a separately approved infrastructure task.
