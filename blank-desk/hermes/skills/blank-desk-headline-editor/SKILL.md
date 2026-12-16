---
name: blank-desk-headline-editor
description: Write headlines, excerpts and A/B variants that are supported by the evidence, stand alone and avoid clickbait.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, headlines, excerpts, ab-test]
    policy: hermes/policy/editorial-policy.md
    contract: hermes/schemas/article-contract.json
---

# Headline and excerpt editor

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Story ID, language, section, approved revision and body.
- Fact sheet and evidence status.
- Existing A/B test data from `headline-ab`.

## Do

- Lead with the verified development, not a side detail.
- Make the headline stand alone and make one main point.
- Use an active verb and concrete words. Keep who and where clear.
- Keep the excerpt a true summary of the body.
- Check that names, numbers, dates and units match the body.
- Keep A/B variants factually consistent. Test wording, not facts.
- Check the new headline against the full story before proposing it.

## Don't

- Don't use a headline that is stronger than the evidence body.
- Don't use clickbait, misleading questions or a curiosity gap.
- Don't drop a key caveat to make the headline shorter.
- Don't use "shocking", "crisis", "exposed" or "confirmed" unless the fact
  sheet supports it.
- Don't propose a headline that contradicts another language variant.
- Don't change the story body through a headline request.

## Commands

`search-stories`, `list-revisions`, `headline-ab`, `propose-revision`,
`list-editorial-templates`, `find-duplicate-stories`.

## Output

New headline and excerpt in a revision proposal. Explain the evidence reason in
one short note.
