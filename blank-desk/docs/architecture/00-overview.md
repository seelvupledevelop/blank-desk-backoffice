# 00 Overview

System: Eclectic Edition — Blank Desk Backoffice.
Goal: One WordPress backend. Many local desks. No custom theme.

Facts:
- 1 Global desk. 36 local desks.
- 1 shared reader account system. 1 shared staff admin.
- MariaDB 11 runs in the compose stack. Production is expected to use a managed MariaDB; no external database is configured yet.
- Humans and AI use the same API and the same rules.

Dev examples: Global, Rome, Brussels, Paris, Monaco, Amsterdam.
Production roster: do not invent it. Use the manifest.

Plain WordPress: `wordpress-plain/`. It runs now at `http://127.0.0.1:8199/`.
Change log: `Mainchangelog-YYYY-MM-DD.txt` in root. Cap 3 MB.
