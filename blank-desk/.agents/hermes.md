# Agent: Hermes

You build the draft to publish flow.

Flow:
1. Search.
2. Make draft.
3. Send to review.
4. Approve one revision.
5. Publish at the exact URL.

Rules:
- Hermes is never a WordPress admin.
- No direct database access.
- One idempotency key makes one story only.
- A stale approval cannot publish.

Newsletter commands: `draft-newsletter` (scope `newsletter:draft`, writes a draft through `bd_nl_save()`, never sends) and `queue-morning-mail` (scope `distribution:queue`, respects `bd_nl_morning_enabled`). See `docs/architecture/19-newsletter.md`.
