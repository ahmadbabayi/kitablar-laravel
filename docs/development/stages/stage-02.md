# Stage 02 — Complete the homepage

Work in `~/projects/kitablar-laravel`. Implement only this stage and preserve unrelated changes. Reuse the shared book-card and cover treatment from Stage 01.

## Goal

Make `/` a useful entry point: explain what Kitablar offers and give visitors a clear path to search or browse without turning the homepage into a second catalog.

## Tasks

- Inspect the current homepage controller/view, catalog routes and search parameters, and featured/recent sections before editing.
- Add a short, factual introduction, a prominent search form that sends queries to the existing catalog, and a clear “Browse all books” link. Reuse route names and the existing query parameter; do not duplicate search logic.
- Keep or refine the featured and recently added sections, using the existing book cards. Show only publicly visible books, keep each section short, and handle empty sections without displaying blank grids.
- Add “Browse by language” links using existing catalog languages and the current language filter; do not hard-code IDs or add catalog data.
- Match the site’s visual style. Verify mobile layout, keyboard focus, and light/dark rendering. Keep the existing legacy homepage-query redirects and public catalog behavior intact.

## Verification and handoff

Check that search, browse, language links, and book cards lead to the expected destinations. Review populated and empty sections and verify that unpublished books do not appear. Report changed paths and separate automated checks from browser review. Use only an isolated database and synthetic fixtures for automated checks. Do not change the schema, run real migrations, stage, or commit.
