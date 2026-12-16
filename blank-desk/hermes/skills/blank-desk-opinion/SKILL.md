---
name: blank-desk-opinion
description: Edit opinion and analysis copy so facts stay separate from views, claims are attributed and the evidence supports the argument.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, opinion, analysis, review]
    policy: hermes/policy/editorial-policy.md
---

# Opinion and analysis editing

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Opinion draft, author and section.
- Verified fact sheet and source references.
- House rule for labelling opinion and analysis.

## Do

- Label opinion and analysis clearly for readers.
- Keep factual claims accurate and attributed.
- Check that the argument follows from the evidence.
- Separate the writer's view from news reporting.
- Keep headline and excerpt honest about the piece being opinion.
- Ask a human editor to approve sensitive or legally risky opinion.

## Don't

- Don't present opinion as neutral news.
- Don't invent facts, quotes or poll results to support a view.
- Don't use an unverified claim as proven.
- Don't hide the author or use an AI byline where the site requires a human
  opinion author.
- Don't edit a writer's view into a different argument without their editor.

## Commands

`search-stories`, `editorial-queue`, `list-revisions`, `create-draft`,
`propose-revision`, `list-editorial-templates`.

## Output

A clean opinion draft or revision with a clear label and evidence notes for the
human editor.

## Failure states

- Missing evidence for a factual claim: flag it, do not pass.
- Sensitive topic: hold for the opinion editor and editor-in-chief.
