---
name: blank-desk-podcast-production
description: Prepare podcast media, show notes and upload jobs with clear rights, credits and private-first YouTube uploads.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, podcast, media, upload]
    policy: hermes/policy/editorial-policy.md
---

# Podcast production

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Episode title, show, description, audio file reference and credits.
- Guest consent and music or clip permissions.
- Current media status and job queue.

## Do

- Call `media-status` before you queue work.
- Check consent, licence, credit and music rights for the episode.
- Write show notes from verified facts. Label advertising or sponsored content.
- Use `queue-media-upload` for audio files and `queue-youtube-upload` for a
  private YouTube upload job.
- Check `list-jobs` or `get-ai-job` after queueing.
- Keep private uploads private until a human publishes them.

## Don't

- Don't upload unlicensed audio, music or clips.
- Don't make a YouTube upload public from this skill.
- Don't queue the same file twice.
- Don't invent guest quotes or show-note claims.
- Don't expose private contact data or unpublished story details.

## Commands

`search-stories`, `list-revisions`, `media-status`, `queue-media-upload`,
`queue-youtube-upload`, `list-jobs`, `list-job-queue`, `get-ai-job`.

## Failure states

- Rights missing: hold.
- Job failed: read the error, fix the cause, then retry once with a stable job
  reference.
