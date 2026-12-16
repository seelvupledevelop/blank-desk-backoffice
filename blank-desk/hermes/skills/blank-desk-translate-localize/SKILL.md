---
name: blank-desk-translate-localize
description: Create required language variants from the same verified evidence, preserving names, numbers, dates, units, quotes and uncertainty.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, translation, localization]
    policy: hermes/policy/editorial-policy.md
    contract: hermes/schemas/article-contract.json
---

# Translate and localize

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Approved fact sheet and source story in the original language.
- Target edition, target locale and required language list.
- Names, numbers, dates, units, quotes and legal terms from the fact sheet.

## Do

- Translate from the same fact sheet and evidence as the source variant.
- Preserve meaning, tone, register and ambiguity.
- Keep names, numbers, dates, units, attribution and uncertainty exact.
- Adapt currency and cultural context only when the local rule is clear.
- Flag an untranslatable idiom, legal term or cultural gap for a human.
- Check the translated headline against the full translated story.
- Produce a complete variant with a clean article contract.

## Don't

- Don't change a fact, claim or quote to fit the target market.
- Don't invent a local angle that the evidence does not support.
- Don't publish raw machine translation without human review.
- Don't back-translate a pickup quote and call it original reporting.
- Don't skip a required language variant.
- Don't translate private notes or claim evidence into public copy.

## Commands

`search-stories`, `get-editions`, `desk-directory`, `list-revisions`,
`create-draft`, `propose-revision`.

## Output

One complete variant for the target locale, linked to the same story group and
revision. Hold when the meaning is uncertain.
