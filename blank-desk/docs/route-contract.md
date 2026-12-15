# Route contract

Working URLs (verified over HTTP on 2026-12-14):
- `/` Global home.
- `/Editions/` Directory of editions.
- `/Global/` Global desk landing page.
- `/Rome/` Rome landing page.
- `/Rome/Italian/` Italian Rome landing page.
- `/Rome/Italian/Economy/` Section page.
- `/Rome/Italian/Economy/name-of-the-article` Article. No trailing slash.
- `/Brussels/Dutch/`, `/Brussels/French/`, `/Brussels/German/`, `/Brussels/English/`.
- `/wp-json/blank-desk/v1/...` REST (verified pretty URL; `/?rest_route=` works too for debugging).
- `GET/POST /blank-desk/v1/votes/{item_id}` Reader votes. `GET` is public totals; `POST` needs a signed-in reader and REST token; value is `1`, `-1` or `0`.
- `/wp-sitemap.xml`, `/wp-sitemap-posts-bd_story-1.xml`, `/bd-news-sitemap.xml`.
- `/feed/podcast/` Podcast RSS.
- `/account/`, `/account/dashboard/`, `/account/lost-password/`, `/account/confirm/`, `/account/unsubscribe/` Reader account area. The account segment is reserved by the router and served by `blank-desk-readers`.

Rules:
- Machine code (`rome`, `it`, `economy`), public segment (`Rome`, `Italian`, `Economy`) and display label are stored apart.
- One registry builds and resolves URLs (`bd_routes()`).
- Any case variant 301s to the canonical spelling.
- Unknown route, unpublished article or invalid edition/language pair returns 404. Drafts never leak.
- `bd_redirects` table: an old route 301s to the new route when the primary section, language or slug changes.
- One published story per canonical route. The guard blocks publish, and WordPress unique slugs prevent a second row.
- Reserved: `wp-admin`, `wp-json`, `wp-sitemap.xml`, `feed`, `sitemap.xml`, `bd-news-sitemap.xml`, `ai`, `account`, `checkout`, `webhooks`, `podcast`, `search`, `author`, `page`, `post`, `category`, `tag`, `editions`.

## Admin pages (wp-admin)
- `admin.php?page=bd` Blank Desk overview.
- `admin.php?page=bd-editions` Editions and languages.
- `admin.php?page=bd-queue` Newsroom queue.
- `admin.php?page=bd-issues` Issue register.
- `admin.php?page=bd-bulk` Bulk preview and run.
- `admin.php?page=bd-readers`, `bd-readers-newsletter`, `bd-retention`, `bd-health` Reader and health screens.
All form posts go to `admin-post.php` with a nonce and call the shared desk service functions.
