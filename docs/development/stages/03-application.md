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
