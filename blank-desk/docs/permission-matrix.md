# Permission matrix
Writer: own drafts in scope. Section editor: review in scope. Chief editor: desk issue + front page + publish in scope. Network admin: cross-desk (explicit). Tech admin: infra only. Hermes/Cowboy: service role, scoped commands, never admin. Enforced on read+write, search, previews, exports (Access::can / canReadStory). Brussels user cannot read Rome private draft (test acl-brussels-deny-rome).

How the agent may write (Hermes) is decided in `docs/hermes-write-authority.md`: no desk seat, one scoped command, draft only, never approve or publish.

Desk admin screens (blank-desk-editorial):
- Writer assignment: a reviewer on the story scope assigns a writer who has edit_own on the same scope. Membership changes need manage_any.
- Schedule, correct and retract need publish on the story desk/language/section. A cross-desk chief is denied.
- Bulk section move checks publish right on each story; a denied item does not stop the allowed items.
- Site administrator: added as network_admin on every edition at init, so all four screens work. Every action still runs through bd_can().
- Desk chief: queue approve and request changes on their own edition, language and section only. Another desk returns denied.
- Editions: only network_admin (manage_any) may save. A chief editor is refused.
- Issues: manage_issue on the issue's edition. Bulk: per-item approve or publish right, rechecked on execute.

Operational approvals:
- Ads: only manage_options approves or rejects a third-party placement. Hermes may propose; the proposal starts pending.
- Distribution: only manage_options approves or rejects a social post. The queued job carries the final WordPress URL.
- YouTube: only manage_options records public approval. Upload permission and public publication are separate decisions.
- Automation: `bd_automation_authorize()` gates service scopes and the admin/Cowboy/REST command runner. Guard service scopes restrict every surface.

Reader side (blank-desk-readers):
- Reader (subscriber): own dashboard, own preferences, own newsletter status, own deletion request, one vote per article or announcement. Guests may read vote totals only. Admin (`manage_options`) sees vote totals on the Readers screen.
- Paid reader: full text on every channel; free and expired readers get the teaser only.
- Staff: full text; editor capability is what makes the staff level.
- Admin (manage_options): Readers list, Newsletter list, Retention policy and manual run.
- Newsletter unsubscribe never deletes the account. Account deletion needs a verified privacy request.
