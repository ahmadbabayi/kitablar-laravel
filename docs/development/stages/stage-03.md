# Stage 03 — Add a useful footer and an OPDS guide

Work in `~/projects/kitablar-laravel`. Implement only this stage and preserve unrelated changes.

## Goal

Give readers a consistent way to find site information, contact support, and learn how to use the OPDS catalog without opening raw XML by accident.

## Tasks

- Inspect the public layout, existing footer and contact route, and the OPDS route and feed before editing. Add a compact footer to the shared public layout, not the admin or reader frame. Include “About Kitablar”, “Contact and support”, and “OPDS guide”. Reuse the existing About destination or link to the homepage introduction from Stage 02. Reuse the public contact page; do not invent contact details or policies.
- Add a human-readable OPDS guide on a separate public route, such as `/opds-guide` if available. Explain that OPDS lets compatible reading apps browse the catalog and open or download supported books. Give short, app-independent steps: open the app’s catalog settings, add a catalog, and paste the feed URL.
- Display the full feed URL generated from the existing named route and make it easy to select and copy. If adding a copy button, use the existing JS/CSP conventions and keep manual copying available. Label any direct feed link as a feed, not as the guide.
- Keep `/opds` and its machine-readable response unchanged. Use existing theme styles and check keyboard focus, mobile layout, and light/dark modes.

## Verification and handoff

Check footer destinations, guide rendering, and the unchanged OPDS response. Verify the displayed URL uses the intended public HTTPS origin before release. Report whether an actual compatible reading app was checked; if not, leave that as an explicit owner check. Report changed paths and separate automated checks from browser/client checks. Do not change the schema, run real migrations, stage, or commit.
