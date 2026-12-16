---
name: blank-desk-newsletter-campaigns
description: Draft and queue newsletter campaigns from published facts, with clear subject lines and no sends from the AI skill.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, newsletter, campaigns, distribution]
    policy: hermes/policy/editorial-policy.md
---

# Newsletter campaigns

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- List key, edition, language, subject, preheader and story links.
- Published stories with approved headlines and excerpts.
- Newsletter status and existing campaigns.

## Do

- Call `newsletter-status` before you draft.
- Use published stories and verified facts only.
- Keep the subject and preheader honest about the content.
- Use `draft-newsletter` to draft or edit one campaign. It never sends.
- Use `queue-newsletter` or `queue-morning-mail` only after a human approves
  the campaign and the list setting is on.
- Check `list-social-jobs` and `list-jobs` for queue state.

## Don't

- Don't send a newsletter directly from the AI skill.
- Don't use unpublished, held or unverified stories.
- Don't invent subscriber counts, offers or reader quotes.
- Don't queue the same campaign twice.
- Don't include private reader data or secrets.
- Don't send morning mail when the feature is off.

## Commands

`search-stories`, `newsletter-status`, `draft-newsletter`,
`queue-newsletter`, `queue-morning-mail`, `list-social-jobs`, `list-jobs`.

## Failure states

- Campaign not approved: stop at draft.
- List off or missing: report and wait for an operator.
