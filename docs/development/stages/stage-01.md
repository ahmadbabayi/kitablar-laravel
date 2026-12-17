# Stage 01 — Improve the existing cover placeholder

Work in `~/projects/kitablar-laravel`. Implement only this stage and preserve unrelated changes.

## Goal

Books without a cover should look like they have a designed book jacket, not an empty frame or a title and author centered on a plain background. Upgrade the existing shared placeholder without changing real covers or the reader.

## Tasks

- Inspect the existing cover and placeholder partials and their callers in the public catalog, homepage, and book detail page. Improve the shared placeholder rather than creating a separate design for each page.
- Remove the book icon if it is still present. Build a CSS-only book jacket: use a rich, theme-compatible background (for example deep emerald with a subtle tone-on-tone gradient), a narrow shaded spine on the logical start edge, and a thin rule or inset border for depth. Use these details sparingly so the result still reads as a cover at thumbnail size. Do not add icons, illustrations, or generated images.
- Replace the centered title/author stack with an editorial layout: align text to the logical start, put the title in the upper third with comfortable inset padding, and place the author separately toward the lower part when present. Give the title strong contrast and visual hierarchy. Use RTL/LTR-aware alignment and support long titles without overlapping the author or overflowing the frame.
- Keep the existing cover dimensions and aspect ratio so the layout stays stable. Leave real covers, image-loading behavior, and the reader unchanged. Do not generate or store placeholder images.
- Preserve accessible book links and avoid redundant screen-reader announcements. Do not change private media access, storage, or catalog data.

## Verification and handoff

Check the catalog, book detail, and existing homepage cards with a real cover and a book without a cover. Include a long RTL title and a book with no author. Check light/dark modes and a narrow viewport. At thumbnail size, verify that it resembles a designed cover rather than a centered text panel, and that the spine, title, and author remain legible and do not overlap. Report changed paths and distinguish any checks performed from browser checks still pending. Use only synthetic fixtures and an isolated database if needed. Do not run real migrations, stage, or commit.
