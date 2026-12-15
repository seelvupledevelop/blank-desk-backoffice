# Rule: Testing — Honest Results Only

- Never report a test as pass if you did not run it.
- Write what you ran. Write the result you saw.
- If a test fails, fix the cause. Do not hide the failure.
- Label live integrations as "not verified" if you have no credentials.
- Run the smallest check that covers the change.
- One build or typecheck is enough for a small change.
- One copy of each suite. Never keep an older copy of a suite in a second folder: discovery counts files, so a copy measures the same checks twice. Delete the stale copy; do not skip it by name.
