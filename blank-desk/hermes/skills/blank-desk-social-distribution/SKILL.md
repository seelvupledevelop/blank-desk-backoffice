---
name: blank-desk-social-distribution
description: Queue factual social posts for published stories with attribution, context and no clickbait or unverified claims.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, social, distribution]
    policy: hermes/policy/editorial-policy.md
---

# Social distribution

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Published story ID, URL, headline, excerpt and desk.
- Target social account and current social job list.

## Do

- Confirm the story is published and approved.
- Use the story facts and link to the story page.
- Keep the post text consistent with the headline and body.
- Add context when a public figure's claim is false or disputed.
- Use `queue-post` for one social post. Check the job after queueing.
- Correct a wrong post on the same platform and link to the original error.

## Don't

- Don't queue a post for a draft, held or rejected story.
- Don't use clickbait, misleading questions or unsupported certainty.
- Don't use hashtags that imply support for a cause.
- Don't post rumours, private data or unverified images.
- Don't attack a person or institution from a branded account.
- Don't send the same post twice.

## Commands

`search-stories`, `list-social-jobs`, `queue-post`, `list-jobs`,
`get-ai-job`.

## Failure states

- Story not published: stop.
- Job failed: read the error. Do not duplicate the queue row.
