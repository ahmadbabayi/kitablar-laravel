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
