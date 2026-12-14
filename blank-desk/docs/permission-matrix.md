# Permission matrix
Writer: own drafts in scope. Section editor: review in scope. Chief editor: desk issue + front page + publish in scope. Network admin: cross-desk (explicit). Tech admin: infra only. Hermes/Cowboy: service role, scoped commands, never admin. Enforced on read+write, search, previews, exports (Access::can / canReadStory). Brussels user cannot read Rome private draft (test acl-brussels-deny-rome).

Desk admin screens (blank-desk-editorial):
- Site administrator: added as network_admin on every edition at init, so all four screens work. Every action still runs through bd_can().
- Desk chief: queue approve and request changes on their own edition, language and section only. Another desk returns denied.
- Editions: only network_admin (manage_any) may save. A chief editor is refused.
- Issues: manage_issue on the issue's edition. Bulk: per-item approve or publish right, rechecked on execute.

Reader side (blank-desk-readers):
- Reader (subscriber): own dashboard, own preferences, own newsletter status, own deletion request.
- Paid reader: full text on every channel; free and expired readers get the teaser only.
- Staff: full text; editor capability is what makes the staff level.
- Admin (manage_options): Readers list, Newsletter list, Retention policy and manual run.
- Newsletter unsubscribe never deletes the account. Account deletion needs a verified privacy request.
