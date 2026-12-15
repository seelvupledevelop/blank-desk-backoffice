# Rules

Read these files before you change code.

| File | Rule |
|---|---|
| `mainchangelog.md` | Always use the main changelog file. |
| `no-push-no-prod.md` | No push and no production change without approval. |
| `testing.md` | Only report tests you ran. |
| `security.md` | Security rules for all work. |
| `architecture.md` | Architecture rules for all work. |
| `concurrent-working.md` | How AI chats work at the same time without duplication. |
| `release-zips.md` | DEC-001: tests stay out of every zip. Read before you touch `build-zips.sh`. |
| `plugin-folders.md` | Every plugin is its own folder, standalone and sold separately. |
| `activity-users.md` | Activity and user logs: one home per event, minimal data, GDPR. |
| `performance.md` | Query Monitor is dev/staging only; measure query counts before and after a fix. |
| `backup.md` | Backup plugin SafeDesk: one owner, missing plugin list, safety backup, erasure stays. |
| `ci-cd.md` | One local CI/CD environment only: `scripts/ci-local.sh`. |

If rules conflict, stop. Ask the operator.
