# Presentations plugin (PageDesk)

Date: 2026-12-14. Working plugin: `blank-desk-presentations` 1.0.0.
Sale folder: `Plugin/Wordpress-Plugins/Wordpress-Front-Page-Presentations--PageDesk/`.

## What it stores
One row per desk and language in `bd_presentations`: `edition`, `language`, `settings` JSON, `updated_by`, `updated_at`, unique `(edition, language)`.

`settings` is a fixed structure, sanitised on every save:
- `lead_ids`: ordered positive story IDs, unique.
- `carousel`: ordered story IDs, unique.
- `grids`: list of `{slot, story_ids, layout}`; layout one of `list`, `grid`, `hero`, `compact`.
- `quote_style`: `rule`, `mark`, `bar`, `none`.
- `drop_cap`: `first`, `lead`, `none`.
- `image_placement`: `above`, `left`, `right`, `below`, `none`.
- `animation`: `none`, `fade`, `slide`, `zoom`.

The plugin stores the choices only. The future theme renders them. Hermes and people use the same service `bd_pres_save()`, the same REST route and the same admin screen fields.

## Surfaces
- Admin: Blank Desk -> Presentations (`bd-presentations`), or its own top-level menu when core is absent.
- REST: `GET` / `POST /blank-desk/v1/presentations` (cookie or application password; administrators, editors and Hermes service accounts through `bd_has_service()`).
- Admin post: `bd_pres_save` with nonce.
- Target validation: when core is active, edition and language must exist in the desk registry (`unknown_edition`, `unknown_language` errors).
- Standalone: the plugin requires no core file. Audit calls run only when `bd_audit()` exists.

## Checks
`tests/live-presentations.php`: 19 checks — table, defaults, sanitisation, edition/language validation, save and read back, guest refused, admin REST GET/POST, Hermes allowed, admin screen fields and saved value, uninstall guard.
