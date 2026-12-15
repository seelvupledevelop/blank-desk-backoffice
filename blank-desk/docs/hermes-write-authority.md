# Hermes write authority — decision record

Status: DECIDED. No code written yet.
Date: 2026-12-15. Task: HERMES-001 follow-up.
Owner of the decision: the desk owner. Agent that wrote this record: Buffy.

This record answers one question: how may the AI agent write to the desk?
It is written before any code change, so the code can be checked against it.

## 1. What is true today

Measured on the plain stack on 2026-12-15, user `hermes.service` (uid 481):

| Fact | Value |
|---|---|
| `bd_has_service(481)` | yes |
| membership | `{"global":{"role":"hermes","languages":[],"sections":[]}}` |
| `bd_automation_authorize(481,'stories:read')` | true |
| `bd_automation_authorize(481,'stories:create')` | true |
| `bd_can(481,'global','edit_own','en','global-politics')` | false |
| `search-stories` | OK |
| `create-draft` | `bd_denied`, status 403 |

The 403 does not come from an allowlist. It comes from the desk access check
`bd_can(...)` inside `bd_rest_create()`. `Access::can()` gives `edit_own` only to
`writer`, `section_editor`, `chief_editor` and `network_admin`. The role `hermes`
has one action only, `service`, and no write path uses it.

There are two gates, and they disagree:

- the command gate, `bd_automation_authorize()`, answers yes to a service
  identity. It calls `bd_guard_service_allowed()` when that function exists, but
  the function is defined nowhere in the package. So today the command gate
  allows every ability for an agent.
- the desk gate, `bd_can()`, answers no, because the agent holds no staff role.

The 403 is the desk gate doing the work by accident. It is not a decision.

## 2. The question

An agent that writes must be stopped from approving, publishing, deleting and
changing settings. Where should that limit live?

- Option A: give the agent a seat of its own, with desk rights.
- Option B: keep the agent outside the desk, and give it a short list of
  commands it may run.

## 3. Option A — a dedicated agent user with desk rights

Give `hermes.service` (or a new user) a membership with a staff role on the desks
it may write to. A `writer` seat can create and edit drafts. A `chief_editor` seat
can also approve and publish.

Benefits:

- one gate only. `bd_can()` keeps the whole rule, and it is the same rule that
  humans already use.
- every validator, every idempotency key and every audit row is the human one,
  so there is no second write path to keep in step.
- drafts land in the desk queue as any writer's draft does. The editor needs no
  new tool.

Risks:

- the role is coarse. The access list has four staff levels and no agent level, so
  the agent gets exactly what a person in that role gets.
- a `writer` seat also reads private drafts of the whole desk, not only its own.
  A `chief_editor` seat can approve and publish. One line in a seed file or one
  click on an admin screen turns a drafting agent into a publishing agent, and no
  other check stands in between.
- every right added to that role later reaches the agent with no new decision.
- the agent looks like staff in the audit trail, in the activity log and in the
  story author. A reader or an editor cannot tell an AI wrote the text unless a
  separate mark is added.
- the login and password of that user are a long-lived staff credential. A leaked
  agent password cannot be told apart from a leaked staff password.

## 4. Option B — a separate, scoped command

Keep the agent as a service identity with no desk seat. Write down the abilities
it may run in one function, refuse everything else, and let each allowed ability
call the same internal code that the human path calls.

Benefits:

- the allowed set is written in one place, and the default is refuse.
- the agent cannot approve, publish, schedule or delete, because no such command
  exists for it. That is a limit by construction, not by policy.
- the human desk rules stay as they are. No staff role is widened.
- no long-lived staff password exists for the agent.
- the agent's row can be marked at write time, so the review screen can show it.

Risks:

- a second write path can drift from the human one. If it stops calling the same
  route check, the same payload apply, the same idempotency and the same audit,
  it silently becomes a bypass. This is the main risk of the option, and the
  decision below removes it by rule 4.
- the allowlist is one small function. A mistake in it gives broad rights at once.
  It needs its own failing test, not only a passing one.
- more code and more tests than Option A.
- a scoped command can be widened later "just this once" (approve, publish,
  delete) with no visible record. Rule 3 forbids this, and every change to the
  list needs a new decision record.
- the agent's stories still look like any draft unless they are marked. Rule 5
  requires the mark.

## 5. Decision

Take Option B, with these rules. The rules are binding for the code that follows.

1. `hermes.service` stays a service identity. It gets no desk membership and no
   staff role, on any desk, at any time. A test must fail if such a membership
   exists.
2. One allowlist function, `bd_guard_service_allowed(int $uid, string $ability)`,
   with default refuse. It is called today and defined nowhere; the code step
   defines it and makes it fail closed.
3. The first and only allowed ability is `stories:create`, and it writes a
   `draft` only. Not allowed: `review`, `approve`, `publish`, `schedule`,
   `delete`, `manage_any`, `manage_issue`, `manage_front`, ad writes, front page
   writes, settings, users, mail, bulk plans.
4. The agent command must call the same code as the human create path
   (`bd_rest_create()` and its helpers). No copy of the validation, no second
   idempotency store, no second audit call.
5. An agent story is marked: post meta `bd_agent=hermes` and the service user id
   as the post author. The audit row uses target `ai:create-draft`.
6. An agent write needs an `idempotency-key` header. A retry with the same key and
   the same body returns the first story with `reused: true`. A retry with the
   same key and a different body returns 409.
7. A person can always reverse an agent write. A draft is never visible to a
   reader, and only a person may approve or publish it.

Bound to which desks: `global` only, until the owner names more. The binding is a
constant in the guard, not a desk membership, so rule 1 stays true.

## 6. What this decision does not change

- the human permission matrix (`docs/permission-matrix.md`) stays as it is.
- `bd_can()` keeps its four staff roles. No agent action is added to it.
- no table and no schema version changes.
- the read side stays as it is: `search-stories` already works for the agent and
  returns published stories only.

## 7. Code that would follow (not written yet)

1. `blank-desk-guard`: define `bd_guard_service_allowed()` with default refuse and
   the single allowed ability.
2. `blank-desk-automation`: in `bd_rest_create()`, accept the agent when the
   ability is allowed and the desk is bound; keep `bd_can()` for people.
3. `blank-desk-automation`: set `bd_agent` meta and keep the audit target.
4. Tests, one per rule above. They must include the negative cases: agent approve
   is 403, agent publish is 403, agent create on an unbound desk is 403, replay
   with the same key is one story, and a service user with a staff seat fails the
   rule-1 test.

## 8. How the decision will be proved

- a new suite `plugins/blank-desk-automation/tests/live-agent-write.php` with the
  cases of section 7,
- the existing `live-ai.php` still green, 20 of 20,
- `check-all.sh` on plain and on staging, with the counts in the report,
- `docs/permission-matrix.md` gets one line that points here.

Until that run exists, the agent writes nothing. Option A was not chosen, so no
desk role is added to `hermes.service` and no seed file changes.
