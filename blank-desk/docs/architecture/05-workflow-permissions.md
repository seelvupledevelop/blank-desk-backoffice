# 05 Workflow and Permissions

Roles: Writer, Section editor, Chief editor, Photo editor, Podcast producer, Ad manager, Network admin, Technical admin, Hermes, Cowboy.

Check scope on reads and writes. Check media, lists, counts, previews, exports, search, REST, front page, and publish.

Workflow:
`draft -> pending review -> changes requested OR approved -> scheduled OR published -> corrected / archived / retracted`

Rules:
- Approval binds to revision ID or content hash.
- A changed revision needs new approval.
- Published text stays pinned to the approved revision.
- Bulk: preview first, expiring confirm, recheck on execute, per-item results, audit.

Admin screens call the same service functions as the REST routes:
`bd_queue_decision()`, `bd_submit_for_review()`, `bd_approve()`, `bd_publish()`, `bd_save_editions()`,
`bd_issue_create()`, `bd_issue_set_status()`, `bd_bulk_preview()`, `bd_bulk_execute()`.
See `docs/permission-matrix.md` and `docs/architecture/15-admin-screens.md`.
