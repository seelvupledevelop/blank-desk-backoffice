# Global Desk and the 36-city roster

Date: 2026-12-14. Owner: `blank-desk-core`. Schema version 5.

## Desk registry
`Editions::seed()` now returns 39 desks:
- 1 Global desk (`global`, English).
- 36 local city desks from the production roster (`Editions::local_cities()`), each with `country`, `city` and its primary language; non-English desks also allow English. Rome keeps `it` + `en` (label Roma/Rome), Brussels keeps `nl` + `fr` + `de` + `en`, Paris and Amsterdam keep their two languages.
- 2 development desks kept for existing seeds: `italy` and `monaco`.

Migration v5 (`bd_migrate_v5()`, schema target 5) adds any missing desks to the `bd_editions` option, fills missing `country`/`city` on old desks, and gives administrators `network_admin` seats on the new desks. Existing desk values and languages win.

## Directory
- `bd_directory()` builds the country/city directory from the desk registry; no table.
- `bd_allowed_languages()` lists every language in the registry with its English label.
- REST: `GET /blank-desk/v1/directory` (public).
- Admin: Blank Desk -> Directory (`bd-directory`).

## Routes and desk pages
- Every local desk routes through the same registry: `/Sydney/English/Economy/`, `/Tokyo/Japanese/Business/`.
- Desk landing pages use `bd_landing_story_ids()`: own stories plus Global stories whose `bd_local_desks` meta lists the desk. A Global story shown on Rome keeps its `/Global/...` URL; no copy and no second URL are made.

## Story translations
- `bd_story_link_translation($id,$sourceId)` puts a story in the source story group (`bd_story_group`).
- `bd_story_translations($id)` returns published variants with ID, edition, language, title and their own language URL.
- Automation payloads accept `translation_of` and `local_desks`; `bd_story_row()` returns both.

## Local appearance meta
- `bd_story_local_desks($id)` / `bd_story_set_local_desks($id,$desks)` validate desk codes against the registry. Empty list removes the meta.

## Checks
`blank-desk-core/tests/live-global-desk.php`: 21 checks — roster count, seeded desks, country/city, schema, directory shape, allowed languages, directory REST, Sydney/Tokyo routes, admin screen and submenu, translation link and URLs, Global story on Rome landing with Global canonical URL and no copy, automation fields and removal.
