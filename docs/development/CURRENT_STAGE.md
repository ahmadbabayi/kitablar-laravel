# Current stage — 04 Infrastructure (04B accepted; 04C deferred)

**State:** Stage 03 is complete. Stage 04B was functionally accepted. Stage 04C
remains deferred because backup and isolated restore readiness have not been
verified. Stage 04 is not complete.

**Stage 03:** The completion record dated 2026-12-07 covers the catalogue,
search, language filter, private media, homepage and navigation, contact intake,
OPDS feed, browser EPUB reader and protected administration panel. Its reported
full isolated suite result was 170 passed with 1349 assertions. The additive
Stage 03 migration has not been applied to the real development database, and
the record's other limitations still apply.

**OPDS footer link:** Commit `d1a4f0f31094b246c38012584e57dbe7bb67cc1a` added a
visible “OPDS Catalog” link to the shared public footer using the existing
named route `opds.index`. Reported automated results were a focused footer test
with 8 assertions and a combined navigation and OPDS regression run with 17
tests and 148 assertions. The owner manually confirmed that the footer link is
visible and that `/opds` opens in a browser.

**Stage 04:** The Stage 04 file records the 04A–04D prompts. 04B's functional
acceptance does not establish verified backups or a verified isolated restore,
so 04C cutover is not authorized. Applying migrations, importing data, copying
assets, deploying, cutting over and retiring the legacy source each remain
separate approvals. No historical migration, import or asset copy was rerun for
this documentation update.

**Pending verification:** Real OPDS client verification remains pending: load
the catalog in an OPDS client, download a public EPUB, and open it in the
client.

**Next candidate:** Verify backup and isolated restore readiness, then request
separate approval for 04C. Do not treat 04B acceptance as release approval.
