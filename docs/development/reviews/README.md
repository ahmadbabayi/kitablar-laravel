# Prompt reports and review gates

The agent returns one report in chat per prompt. The owner forwards it for review before the next prompt is approved. Do not write a report into the repo or update `CURRENT_STAGE.md` unless explicitly asked.

## Report template

```text
Prompt ID / stage:
Outcome: PASS | PARTIAL | BLOCKED
Approved scope and actual actions:
Environment / real paths and Git baseline (if applicable):
Evidence: checks run, results and reproducible summaries:
Reconciliation: counts and denominators; confirmed zero vs. unknown:
Missing, ambiguous, excluded or deferred items:
Changes: files / Git state / database and asset writes (or none):
Safety checks: source untouched; backup/restore evidence if applicable:
Acceptance criteria met / not met:
Next requested approval (do not proceed):
```

`PASS` means the prompt's acceptance criteria were met, not permission to advance. For a partial or blocked result, name the missing evidence, impact and smallest safe follow-up. Redact secrets, raw private data, environment credentials and sensitive rows. Cite public references and non-sensitive evidence only.

Review checks: scope and authorization, trustworthy evidence, reconciliation and exceptions, protection of legacy sources, and whether to accept, request a correction or keep the gate blocked.
