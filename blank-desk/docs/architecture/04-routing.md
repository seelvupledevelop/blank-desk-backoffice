# 04 Routing

Required URLs:
- `/` Global home.
- `/Editions/`
- `/Global/`
- `/Rome/`
- `/Rome/Italian/`
- `/Rome/Italian/Economy/`
- `/Rome/Italian/Economy/name-of-the-article` — no trailing slash.
- `/Brussels/Dutch/`, `/Brussels/French/`, `/Brussels/German/`, `/Brussels/English/`
- `/Italy/English/`, `/Italy/Italian/` — desk pages, one per language (BD-606).

Desk page rules (BD-606):
- A desk page lists only its own language and only `publish` stories. A draft never appears.
- `/Italy/` has a `primary_language` (`it`), so it answers 301 to `/Italy/Italian/`. A desk without
  `primary_language` keeps its desk page.
- Every desk page claims one canonical URL and one `rel="alternate" hreflang` link per language of the desk.
  Both are built by `Routes::url()` and `Routes::alternates()`, never typed by hand.
- A desk or list page redirect ends with `/`; an article URL has no trailing slash.
- Unknown desk, unknown language, unknown section: 404. `/Italy/German/` is 404.

Rules:
- Store codes (`rome`, `it`, `economy`) and public segments (`Rome`, `Italian`, `Economy`) apart.
- One route registry builds URLs and resolves URLs.
- Unknown or draft: 404. Do not leak private drafts.
- Old routes: permanent redirect to the new canonical URL.
- Reserve system paths: wp-admin, REST, feeds, sitemaps, webhooks.

## Local desks, directory and Global appearance
- 36 local city desks route through the same registry as Global, e.g. `/Sydney/English/Economy/`, `/Tokyo/Japanese/Business/`.
- `GET /blank-desk/v1/directory` returns Global, countries -> cities -> desk codes, the 36-city production roster count, allowed languages and sections. The admin Directory screen (`bd-directory`) renders the same data.
- Story translations share `bd_story_group`: each language has its own URL and appears in `bd_story_translations()`.
- A Global story with `bd_local_desks` containing a desk code appears on that desk's landing page (`bd_landing_story_ids()`) while its canonical URL stays `/Global/...`. No copy and no redirect are created.
