# Rule: Concurrent Working - AI Chats

- More than one AI chat may work at the same time. The AI chats may work on the same project.
- Every worker (one AI session (one chat session)) has a name. Use Alpha 1, Delta 1, or the next free name.
- Before work, the worker reads `.rules/mainchangelog.md` and `concurrent-working/registry.md`.
- Before work, the worker claims exactly one task in `concurrent-working/registry.md`. The worker writes its name, the task ID, the file list, and the time. The worker changes the status from `open` to `claimed`.
- One task has one owner. One file list has one owner. A second worker must not claim a claimed task. A second worker must not touch the same files.
- The log is append-only (you only add lines, you never change lines). The log file is `concurrent-working/LOG.md`. Every worker adds one line per event: claimed, started, checked, done, blocked.
- To prevent duplication, each task has a dedup key (a unique ID for the work). The dedup key is `task ID + file list + event ID`. The worker checks the log and the registry for the dedup key before it starts. If the dedup key exists, the worker stops.
- The worker adds one entry to `Mainchangelog-YYYY-MM-DD.txt` in the root folder. The entry says: what changed, which files, what was tested, what was not tested. The worker never deletes the file. The worker never deletes old entries.
- A worker releases a task only when the work is done, or when it reports `blocked` in the log. A stale claim (a claim with no heartbeat (a regular 'I am still alive' note) for more than 30 minutes) may be taken by the operator only, not by a worker.
- `reader` is a desk editor (a person who edits stories). This rule is not about the reader. This rule is about worker names in chats.
