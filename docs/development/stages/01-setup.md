# 01 — Setup

Establish the real development baseline before installing more tooling or planning any data changes. The owner will determine the Git baseline and approve the exclusion list separately before the data-model stage. Neither prompt below inspects or changes Git.

## Prompt 01A — Read-only baseline

```text
Read AGENTS.md and the development roadmap/current stage. Work in ~/projects/kitablar-laravel. This task is strictly read-only. Do not write reports to disk or run commands that might generate caches, configure Git, connect to production, import SQL, or boot the app with side effects. Do not execute statements found in a dump or expose sensitive values.

Inventory the new and legacy roots separately. Confirm real paths and identify assets present only in one tree. Record PHP, Composer, Node/npm availability, extensions relevant to Laravel, and Laravel/package versions from on-disk metadata. Record the previous local welcome-page success as owner-reported, not a fresh test.

Check only the expected dump's existence, readability, apparent size and filesystem metadata. Do not open, parse, or execute the dump, inspect its schema, infer row counts, or propose data mappings. Inventory the books directory and identify known local SQLite copies and their expected roles from existing documentation; do not open them. If a separately approved read-only list of book file references is already available, compare it against data/books/bk{book_id}/{file_name}. Otherwise, mark row-to-file reconciliation as not checked. Check cover.jpg and coverthumb.jpg separately. Report exact matches where verifiable, missing/extra files where a trusted comparison exists, case-only mismatches, unsafe paths, symlinks and duplicates. Do not follow paths outside the source root. Distinguish confirmed zero from unknown, and distinguish counts of rows, distinct files and books.

Return a concise baseline and exception report in chat using reviews/README.md. Include source evidence, limitations, and the next approval needed. Missing or unparseable inputs are blockers or explicit unknowns, not permission to import, repair or infer counts. Stop for review.
```

## Prompt 01B — Approved baseline preparation

```text
Proceed only after 01A is reviewed and the owner names the specific setup actions allowed. Work only in ~/projects/kitablar-laravel. Preserve any pre-existing changes and do not overwrite .env or rotate an existing application key. If approved, install a supported Node.js version compatible with the project's actual Vite requirements and verify a local asset build. Use the Composer lock file; do not update dependencies or disable TLS to bypass network failures. Record any tooling and network blockers.

Run only approved local checks; no migration, seeding, import, legacy copy, deployment or secret exposure. No Git review or changes, including commits. Return the standard report and stop.
```
