# 07 SEO and Distribution

One producer for titles, descriptions, canonicals, robots, social cards, schema, sitemaps.

Rules:
- Self canonical per language. Reciprocal hreflang per story group.
- Desk pages follow the same rule (BD-606): `/Italy/English/` claims itself as canonical and lists both
  languages of the desk as hreflang; `/Italy/Italian/` does the same. Both are built by `bd_landing_head()`
  from `Routes::url()` and `Routes::alternates()`.
- Keep drafts, previews, redirects, noindex pages out of sitemaps.
- News sitemap: check age window and per-file max on Google Search Central. Test both.
- Invalidate cache on publish, correction, canonical change, unpublish.
- Do not say IndexNow guarantees Google indexing.

Distribution: newsletters and social are queued jobs. No live send in tests.
