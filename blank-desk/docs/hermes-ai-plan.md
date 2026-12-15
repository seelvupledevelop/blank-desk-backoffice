# Hermes AI Plan — Blank Desk

Task ID: HERMES-001
Version: 0.1.0
Date: 2026-12-14

Note: Hermes AI (newspaper automation) is unrelated to hermes-desk (a separate customer support desk project in its own repo).

Agent write authority: decided in `docs/hermes-write-authority.md` (2026-12-15). The agent keeps no desk seat; it gets one scoped command, `stories:create`, draft only. No code yet.

## 1. Readiness status

All 13 blank-desk plugins are ready at 100%. BD-504 (providers) is blocked on real keys.

## 2. Free SMTP options for 4 million readers

Google Workspace allows 2,000 messages per user per day and 10,000 recipients per day. For 4 million readers this is not enough from one account.

Free SMTP tiers (all too small for 4M):
- Mailjet: 6,000 emails per month
- Brevo: 300 emails per day
- Sender.net: 15,000 emails per month
- Mailtrap: 4,000 emails per month
- Resend: 3,000 emails per month

None of these free tiers can handle 4 million readers.

Paid options that scale:
- Amazon SES: 0.10 USD per 1,000 emails. One send of 4 million emails costs about 400 USD. A daily send of 4 million emails costs about 400 USD per day, or about 12,000 USD per month.
- Google Workspace SMTP relay: 10,000 messages per user per day. You need about 400 user accounts for 4 million emails per day. Google Workspace costs about 6 USD per user per month. 400 users = 2,400 USD per month.
- SendGrid: 19.95 USD for 50,000 emails per month. For 4 million you need the Pro plan at about 89.95 USD for 100,000 emails. You need 40 such plans = 3,600 USD per month.

Recommendation for 4 million readers: use Amazon SES at 0.10 USD per 1,000 emails. Total cost for 4 million emails is about 400 USD. This is the cheapest option that scales.

For Google Workspace: the SMTP relay service allows up to 10,000 messages per user per day. But this requires a Google Workspace subscription at 6 USD per user per month. For 4 million readers you need many users. This is not cost-effective.

YouTube embedding: no API key is required. The blank-desk-media plugin already handles YouTube embeds with consent. YouTube upload (live): requires BD_YOUTUBE_CLIENT_ID and BD_YOUTUBE_CLIENT_SECRET (OAuth consent screen approved in Google Cloud). Embedding and upload are separate features with separate key requirements.

## 3. Cowboy MCP integration

Cowboy MCP is a free WordPress plugin. It installs inside your WordPress site. It exposes 206 tools that AI agents can call.

Steps to integrate:
1. Install Cowboy MCP from the WordPress plugin directory.
2. Activate it.
3. Go to Settings, Cowboy MCP, Connections.
4. Copy the endpoint URL.
5. In Claude Code, run: claude mcp add --transport http your-site https://yoursite.com/wp-json/cowboy-mcp/v1/endpoint
6. Approve the sign-in on your site.
7. The AI agent can now create and edit posts, manage users, run WooCommerce, tidy media, change settings, and fix errors.

Cowboy MCP runs entirely on your own server. No account, no proxy, no telemetry. It is free and GPL-licensed.

For Blank Desk, Cowboy MCP gives the AI agent full control over the WordPress site. This includes creating stories, editing stories, managing editions, and publishing.

## 4. Hermes AI plan

Hermes AI is an agent from Nous Research. It runs on a local model or a cloud model. It can write newspapers.

How Hermes works:
- Split work into desks. Each desk is responsible for one file.
- Data desks are pure code. No model is involved. Numbers come from code.
- Prose desks receive pre-summarized paragraphs and write a single article.
- The lead desk runs last. It sees all filed articles and composes the front page.
- Every desk runs a write, check, fix loop. The edition will not publish if any desk fails.
- Runs on a cron job. The paper is ready at breakfast.

For Blank Desk, Hermes AI should handle:
- Bulk publish: create and publish many stories at once via Cowboy MCP tools.
- Edit: change story content, titles, and metadata via Cowboy MCP tools.
- Newspaper forming: decide which articles appear on which page (Economy, main page, etc.). Store layout metadata in the `bd_newspaper_layout` table. The JSON includes: position, size, effect, diagram type, currency ticker, and quotation. Article text is not stored; it lives in the `bd_story` post.
- Upload advertising: place ads on specific pages and positions via Cowboy MCP tools.
- Page layout: decide which articles go on which page. Use a layout JSON that specifies: page name, article order, article size, and visual effect.

### Data model for newspaper forming

Store in a custom MariaDB table `bd_newspaper_layout` (not wp_options). The table holds one row per edition. Columns: id, edition (date), layout_json (longtext), created_at, updated_at. A custom table avoids bloating wp_options and allows indexed lookups by edition date.

{
  "edition": "2026-12-15",
  "pages": [
    {
      "name": "main",
      "articles": [
        {
          "story_id": 123,
          "position": "lead",
          "size": "large",
          "effect": "hero",
          "diagram": "currency_ticker",
          "quote": "Markets rallied today",
          "currency_ticker": "EUR/USD: 1.08"
        }
      ]
    },
    {
      "name": "economy",
      "articles": [
        {
          "story_id": 456,
          "position": "top",
          "size": "medium",
          "effect": "card",
          "diagram": "chart",
          "quote": null,
          "currency_ticker": null
        }
      ]
    }
  ],
  "ads": [
    {
      "page": "main",
      "position": "sidebar",
      "ad_id": 789,
      "image_url": "https://example.com/ad.jpg",
      "link": "https://advertiser.com"
    }
  ]
}

### Hermes commands for Blank Desk

Hermes AI can receive commands like:
- "Publish 5 stories about the economy" -> creates 5 stories via Cowboy MCP
- "Move story 123 to the main page as lead" -> updates the layout JSON
- "Add an ad to the sidebar of the main page" -> updates the ads array
- "Show me the economy page layout" -> reads the layout JSON
- "Change the effect on story 456 to hero" -> updates the effect field

### Steps to set up Hermes AI

1. Install Hermes Agent on your server or local machine.
2. Configure it to use a model (local or cloud).
3. Install Cowboy MCP on your WordPress site.
4. Connect Hermes to Cowboy MCP via the endpoint URL.
5. Create the `bd_newspaper_layout` table in MariaDB.
6. Write Hermes skills (prompts) for each desk:
   - Data desk: read story counts, view counts, and ad stats. Pure code, no model.
   - Prose desk: write headlines and summaries. Uses the model.
   - Lead desk: compose the front page. Uses the model.
   - Layout desk: arrange articles on pages. Uses the model.
   - Ad desk: place ads on pages. Uses the model.
7. Set up a cron job to run Hermes nightly.
8. Hermes writes the layout JSON to MariaDB via Cowboy MCP tools.

### What Hermes AI can do for Blank Desk

- Bulk publish: create many stories at once.
- Edit: change story content, titles, and metadata.
- Newspaper forming: decide which articles appear on which page.
- Quotation: add quotes to articles on specific pages.
- Diagram: specify which diagram type to use (currency ticker, chart, etc.).
- Currency ticker: add currency ticker data to articles.
- Page effects: specify visual effects (hero, card, etc.).
- Ad upload: place ads on specific pages and positions.
- Page pinpointing: decide which articles go on which page (Economy, main, etc.).

### What is needed from the user

1. Provider keys for BD-504: Stripe, SMTP, YouTube, Cowboy.
2. A model endpoint for Hermes AI (local or cloud).
3. A decision on which pages to create (main, economy, sports, etc.).
4. A decision on which diagrams and effects to support.
5. Advertiser details for the ad upload feature.

## Ideas for later

- Metered paywall integration: limit free stories per month, as Google suggests.
- Newsletter signup on the paywall wall, using The Newsletter or Listmonk.
- Real-SMTP send for hermes-desk customer support (separate project).
- Push notifications for breaking news.
- Live blog for running stories.
- Apple News delivery as a second audience.
- Fact-check label for eligible stories.
- Social auto-post with per-post edit.
- Tip line for reader documents.
- Web Stories for Discover traffic.
- E-paper or PDF edition for print readers.
- Weather and market widgets loaded late.
- Bookmarks after reader accounts exist.
- Events calendar for community and newsletter.
- Obituaries for local value.
- Classifieds and jobs as a revenue line.
- Paid newsletters after the metered wall works.
- Partner and syndication mark when republishing.

## 5. Summary

- All 13 blank-desk plugins are ready at 100%.
- BD-504 is blocked on provider keys.
- Free SMTP cannot handle 4 million readers. Use Amazon SES at 0.10 USD per 1,000 emails.
- Cowboy MCP is free and installs as a WordPress plugin. It gives AI agents 206 tools.
- Hermes AI can automate newspaper forming, bulk publish, edit, and ad upload.
- The layout is stored in a custom MariaDB table `bd_newspaper_layout` (one row per edition). The JSON includes layout metadata: position, size, effect, diagram type, currency ticker, and quotation. Article text is not duplicated; it lives in the `bd_story` post.
- Hermes uses Cowboy MCP to write to WordPress and MariaDB.