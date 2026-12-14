# 01 System Boundaries

In scope:
- WordPress plugins only. No custom theme.
- One install. Application level desk isolation.
- Not database isolation. Not hosting isolation.

Out of scope:
- 36 separate WordPress installs.
- Multisite, unless the owner approves a new design.
- Live payments, live posts, live emails without approval.

Trust zones:
- Public readers.
- Staff per desk.
- Hermes and Cowboy service identities. Never admins.
- Webhook providers with signed events.
