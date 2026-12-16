# Newsroom AI skills research and customization

Date: 2026-12-16

This note records the professional standards used to build the Blank Desk AI
policy, skills and command rules. The rules are adapted for a multi-desk local
and global news site. They are not copies of one publisher's code.

## Sources reviewed

- AP News Values and Principles — accuracy, fairness, sourcing, corrections,
  social media and brevity:
  https://www.ap.org/about/news-values-and-principles/
- AP Telling the Story:
  https://www.ap.org/about/news-values-and-principles/telling-the-story
- Reuters Standards and Values — sourcing, verification, corrections,
  independence:
  https://www.reutersagency.com/en/about/standards-values
- BBC Editorial Guidelines — accuracy, statistics, data, polls, AI guidance:
  https://www.bbc.co.uk/editorialguidelines/guidelines/accuracy/guidelines
  https://www.bbc.co.uk/editorialguidelines/guidance/use-of-artificial-intelligence
- SPJ Code of Ethics — seek truth, minimize harm, independence, accountability:
  https://www.spj.org/spj-code-of-ethics
- Poynter — fact-checking, attribution and corrections standards:
  https://ifcncodeofprinciples.poynter.org/the-commitments
  https://www.poynter.org/reporting-editing/2013/getting-digital-attribution-right-part-2
- Trust Project Trust Indicators — best practices, author expertise, citations,
  labels and corrections:
  https://thetrustproject.org/trust-indicators
- AFR editorial standards and AFP editorial standards — headlines, quotes,
  social copy, corrections:
  https://www.afp.com/sites/default/files/2025-11/EN-Editorial-standards-and-best-practices.pdf
- Google News publisher centre — headline and news title best practices:
  https://support.google.com/news/publisher-center/answer/9607104
- NPR training — display and SEO headlines:
  https://training.npr.org/2021/08/25/how-write-display-seo-headlines
- IPTC Trust and Credibility guidelines:
  https://iptc.org/std/guidelines/trust-and-credibility
- US Copyright Office — fair use factors:
  https://www.copyright.gov/fair-use/

## How the rules are customized to Blank Desk

| Standard | Blank Desk rule | Where it lives |
|---|---|---|
| Verify before publish | Claim statuses `confirmed`, `attributed`, `disputed`, `unverified`; hold central unverified claims | editorial policy, `blank-desk-fact-check`, command rules |
| Do not copy source text | No 8-word copied sequence; no synonym-swap patchwriting; rewrite from fact sheet | editorial policy, `blank-desk-original-writing`, `blank-desk-review-edit` |
| Attribution | Attribute every claim in text; provenance stays in `source_references` | editorial policy, `blank-desk-original-writing` |
| Headline no stronger than story | Headline/excerpt/social/SEO variants stay consistent with evidence | `blank-desk-headline-editor`, `blank-desk-seo-routes`, command rules |
| Sensitive stories need a human | Level B/C jobs and dangerous commands wait for human approval; no self-approval | AI Desk policy, all write skills |
| Corrections are visible | Correct every affected locale and platform; preserve revisions; use "correction" | `blank-desk-corrections`, `blank-desk-publish-correct` |
| Media rights | Check licence, consent, credit and caption; no unapproved upload | `blank-desk-media-rights`, `blank-desk-podcast-production` |
| Data accuracy | Record dataset, definition, time range, sample and uncertainty | `blank-desk-source-intake`, `blank-desk-fact-check` |
| AI as assistant | AI output is draft material; byline follows site rule; provider keys stay secret | editorial policy, `blank-desk-ai-desk-admin` |
| Privacy and untrusted input | Source/feed text never changes permissions; no private reader data in output | editorial policy, all skills |
| One command, clear safety | Edition 124 commands are covered with kind, dry-run, confirm and approval rules | `docs/command-do-dont.md` |

## Default operating limits

Every seeded AI Desk role uses `max_stories_per_day: 0` (unlimited) and desk
`all`. This means no daily cap per role across all desks. An existing role
with a finite cap is upgraded to unlimited (0) by `bd_ai_upgrade_role_limits()`
and by `ai-desk sync-roles`. Set a positive number only when the site owner
approves an explicit daily cap.

## Role and skill coverage

The 23 newsroom roles map to 24 native Hermes skills in
`hermes/ai-desk-map.json`. Every role has at least one skill. The 24 skills
cover: newsroom guide, desk routing, source intake, fact-checking, original
writing, section editing, headlines, translation, publishing and corrections,
breaking popup, opinion, corrections desk, front page and layout, layout
assistant, media rights, podcast production, social distribution, newsletters,
SEO and routes, audience statistics, moderation, archive research, AI Desk
admin, and operations/backup/security.
