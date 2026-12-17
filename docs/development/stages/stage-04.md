# Stage 04 — Publish the Azerbaijani Turkish lessons on Kitablar

Work in `~/projects/kitablar-laravel`. Preserve Stages 01–03 and unrelated changes.

## Source and reading order

- Source: the site owner's blog at `https://torkiaz.blogix.ir/`. Inspect the available archive, pagination, and individual post pages before copying. Build a manifest of post titles, original URLs, and original reading order. Use full posts, not homepage excerpts. If a post or its order cannot be verified, report the gap instead of guessing.
- Present posts from oldest to newest, starting with «مقدمه یادگیری ترکی آذربایجانی» and ending with «مراجع و منابع زبان ترکی آذربایجانی», assuming the full archive confirms these endpoints. For posts sharing a date, preserve the blog's relative publication order; do not sort by title or merge separate posts with the same title, such as the two morphology lessons.
- Preserve original prose, Azerbaijani spelling and examples, headings, lists, and reference links. Do not translate or silently rewrite. Retain a link to the original post on each lesson. Copy only article content; exclude blog navigation, comments, counters, scripts, and embeds. Review imported markup and use the project's safe rendering conventions; do not render arbitrary source HTML.

## Site experience

- Add a separate public lesson index (e.g. `/learn/azerbaijani` if available) and a stable URL per lesson. The index shows the lessons in reading order; each lesson has previous/next links where applicable and a link back to the index.
- Add one visible Persian link on the homepage below the introduction/search area: «آموزش زبان ترکی آذربایجانی». Point it to Kitablar's lesson index, not the external blog. Keep the current homepage copy, search, and browse controls intact.
- Use the public layout. Set the Persian article area to `lang="fa" dir="rtl"`; mark Azerbaijani Latin examples `lang="az-Latn" dir="ltr"` where appropriate so examples and punctuation remain readable. Use existing theme styles and check mobile, light/dark mode, and keyboard focus.
- Prefer version-controlled local content suited to the existing project. No CMS, schema changes, live fetching from the blog during page requests, or changes to catalog search, the reader, or OPDS.

## Verification and handoff

Verify the homepage link, the manifest order, and first/middle/last lesson navigation. Compare the imported articles with the full originals, especially the two morphology posts, mixed-direction examples, and source links. Add focused tests for the homepage link, lesson order, and lesson navigation; use an isolated test database if needed. Report changed paths, any source gaps, automated results, and browser checks still pending. Do not run real migrations, stage, or commit.
