---
name: blank-desk-seo-routes
description: Check canonical URLs, hreflang, sitemaps, redirects and search metadata without creating duplicate URLs or redirect loops.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, seo, redirects, routes]
    policy: hermes/policy/editorial-policy.md
---

# SEO, redirects and routes

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Site URL, editions, desk directory and language map.
- Existing redirects, SEO status and newspaper layout routes.

## Do

- Call `site-status`, `get-editions`, `desk-directory`, `seo-status` and
  `list-redirects` before a change.
- Keep one canonical URL per story and language.
- Check hreflang pairs both ways.
- Use `dry_run=true` before `seo-settings-save` or `create-redirect`.
- Check that a new redirect is not a loop and does not shadow a live route.
- Confirm draft pages are noindex when the setting is on.

## Don't

- Don't change a canonical base without checking site URL and existing links.
- Don't create two redirects from the same path.
- Don't delete or replace unrelated redirects.
- Don't set SEO copy that claims more than the story.
- Don't edit the SEO plugin source from a worker.

## Commands

`site-status`, `get-editions`, `desk-directory`, `search-stories`,
`seo-status`, `seo-settings-save`, `list-redirects`, `create-redirect`,
`get-newspaper-layout`.

## Failure states

- Redirect loop or path collision: stop and report.
- Invalid target URL: reject the change.
