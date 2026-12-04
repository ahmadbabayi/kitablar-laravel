# 04 — Infrastructure

Copy and verify assets, rehearse recovery, and keep release and cleanup as separate decisions.

## Prompt 04A — Read-only storage, backup and release plan

```text
Read AGENTS.md and accepted stage reports. Make no changes. Propose explicit Laravel disk/root and visibility settings for downloadable files and covers. Confirm capacity assumptions, permissions, and which assets must be served through the application. Design a private copy manifest with legacy book and file identities, source and target relative keys, bytes, SHA-256, and result. Include separate cover and thumbnail roles, unexpected assets, path validation, case collisions, symlinks and rerun/no-overwrite handling. Prefer stable storage names and readable book URLs; retain verified legacy route aliases and, where useful, a readable download filename.

Plan independently stored backups outside data/ for the SQL dump and full asset tree, including material not selected for migration. Specify integrity verification, isolated restore rehearsal, cutover checks, rollback triggers, and how to preserve changes that occur after release. Provide exact candidate sources and destinations for separate approval. No copy, backup creation, deployment or cleanup is authorized by this prompt. Return the plan and stop.
```

## Prompt 04B — Approved copy and recovery rehearsal

```text
Proceed only with independently approved backup, copy and rehearsal targets. Do not move or modify any legacy source. Verify the approved roots, free space and path containment; reject unsafe paths and collisions. Copy book files and covers into the approved Laravel storage destination, not Git. For each approved asset, record provenance and compare source and destination byte counts and SHA-256; reuse an existing target only when it matches, otherwise stop and report. Report missing or extra inputs separately; never hide them with placeholders. Verify representative download and EPUB behavior and cover visibility in the approved isolated environment.

If separately approved, create independent SQL and full asset backups outside data/ and rehearse recovery into approved isolated targets. Do not alter the source or perform cutover. Return the standard report with reconciliation, integrity and restore evidence, and unresolved exceptions. Stop for review.
```

## Prompt 04C — Separately authorized cutover

```text
Proceed only with a separately approved release target, runbook and rollback plan. Confirm verified recoverable backups and accepted inventory/mapping exceptions. Verify the intended environment before every mutating step. Only run production migrations, imports, publishing or traffic changes when each is explicitly in the approved scope. Check representative catalogue, search, canonical and legacy URLs, downloads, covers, EPUB reading and visibility after release. Stop on a rollback trigger and follow only the authorized rollback actions. Preserve the old source and independent backups. Report outcomes and stop; do not delete data/.
```

## Prompt 04D — Separate source-retirement decision

```text
Begin with a read-only review. Identify the exact real path proposed for removal, its contents, verification and restore evidence for independently stored SQL and complete asset backups, and proof that the site and rollback no longer depend on that directory. Confirm the accepted release and retention requirements. Report any dependency, uncertainty or mismatch and recommend retention in those cases. Do not remove anything on the basis of this prompt or prior release approval. If the owner subsequently issues an explicit removal instruction for the exact verified scope, treat removal as a separate task and report its outcome. Do not remove independent backups or other legacy project files.
```
