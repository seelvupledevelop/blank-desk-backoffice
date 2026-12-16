---
name: blank-desk-original-writing
description: Write original, neutral news copy from the verified fact sheet with attribution, clean headings and a byline that matches site policy.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, writing, rewrite, attribution]
    policy: hermes/policy/editorial-policy.md
    contract: hermes/schemas/article-contract.json
---

# Original writing from verified facts

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).
Contract: `hermes/schemas/article-contract.json`.

## Purpose

Turn a verified fact sheet into original copy. Source articles are evidence, not
text to copy. Add the context a reader needs.

## Inputs

- Fact sheet with claims, source references and hold reasons.
- Desk, locale, edition context, language, story group, revision and run ID.
- Site byline rule. If the site has no AI byline rule, use the normal author
  policy and never invent a human author name.

## Do

- Lead with the verified development and why it matters to this edition.
- Use fresh sentence and paragraph order. Do not follow the source structure.
- Use concrete verbs and natural, neutral language.
- Attribute every claim in text to the person or organization making it.
- Add context: background, impact, next step and what remains unknown.
- Keep headline, excerpt and body consistent.
- Keep `claim_evidence` and review notes out of the public body.
- Use the site's byline exactly as configured.

## Don't

- Don't copy 8 or more words in a row from a source.
- Don't patchwrite with synonym swaps or reordered clauses.
- Don't invent quotes, people, interviews, observation or first-hand reporting.
- Don't name the source publisher or add a `Source:` line if the house style
  keeps provenance in `source_references`.
- Don't use clickbait, filler, editorializing or false balance.
- Don't add a human author name or bio.
- Don't write when the fact sheet is held. Hold the story.

## Commands

`search-stories`, `get-editions`, `list-revisions`, `create-draft`,
`propose-revision`, `find-duplicate-stories`, `list-editorial-templates`.

## Output

`headline`, `slug`, `excerpt`, `body`, `source_references`, `claim_evidence`,
`editorial_status` and `review_reasons`. Start at `needs_review` until the
review gate passes.

## Failure states

- `invalid_contract` or `empty_fields`: fail and regenerate.
- `originality_copy`: reject the copy.
- `unsupported_headline`: review or reject.
- `held_fact_sheet`: do not write publishable copy.
