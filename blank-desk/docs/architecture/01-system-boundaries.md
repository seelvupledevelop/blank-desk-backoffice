# 01 System Boundaries

In scope:
- WordPress plugins only. No custom theme.
- One WordPress install with 36 local desks (the 36-city roster in the `bd_editions` registry, one desk URL `/<City>/<Language>/<Section>/<slug>` per desk). The local-news pipeline (`blank-desk-newsdesk`) writes into that one install.
- Application level desk isolation.
- Not database isolation. Not hosting isolation.

Out of scope:
- 36 separate WordPress installs. One WordPress install with 36 local desks replaces that model; desk isolation stays at the application layer (edition meta, desk locks, per-desk memberships).
- Multisite, unless the owner approves a new design.
- Live payments, live posts, live emails without approval.

Trust zones:
- Public readers.
- Staff per desk.
- Hermes and Cowboy service identities. Never admins.
- Webhook providers with signed events.
