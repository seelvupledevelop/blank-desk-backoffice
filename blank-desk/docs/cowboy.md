# Cowboy / Hermes

Status: readiness surface built. The client itself is external.

Built:
- `GET /wp-json/blank-desk/v1/cowboy` returns the state (`not_configured`, `mock` or `ready`), the alias list from `schemas/commands.json`, and the boundary note. It runs nothing.
- `bd_cowboy_execute($command, $args)`: a fixed, side-effect-free response for one alias in mock mode (`BD_COWBOY_MOCK=1`); a `not_configured` refusal with no token and no mock. Audited as `cowboy:<command>`.
- `/ai/{command}` (automation plugin) runs one command from a fixed table on the same handler and the same permission check as the typed route, and returns `command`, `maps_to`, `executed` and `result`. A service identity has no desk write right, so `create-draft` and `propose-revision` answer 403 for it.
- The membership roles `cowboy` and `hermes` exist in `bd_memberships`, with no rights beyond the normal desk matrix.

Still needs you to go live:
1. Create the service user and give it the `cowboy` (or `hermes`) membership role.
2. Set `BD_COWBOY_TOKEN` for that service account.
3. Point the client at `/wp-json/blank-desk/v1/cowboy`, confirm `ready`, then use the narrow alias routes only.

Boundary: no SQL, filesystem, shell or secret tools. Signed events as in `docs/webhooks.md`.
