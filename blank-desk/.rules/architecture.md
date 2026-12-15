# Rule: Architecture

- One WordPress install. No multisite unless the owner approves a new design.
- One Global desk. 36 local desks. Application level isolation only.
- No custom theme. Plugins own data, routes, access, and rendering.
- One system of record per feature.
- The global front-page list and the per-desk front-page plan are separate facts with separate labels.
- Prefix: `bd_`. REST: `blank-desk/v1`. Namespace: `EclecticEdition\BlankDesk`.
- Admin and REST use the same service code.
- Read the docs in `blank-desk-backoffice/blank-desk/docs/architecture/` first.
