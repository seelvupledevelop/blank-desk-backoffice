---
name: blank-desk-archive-research
description: Search stories, issues, series, templates and corrections to answer archive and research questions with exact references.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, archive, research, read-only]
    policy: hermes/policy/editorial-policy.md
---

# Archive and research

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Research question, date range, desk, language or series name.
- Archive, issue, series, template and correction records.

## Do

- Use `search-stories` with narrow terms and filters.
- Check `list-issues`, `list-series`, `list-revisions`, `list-corrections`,
  `list-flags`, `list-editorial-templates` and `list-crowdfund` for context.
- Use `find-duplicate-stories` before suggesting a new story.
- Quote exact titles, dates, IDs and URLs in the answer.
- Say when the archive has no record.
- Keep old facts dated. Do not present archive copy as current news.

## Don't

- Don't change stories, layouts, flags or templates from this read-only skill.
- Don't fill a gap with memory guesswork.
- Don't merge two people or organisations with a similar name without evidence.
- Don't expose private reader data.
- Don't treat a correction record as a new story.

## Commands

`search-stories`, `list-issues`, `list-series`, `list-editorial-templates`,
`list-revisions`, `list-corrections`, `list-flags`,
`find-duplicate-stories`, `list-crowdfund`, `get-editions`.

## Output

A concise evidence list with story IDs, titles, dates, links and the exact
archive location. No site change.
