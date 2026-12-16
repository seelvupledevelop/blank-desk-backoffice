---
name: blank-desk-media-rights
description: Check media rights, licences, credits and caption accuracy before any upload or rights change.
version: 1.0.0
author: Blank Desk
license: MIT
metadata:
  hermes:
    tags: [newsroom, media, rights, captions]
    policy: hermes/policy/editorial-policy.md
---

# Media rights and captions

Policy: `hermes/policy/editorial-policy.md` (`2026-12-16.3`).

## Inputs

- Media attachment ID, story ID, creator, licence, consent and source.
- Caption, alt text and credit line.
- Current media status and upload jobs.

## Do

- Call `media-status` before a media change.
- Confirm the licence, ownership, consent and credit for every asset.
- Set the rights state with `media-rights-set` using the approved licence.
- Use `queue-media-upload` to queue an upload job. Do not send bytes in the
  request.
- Write captions from verified facts. Label file photos, handouts,
  illustrations and user submissions.
- Check face, address, document and witness privacy before publishing.

## Don't

- Don't upload or publish unlicensed media.
- Don't change rights without evidence.
- Don't describe a picture as showing something it does not show.
- Don't strip credits or rights metadata.
- Don't add music, footage or voice without permission.
- Don't put private reader media in the public queue.

## Commands

`search-stories`, `list-revisions`, `media-status`, `media-rights-set`,
`queue-media-upload`, `list-jobs`, `list-job-queue`, `get-ai-job`.

## Failure states

- Missing licence or consent: hold and report.
- Upload job failed: read the job error. Do not queue duplicates.
