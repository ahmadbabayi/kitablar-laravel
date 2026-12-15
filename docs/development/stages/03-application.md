# 03 — Application

Implement and verify the agreed public experience and administrative workflows.

## Prompt 03A — Read-only scope and acceptance

```text
Read AGENTS.md, accepted Setup and Domain reports, and the legacy application audit if available. Do not modify anything. Propose an initial release scope and test matrix for the modern catalogue, search, book pages, file downloads, EPUB reader and publication administration. List which legacy features are included or deferred, specifically browse facets, membership and submissions, OPDS, RSS, sitemap, contact and Telegram. Do not infer that personal library or unfinished categorization is ready to port.

Specify multilingual and RTL behavior, keyboard accessibility, mobile layout, legacy URL behavior and canonical book URLs. Define approved publication visibility consistently for catalogue, search, reader, downloads and any feeds or API. Specify treatment for legacy titles with missing files or images and for unmatched routes. Identify supported file formats from evidence. Define the test fixtures and acceptance criteria; distinguish verified legacy behavior from design proposals. Return decisions for owner approval and stop.
```

## Prompt 03B — Approved application implementation

```text
Implement only the explicitly approved release scope in ~/projects/kitablar-laravel. Use modern Laravel conventions, accessible multilingual views, and the approved domain rules. Keep unpublished or unresolved records out of public surfaces. Download only authorized files through approved application/storage mappings; do not accept arbitrary filesystem paths. Missing files and covers must fail gracefully and independently. Provide stable readable book-page URLs and verified legacy route handling; separate physical filenames from download display names where needed.

Use synthetic test data and temporary test storage. Before running tests, verify that their config cannot connect to legacy, existing development or production data. If a test requires a migration or other database write, get separate approval for that exact target first. Verify approved feature behavior, public/private visibility, invalid IDs, missing files, search, redirects, EPUB reading and accessibility. Do not import real data, copy legacy assets, deploy or commit without approval. Return the standard report and stop.
```

## Implementation record — 2026-12-06

### Implemented scope

- Responsive, paginated catalogue at `/` with stable ordering (`title`, then
  `id`) and 24 books per page.
- Catalogue search at `/?q=...` with an accessible GET form, a visible label,
  `dir="auto"` on the text field, the entered query kept visible, and a clear
  empty-result message. A blank or whitespace-only query shows the ordinary
  catalogue.
- Search matches book titles and the names of related authors and
  translators. Translator names remain separate `people` records and are not
  merged into authors. A book matching several fields or people appears once.
- Search uses literal substring matching with bound SQL parameters. The query
  is trimmed, limited to 100 characters, and invalid input (non-string,
  overlong or invalid UTF-8) is handled with a visible message and the
  ordinary catalogue instead of a server error. `%`, `_` and the chosen LIKE
  escape character are escaped so they are treated as literal user input.
- Search reuses the published-book visibility rule, keeps the existing stable
  ordering and eager loading, and retains `q` on pagination links. Search does
  not write to the database or change view/download counters.
- Matching limitations: SQLite `LIKE` case-folds ASCII letters only, so
  non-ASCII case differences are not folded. Arabic and Persian letter
  variants are not normalized, and transliteration, fuzzy matching and
  cross-script normalization are out of scope. Searches are exact-script.
- Catalogue language filter at `/?lang=az-Arab`, or combined with search at
  `/?q=...&lang=az-Latn`. The selector is built from the `languages` records,
  uses the stored codes as option values rather than numeric IDs, and keeps
  `az-Arab` and `az-Latn` distinct with their stored script-identifying
  labels. An “All languages” option is always present.
- With no language selected, the catalogue includes books whose
  `language_id` is `NULL`. With a language selected, only books assigned to
  that language are included. The language filter is combined with search
  using `AND` and keeps the published-only rule, stable ordering, eager
  loading and pagination.
- Pagination retains both valid `q` and `lang` values. “Clear search” keeps
  the selected language, selecting “All languages” preserves the search text,
  and the form submits without a page parameter so a changed search or filter
  starts at page 1.
- Missing or blank `lang` means “All languages”. An unrecognized code or
  non-string value shows a visible validation message, ignores only the
  invalid language filter, preserves a valid search, and is not propagated in
  pagination links. The language filter does not write to the database or
  change view/download counters.
- Book page at `/books/{slug}` using the stored Unicode slug.
- One visibility rule for catalogue, book pages, covers and downloads: only
  `books.status = 'published'` is public. Unknown or non-public slugs return
  `404`. The schema has no soft-delete column, so no additional deleted state
  exists.
- Book pages show title, authors, translators, language, ISBN, tags,
  description and downloadable formats. List relations are eager-loaded and
  legacy text is escaped by Blade.
- RTL/LTR comes from the stored language direction, with `ltr` and `en` as the
  fallback for missing or unknown languages. Catalogue cards also carry their
  own `dir` and `lang` attributes.
- Mobile-first layout, keyboard-visible focus, a skip link, semantic headings
  and accessible download controls.
- Primary covers and thumbnails are served from the private `local` disk
  through application routes. Books without covers show a local inline SVG
  placeholder.
- Downloads are served only for `pdf`, `epub`, `doc`, `txt` and `html`.
  `exe` and `apk` records remain private: they are not linked and their routes
  return `404`.
- Download responses use an attachment disposition, a sanitised display
  filename derived from `original_name`, and
  `X-Content-Type-Options: nosniff`. Imported HTML is served as
  `application/octet-stream`, never inline.
- Media paths are resolved only from database records. The resolver requires
  the path to stay under `books/legacy/{book_id}` (and
  `books/legacy/{book_id}/files` for downloads), rejects absolute paths,
  empty/`.`/`..` segments, symlinked path components and any real path outside
  the expected private tree. File records must belong to the requested book.
- The `local` disk no longer registers Laravel's generic `/storage/{path}`
  serving route (`serve => false`), so private files cannot bypass the
  catalogue's visibility, ownership and format checks.
- Catalogue, book and media requests do not update `view_count`,
  `download_count` or any other row.

### Routes

| Method | Path | Name |
| --- | --- | --- |
| GET | `/` | `books.index` |
| GET | `/books/{slug}` | `books.show` |
| GET | `/books/{slug}/cover` | `books.cover` |
| GET | `/books/{slug}/cover/thumbnail` | `books.cover.thumbnail` |
| GET | `/books/{slug}/files/{file}` | `books.files.download` |

Search and language filtering use the query parameters `q` and `lang` on
`GET /`, for example `/?q=...&lang=az-Latn`.

### Verification

- Synthetic feature tests use the isolated in-memory SQLite database
  (`:memory:`) with `PRAGMA foreign_keys = 1` and temporary fake local storage.
  They cover draft visibility, unknown slugs, Unicode slugs, pagination and
  stable ordering, escaped legacy text, missing covers and files, mismatched
  book/file IDs, absolute and traversal paths, symlink escapes, blocked
  formats, safe attachment headers, the removed storage route and unchanged
  counters.
- Search tests additionally cover title, author and translator matches;
  Persian and Arabic- and Latin-script Azerbaijani queries; exact-script
  limitations for non-ASCII case and Arabic/Persian variants; blank and
  invalid input; literal `%`, `_` and escape characters; no results; duplicate
  suppression; draft exclusion; pagination retaining `q`; and unchanged
  counters.
- Language-filter tests additionally cover the accessible selector and stored
  codes; distinct `az-Arab` and `az-Latn` filters; “All languages” including
  `NULL` language books; combined search and language filtering; draft
  exclusion; unknown, non-string and invalid-UTF-8 values; empty results;
  pagination retaining `q` and `lang`; clear-search preserving the language;
  “All languages” preserving search text; and unchanged counters.
- `php artisan test` — **85 passed, 571 assertions**.
- `npm run build` completed successfully for the Tailwind/Vite views.
- Real-data loopback HTTP checks passed functionally: catalogue `200`,
  published book with cover `200`, cover and thumbnail `200 image/jpeg`,
  representative PDF download `200 application/pdf` with attachment and
  `nosniff` headers, published book without cover `200` with placeholder,
  draft `404`, unknown book `404`, direct `/storage/...` path `404`.
- The real-data check did **not** verify the required read-only guarantee. The
  launcher used `chmod 0444` on `database/database.sqlite` and started the
  server with `SESSION_DRIVER=array` / `CACHE_STORE=array`, but SQLite was not
  opened explicitly read-only (no read-only open flags or
  `PRAGMA query_only`), and the effective runtime session/cache configuration
  was not independently verified.
- The database SHA-256 hash was unchanged. This is recorded as **no detected
  change**, not as proof that writes were impossible. No journal/WAL/SHM files
  were observed, and the original `0600` file mode was restored afterwards.
- No public storage link was created.

### Remaining or deferred

- Browse facets, tags as search fields, legacy redirects, EPUB reader,
  OPDS/RSS, accounts, administration and deployment remain out of scope for
  this stage.
- No commit, push or deployment was performed.

## Implementation record — 2026-12-07 (Stage 03 completion)

This record extends the 2026-12-06 catalogue work with the remaining Stage 03
surface: homepage and navigation, contact intake, OPDS, the browser EPUB
reader and the protected administration panel. The earlier catalogue, search,
language filter and private-media behaviour is preserved.

### Public application

- Homepage at `/` with a recent-books section and an optional featured section.
  Recent order is `updated_at DESC, id DESC`; this measures when the catalogue
  record was last updated, not a publication date. Featured books come only
  from the explicit `books.featured` flag and must be published. The featured
  section is omitted when empty.
- Catalogue moved to `/books`; `/` is the homepage. Legacy root catalogue URLs
  with `q`, `lang`, `format` or `page` redirect to `/books` with the supported
  parameters preserved. Unknown root parameters do not trigger a redirect.
- Shared navigation links the homepage, catalogue, OPDS feed and contact page.
- Contact page at `/contact` with a validated form and private intake. The
  contact rate limiter is named `contact` and allows 5 submissions per minute
  per IP. Contact details are read only from optional `config/contact.php`
  environment values; no details are invented.
- OPDS acquisition feed at `/opds`, 50 books per page. It includes only
  published books with at least one downloadable-format file record and uses
  absolute application download URLs. Response type is
  `application/atom+xml;profile=opds-catalog;kind=acquisition; charset=UTF-8`.
- Catalogue format filter uses `BookFile::DOWNLOADABLE_FORMATS`
  (`pdf`, `epub`, `doc`, `txt`, `html`) and an existence query, so a book with
  several matching files still appears once. EXE and APK remain unlisted and
  unserved.

### Browser EPUB reader

- Reader shell at `/books/{slug}/read/{file}` and frame at
  `/books/{slug}/read/{file}/frame`. Only published books and EPUB file
  records belonging to that book are accepted; missing or unreadable files
  return `404`.
- The book renders inside a sandboxed iframe with `sandbox="allow-scripts"`
  (opaque origin). The reader uses maintained `epubjs@0.3.93` with `jszip`.
  Book scripts and popups are disabled, and book HTML is never inserted into
  the application document.
- The signed content route (`books.reader.content`) is protected by Laravel's
  `signed` middleware, served with `application/epub+zip`, `nosniff`,
  private/no-store caching and a CORS header for the reader. The frame carries
  a restrictive CSP and `Referrer-Policy: no-referrer`.
- `public/reader.js` removes active content and remote resources from rendered
  documents, strips event-handler and remote `src`/`href` attributes, blocks
  non-fragment link navigation, and injects a restrictive meta CSP into each
  rendered document.
- Reader failures are reported in the frame and shell. An `openFailed` event
  and a 20-second timeout now surface the fallback for unreadable or hanging
  EPUBs instead of leaving the reader on an indefinite loading state.

### Administration panel

- Authentication uses the existing `users` table. Sign-in accepts username or
  email and is rate-limited (5 attempts per minute per login/IP). Logout is a
  CSRF-protected POST. Public registration is available at `/register`,
  rate-limited to 5 attempts per minute per IP. Registration accepts a name,
  unique email, and confirmed password; the name maps to the existing
  `username` login identifier. New accounts always receive the `member` role
  and are active regardless of client-supplied role or privilege fields.
  Email verification is not currently required or configured, so registration
  signs the new member in immediately.
- Ordinary members have an `/account` ("My account") page showing only their
  own username, email, role and join date, plus a CSRF-protected "Change
  password" form. Changing a password requires the current password and a
  confirmed new password of at least 8 characters; only the authenticated
  user's own password is updated, using Laravel's hashing. Passwords and hashes
  are never displayed, prefilled, flashed back or logged. After sign-in,
  members default to that page while administrators keep the admin dashboard
  default. Intended destinations are preserved except that members are never
  redirected into `/admin`. The signed-in navigation shows "My account" and a
  CSRF-protected POST "Log out"; guest navigation is unchanged.
- Member submissions live under `/account/submissions`. Members can create,
  edit, upload files to, and remove only their own submissions. Ownership is
  server-set from the authenticated user and a server-controlled
  `is_member_submission` marker is required in addition to
  `created_by_user_id`, so existing catalogue books never become member-editable.
  New submissions are stored as `draft` with `review_status = pending`; edits
  always hide the book again and increment a revision counter. Removal sets
  `removed_at` and keeps files intact. Pending, rejected and removed records
  remain invisible on every public surface because public queries require
  `status = published` and `removed_at` to be null, including OPDS, downloads,
  the reader and previously issued signed reader URLs.
- Administrators review submissions at `/admin/submissions`. Approving requires
  the revision shown on the review page and publishes that exact revision;
  stale approvals are rejected. Rejecting stores an optional note. Restoring a
  removed submission returns it to `draft` and `pending`, never directly to
  published. Generic admin publish/edit actions cannot publish an unapproved
  member submission. Reviewer, outcome and revision are recorded through the
  existing audit log.
- Private favorites live under `/account/favorites`. Members can favorite only
  published catalogue books and remove their own favorites even after a book is
  unpublished. A unique `(user_id, book_id)` constraint prevents duplicates.
  Favorites never grant ownership or edit permission, and the list hides the
  details of books that are no longer public.
- Every `/admin` route uses `auth` plus the `admin` middleware. The middleware
  rejects anonymous users, logs out inactive accounts, and returns `403` for
  authenticated non-administrators. Deactivation, demotion or deletion removes
  access on the next request.
- Password setup and reset use Laravel's signed, time-limited reset flow.
  Public registration and password reset require a confirmed password of at
  least 8 characters. Administrators may optionally set and confirm an initial
  password when creating an account (also 8 characters), or replace it when
  editing without entering a value to keep the current password. Passwords are
  hashed with Laravel's mechanism and are never displayed, prefilled, flashed
  back or written to audit details. Administrators can still send a setup link
  instead; new accounts may start without a password.
- Admin dashboard, Books, Users, Files and Messages modules:
  - Books: search, status/featured filters, create, edit, publish, unpublish,
    feature, unfeature, recoverable delete and restore. Slugs are generated
    uniquely when blank and validated when supplied.
  - Submissions: pending member submissions with revision-aware approve/reject
    actions and a removed-submission restore queue.
  - Users: search, role/status filters, create, edit, deactivate, reactivate,
    recoverable delete, restore and password-link sending. The last active
    administrator cannot be deleted, deactivated or demoted; the check runs
    inside a transaction with a row lock.
  - Files: list/filter book files, covers, gallery images and thumbnails;
    upload, metadata edit, preview/download, replace and delete. Uploads are
    validated by extension, size, MIME type and content signature (PDF
    signature, EPUB `mimetype` + container, image decode). EXE and APK are
    rejected. New bytes are stored before the record is switched; failed saves
    clean up and unreferenced old bytes are removed.
  - Messages: private inbox with status/search filters, explicit mark
    read/unread, internal notes, archive/restore and permanent delete. Viewing
    a message does not change its state. Message bodies and notes are never
    written to audit details.
- Destructive actions use POST/DELETE with CSRF and a confirmation step. GET
  routes do not mutate records.
- Sensitive administration actions write an `audit_logs` row with the actor,
  action, auditable type/id and non-sensitive details. Passwords, reset tokens,
  message bodies, notes and private storage paths are excluded.

### Additive schema

`database/migrations/2026_12_07_000000_add_stage03_administration.php` adds:

- `books.featured`, `books.deleted_at` and a `(status, featured)` index.
- `users.is_active`.
- `contact_messages.internal_note`.
- `book_files.mime_type`, `book_files.size` and `book_files.updated_at`.
- The `audit_logs` table.

Historical migrations are untouched. The migration has **not** been applied to
the real development database.

### Routes added in this increment

| Method | Path | Name |
| --- | --- | --- |
| GET | `/` | `home` |
| GET | `/books` | `books.index` |
| GET | `/contact` | `contact.show` |
| POST | `/contact` | `contact.store` |
| GET | `/opds` | `opds.index` |
| GET | `/books/{slug}/read/{file}` | `books.reader.show` |
| GET | `/books/{slug}/read/{file}/frame` | `books.reader.frame` |
| GET | `/books/{slug}/read/{file}/content` | `books.reader.content` |
| GET | `/login` | `login` |
| POST | `/login` | `login.store` |
| POST | `/logout` | `logout` |
| GET | `/reset-password/{token}` | `password.reset` |
| POST | `/reset-password` | `password.store` |
| GET | `/admin` | `admin.dashboard` |
| — | `/admin/books...` | `admin.books.*` |
| — | `/admin/users...` | `admin.users.*` |
| — | `/admin/files...` | `admin.files.*` |
| — | `/admin/messages...` | `admin.messages.*` |

The legacy `/?q=...`, `/?lang=...`, `/?format=...` and `/?page=...` forms
redirect to `/books` with the supported parameters retained.

### Verification

- Full isolated suite: `php artisan test` — **170 passed, 1349 assertions**.
  Tests use `:memory:` SQLite with `PRAGMA foreign_keys = 1` and
  `Storage::fake('local')`; isolation is asserted in each new admin test.
- Focused suites:
  - `ReaderTest` — 7 passed, 71 assertions.
  - `AdminAuthTest` — 8 passed, 79 assertions.
  - `AdminBookTest` — 7 passed, 78 assertions.
  - `AdminUserTest` — 10 passed, 89 assertions.
  - `AdminFileTest` — 9 passed, 76 assertions.
  - `AdminMessageTest` — 8 passed, 63 assertions.
- `npm run build` completed successfully and copied `jszip` and `epubjs` into
  `public/vendor/`.
- Browser verification used headless Chrome against an isolated temporary
  SQLite database and synthetic EPUBs. Because headless `--dump-dom` does not
  fire `requestAnimationFrame`, the verification harness patched rAF only in
  the harness; the application code was not changed for this. Verified:
  - LTR EPUB rendered the synthetic chapter text; `reader-status` became
    `Book loaded`.
  - RTL EPUB rendered with `dir="rtl"` and the RTL chapter text.
  - A chapter `<script>` did not execute (`data-script-ran` absent); remote
    `img src` and `a href` attributes were removed; a restrictive CSP meta tag
    was present in the rendered document.
  - A corrupt EPUB produced `Reader unavailable`, made the fallback visible,
    and did not create a nested book frame.
  - The shell iframe has `sandbox="allow-scripts"` and the synthetic book text
    did not appear in the application document.
  - The signed content route rejected unsigned/tampered URLs (feature tests).
- Temporary verification files, the temporary database, the harness and the
  synthetic EPUBs were removed. The real development database, `.env`, legacy
  application and private catalogue assets were not modified.

### Remaining, limitations and approvals needed

- The additive migration has not been run against the real database. Applying
  it, creating the first administrator account and sending real password links
  require separate owner approval.
- No real data import, asset copy, commit, push or deployment was performed.
- Admin workflows are verified by feature tests; the admin UI itself was not
  browser-automated. The reader was browser-verified as described above.
- SQLite `LIKE` limitations and Arabic/Persian normalization limits from the
  earlier catalogue record still apply.
- `CURRENT_STAGE.md` was not edited and Stage 04 was not started.

## Implementation record — 2026-12-13 (OPDS footer link)

- The shared public footer now shows a visible “OPDS Catalog” link on the
  homepage and catalogue. It uses the existing named route `opds.index` through
  `route('opds.index')`; no new route or hard-coded URL was added.
- Commit `d1a4f0f31094b246c38012584e57dbe7bb67cc1a` — “Add OPDS catalog link to
  public footer” — changed `resources/views/layouts/app.blade.php` and
  `tests/Feature/HomepageNavigationTest.php`.
- Reported automated results: the focused footer test passed with 8 assertions;
  the combined navigation and OPDS regression run passed with 17 tests and 148
  assertions.
- Manual observation: the owner confirmed that the footer link is visible and
  that `/opds` opens in a browser.
- Pending: real OPDS client verification. Load the catalog in an OPDS client,
  download a public EPUB, and open it in the client.
