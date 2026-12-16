=== Blank Desk Grid Elements ===
Contributors: blankdesk
Requires at least: 6.6
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 0.3.0
License: MIT
License URI: https://opensource.org/licenses/MIT

A newspaper page as a grid of elements. Hermes AI reads the page as a worksheet and handles it: plans the page from a brief, pins articles, creates carousels, moves and resizes widgets, restores versions and answers a signed webhook.

== Description ==

Every page can be a grid: 4 columns (1-4) and 6 rows (A-F), 24 cells. A cell name is the row letter then the column: A1, A2 ... F4. The cell names stay the same on desktop, tablet and mobile. Only the CSS changes the look:

* Desktop: 4 columns, elements sit in their cells.
* Tablet (1024px and less): 2 columns, elements flow in cell order.
* Mobile (640px and less): 1 column, elements flow in cell order.

Element types:

* story: pin one published article, or a rotating lead by section (source section + section slug). Settings: size small|medium|large, kicker on/off, image on/off, excerpt on/off, date on/off.
* carousel: horizontal carousel of articles (chosen ids, latest, or a section, 1-10). Settings: autoplay, loop, slide_width in percent. Arrow buttons, dots, arrow keys, reduced-motion safe.
* list: numbered or plain list of articles, with a section filter and a latest_only switch.
* ad: ad place by slot name. Empty slot = front_grid_ + cell name (for example front_grid_a1). Uses bd_ad_slot_html() when the ad plugin is active, else a marked placeholder. Ad cells can be closed in the lead cells (A1-A4) and on excluded paths. Filter `bdg_ad_context` passes cell, grid, edition, language.
* heading: section heading, optional link.
* html: safe HTML (the WordPress allowed post HTML).
* widget: site widget. The plugin fires `bdg_widget_<name>` so a site widget can print its HTML.

Look: option `bdg_theme_style` adds the class bdg-style-sharp, bdg-style-soft or bdg-style-contrast on .bdg-grid (CSS custom properties only).
Every save makes a new version in the versions table, writes an audit row (`bd_audit`), an activity row (`grid_saved`) and the outbound event `grid.updated`.

== Usage ==

Block editor: add the "Grid Elements" block (bdg/grid), pick a grid, and it prints the grid on the page. The block shows the matching shortcode.

Shortcode on any page or post:

  [bd_grid key="front"]

Template tag:

  echo bdg_render_grid( 'front' );

Page template: "Grid page (Blank Desk)" (bdg-page-grid) is offered in every theme with no theme code.

Admin screen: Grid Elements (menu, needs edit_posts). It sits under Blank Desk when the core plugin is active, else it is a top-level menu. Grid map A1..F4 (drag an element to another cell to move it), add/edit/remove elements by form, preview, style and ad rules, saved versions with a Restore button, layout JSON, worksheet.

Standalone: this plugin needs no other Blank Desk plugin. Calls to core, Guard, automation and ads APIs use function_exists() or hooks only. Without automation, Hermes commands are exposed through the `bd_hermes_commands` filter and the grid webhook runs locally. Without ads, an ad cell shows a marked placeholder.

== Seed ==

bdg_seed_front() makes the sample stories, the grid `front` (all 24 cells), and the page "Front page" with the bdg/grid block, and sets it as the static front page when no front page is set. Safe to run again. Call it from an install seed with function_exists( 'BlankDesk\\Grid\\bdg_seed_front' ).

== Worksheet and Hermes AI ==

The worksheet is the page in JSON:

* grid: key, title, surface, version
* shape: cols 4, rows A-F, 24 cells
* style: the current grid style
* cells: every cell name A1..F4 mapped to its element or null
* elements: every element with id, type, cell, span, settings and covered cells
* element_types: the types and their settings
* sections: categories the AI can use as a filter
* stories: 30 recent published stories with a pinned mark
* pinned_story_ids: story IDs already pinned
* ad_cells: every cell with its default slot, free/lead/blocked state
* layout: the raw layout

Hermes AI (automation plugin, MCP server, /ai/{command}) gets these commands through the `bd_hermes_commands` filter:

* grid-list (read, grid:read): list grids.
* grid-worksheet (read, grid:read): read one grid as a worksheet.
* grid-plan (plan, grid:plan): plan operations, check overlaps and bounds, write nothing.
* grid-autoplan (plan, grid:plan): plan a layout from a brief (top_story, section, story_count, ad_cells). Writes nothing.
* grid-apply (write, grid:write): apply operations or a full layout. Needs a note. Saves a new version, returns summary and changed cells. `draft=true` plans only.
* grid-create (write, grid:write): create an empty grid.
* grid-restore (write, grid:write): restore a saved version as a new version in one call.

Guard scopes: grid:read, grid:plan, grid:write. If a service account has only the older scopes, Guard falls back: grid:read -> stories:read, grid:plan -> stories:plan, grid:write -> front:write.

Operations for grid-plan and grid-apply:

  {"op":"pin","post_id":12,"cell":"A1","span":{"cols":2,"rows":1},"size":"large","kicker":true}
  {"op":"pin","source":"section","section":"world","cell":"A1","span":{"cols":2,"rows":1}}
  {"op":"carousel","cell":"C1","span":{"cols":4,"rows":1},"ids":[12,13,14],"autoplay":true,"loop":true,"slide_width":40,"title":"Top stories"}
  {"op":"list","cell":"D1","span":{"cols":1,"rows":2},"source":"section","section":"news","count":5,"latest_only":false}
  {"op":"widget","kind":"ad","cell":"B3","settings":{"slot":"front_grid_b3"}}
  {"op":"widget","kind":"heading","cell":"C1","settings":{"text":"World"}}
  {"op":"move","id":"story-1","cell":"A2"}
  {"op":"resize","id":"carousel-1","span":{"cols":4,"rows":2}}
  {"op":"remove","id":"story-1"}
  {"op":"clear"}
  {"op":"replace_layout","layout":{"elements":[...]}}

Creation operations accept `"replace":true` to replace elements that cover the target cells.

== REST ==

Namespace: blank-desk/v1. Read and write need edit_posts or manage_options.

  GET  /grids
  POST /grids                                 {key,title,surface,ref_id}
  GET  /grids/{key}                           worksheet
  GET  /grids/{key}/revisions                 saved versions
  POST /grids/{key}/plan                      {operations,note}
  POST /grids/{key}/autoplan                  {top_story,section,story_count,ad_cells,note}
  POST /grids/{key}/apply                     {operations,note,draft} or {layout,note}
  POST /grids/{key}/restore                   {version,note}

== Hermes webhook ==

POST /wp-json/blank-desk/v1/grid-webhook

Header: x-signature = HMAC-SHA256 of the raw body (lower hex).
Secret: option bdg_webhook_secret (set it with BDG_WEBHOOK_SECRET in .env and sh setup.sh), then bd_webhook_secret_grid, then bd_webhook_secret_hermes-grid, then bd_webhook_secret.
Body: {"command":"grid-apply","params":{"key":"front","operations":[...],"note":"..."}} (params may also sit next to command).
Commands: grid-list, grid-worksheet, grid-plan, grid-autoplan, grid-apply, grid-create, grid-restore.
Actor: option bdg_webhook_user, else the first site administrator. The command runs through `bd_automation_run_ai_command()` when automation is active (same permission check, schema check and audit row), else locally. A repeated body hash returns replay=true. Every call writes an activity row `grid_webhook`.

Outbound: `grid.updated` is emitted on save through `bd_event_emit()` when the automation plugin is active. `bd_events_manifest()` lists the grid inbound route and the new event under `webhooks.inbound.grid`.

== Install ==

Copy this folder into wp-content/plugins and activate it. Activation makes two tables: wp_bdg_grids and wp_bdg_revisions.

== Filters ==

* `bdg_widget_<name>` action: print the HTML of a widget element.
* `bd_ad_slot_html( $slot, $ctx )`: called when the ad plugin is active.
* `bdg_ad_context` filter: changes the ad context (cell, grid, slot, edition, language).

== Development ==

Live checks:
  wp eval-file wp-content/plugins/blank-desk-grid/tests/live-grid.php
  wp eval-file wp-content/plugins/blank-desk-grid/tests/live-phase1.php
  wp eval-file wp-content/plugins/blank-desk-grid/tests/live-phase5.php
Result on 2026-12-16: 47/0, 15/0, 38/0.
