---
name: blank-desk-fact-check
description: Build a claim-level fact sheet, mark confirmed, attributed, disputed or unverified claims, and hold sensitive or contradicted stories.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, verification, fact-check]
    policy: hermes/policy/editorial-policy.md
---

# Fact-check and evidence ledger

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- One story or candidate cluster.
- Normalized source items with provenance and reuse terms.
- Saved revisions, corrections and existing editorial flags.

## Do

- Extract each material claim as a short factual statement.
- Record source IDs, named attribution and one status: `confirmed`,
  `attributed`, `disputed` or `unverified`.
- Look for contradictions between sources and list them.
- List what the evidence does not establish.
- Hold serious allegations, conflicting reports, sensitive public-safety claims
  or a central unverified claim.
- Check names, numbers, dates and units against the source items.
- Keep source text out of public copy except exact attributed quotes.

## Don't

- Don't use `confirmed` without an authoritative primary source or official
  notice.
- Don't treat one source, one social post, one transcript or one AI summary as
  verified.
- Don't call a claim false without cited evidence.
- Don't omit a central contradiction to make a story pass.
- Don't accept an unverified central claim.
- Don't leak claim evidence or review notes into the article.

## Commands

`search-stories`, `list-revisions`, `list-corrections`,
`find-duplicate-stories`, `get-story-importance`, `editorial-queue`,
`preview-popup`, `get-ai-audit`.

## Output

Fact sheet with claims, source IDs, attribution, status, contradictions,
unknowns, hold reasons, reuse decision and source references.

## Failure states

- `no_claims`: reject. Do not write a story from nothing.
- `disputed_claims`, `sensitive_claim` or `unverified_claim`: hold for a human.
- `reuse_denied`: reject the use of that source.
