=== Blank Desk Automation ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Mapped Hermes/Cowboy commands, authorized publish of approved revisions, bulk section move, distribution queue and one shared permission gate for REST, MCP/Cowboy, webhooks and the admin screen. Needs Core plus Editorial and Distribution for story and queue services.

== Standalone use ==
The plugin folder is self-contained. It carries a bundled copy of the shared Blank Desk classes and loads them only when Blank Desk Core is not active. When Core is active, the shared classes and functions are reused, never duplicated at runtime.

== Data and safety ==
No secrets are stored in the plugin folder. The plugin never sends email, publishes a post or spends money by itself. Operator decisions stay in the admin screens and audit log.
