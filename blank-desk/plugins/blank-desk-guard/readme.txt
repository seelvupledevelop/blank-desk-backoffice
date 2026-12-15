=== Blank Desk Guard ===
Contributors: eclecticedition
Requires at least: 6.5
Requires PHP: 8.2
Tested up to: 7.2
Stable tag: 1.0.0
License: GPL-2.0-or-later

Service-account scopes, command auditing, configuration checks and MFA through a maintained provider when present, with built-in TOTP fallback.

== Standalone use ==
The plugin folder is self-contained. It carries a bundled copy of the shared Blank Desk classes and loads them only when Blank Desk Core is not active. When Core is active, the shared classes and functions are reused, never duplicated at runtime.

== Data and safety ==
No secrets are stored in the plugin folder. The plugin never sends email, publishes a post or spends money by itself. Operator decisions stay in the admin screens and audit log.
