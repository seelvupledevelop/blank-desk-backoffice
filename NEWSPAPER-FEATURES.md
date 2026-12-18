Newspaper desk — useful features, and free tools that do them
=============================================================

A newspaper needs more than a story and a section page. This file lists the
features with a reason, says which ones the desk has now, and names free and
open-source (GPL) tools for the gaps.

Checked in December 2026. A free tier and a licence can change. Read the
plugin page before you install.


1. What the desk has now
------------------------

  feature                        in the desk                  plugin
  -----------------------------  ---------------------------  ----------------
  story, section, page, writer   yes                          editorial
  draft -> review -> ready ->    yes, with return note        editorial
    published; approval mark
  bulk approve of many stories   yes                          bulk
  lead story of a section        yes                          editorial
  review list (editor's picks)   yes, with order              editorial
  issue line, 36 languages       yes                          editorial
  search title, description,     yes, filled by the desk      seo
    canonical, robots, og card,
    schema, sitemap, noindex
  advert places and islands      yes, 6 places                ads
  advert formats and targeting   yes, 5 formats               ads
  podcast episodes and feed      yes                          episodes
  strip line and 3 editions      yes                          wire
  paywall, plans, reader         yes, one hard wall           readers
    account, saved stories
  story picture with credit      yes                          editorial
  social media collector         phase 1, fixture dry-run     newsroom (Python; Global feature 003)


2. SEO — free and GPL tools
---------------------------

Two rules first:
- One SEO plugin only. Two suites write two titles, two canonicals and two
  sitemaps.
- A news site needs a news sitemap and NewsArticle markup. Most free tiers
  keep the news sitemap for the paid plan.

  tool                        licence   free tier             news sitemap
  --------------------------  --------  --------------------  ------------
  Yoast SEO                   GPLv3     full core, no fee     paid (Premium)
  Rank Math                   GPLv3     large free core       paid (PRO)
  SEOPress                    GPLv3+    good free core        paid (PRO)
  All in One SEO              GPLv2+    free Lite             paid (Pro)
  The SEO Framework           GPLv3     all free, no paid     no (extension)
  Slim SEO                    GPLv2+    free core             yes, free
  XML Sitemap & Google News   GPLv2+    free, no paid tier    yes, free
  GN Publisher                GPL*      free core             paid (PRO)
  Redirection                 GPL       free                  not its job

  * GPL-compatible on wordpress.org; the exact line was not read.  [7]

The plain pick for this desk: keep change-seo. It is ours, it holds the six
fields the desk already fills, and it costs nothing. Since 0.3.0 it holds the
whole set of files: the index, a file for every public type and taxonomy, the
news file of the last two days, the file of the stories that hold a film, the
pictures of a page, the addresses of a box, a feed, IndexNow, a cache and four
commands. The news file and the film file cost nothing here; Rank Math, Yoast
and All in One SEO keep both for the paid plan. Keep the sitemap of change-seo
on, and turn the sitemap of another SEO plugin off, so one index answers.

Do not build on these: Google News XML Sitemap (archived 2024), Google News
Sitemap by Andrea Pernici (closed 2022, security), XML News Sitemap (2018),
Google XML News Sitemap (2010). [7]


3. Subscription and paywall — free and GPL tools
------------------------------------------------

  tool                  licence  free tier        metered wall  fee
  --------------------  -------  ---------------  ------------  ----------------
  Leaky Paywall         GPL      yes              yes          10% of new subs
  Paid Memberships Pro  GPLv2    large core       premium       none
  Kadence Memberships   GPL      yes              no            none
  Simple Membership     GPL      all free         no            none
  SureMembers           GPL      no payments      no            none
  GiveWP                GPL      donations        no            none
  Charitable Lite       GPL      donations        no            none
  The Newsletter        GPL      all free         -             none
  MailPoet              GPL      500 subscribers  -             none
  Listmonk              AGPL     all free         -             none

Notes:
- Leaky Paywall is the closest free paywall out of the box: metered, hard
  and hybrid walls, category lock, Stripe, a registration wall that also
  takes the email. But it takes 10% of new paid subscriptions, and
  recurring billing, coupons, trials, gifts and group access are paid. [1]
- Paid Memberships Pro has the largest free core: recurring billing,
  Stripe, PayPal, an account page, REST, webhooks. Its metered wall,
  donations, gift memberships and group accounts are premium add-ons. [2]
- Kadence Memberships (the old Restrict Content Pro) gives recurring
  billing and Stripe free, but no metering. [3]
- Ghost is MIT and self-hosted, but it is a whole CMS, not an add-on. It
  does not fit a WordPress desk. [4]

The plain pick for this desk: keep change-readers. It takes no percentage,
the plans and the wall are ours, and the reader account and saved stories
are already there. Add two things to it:
- metering: 6 to 10 free stories a month for a daily paper, as Google
  suggests, and it must print isAccessibleForFree markup. [8][9]
- newsletter signup on the wall. Use The Newsletter (GPL, unlimited
  subscribers, sends from your own host) or Listmonk (AGPL, own server). [5]


4. Login and registration — free and GPL tools
----------------------------------------------

The desk has a reader account with sign-in and saved stories. The gaps are
email check, bot protection, two-factor and social sign-in.

  tool                       licence  free tier                for
  -------------------------  -------  -----------------------  ----------------
  Clean Login                GPLv2+   all free                 front-end login
  FluentAuth                 GPL      all free                 magic link, 2FA,
                                                                Turnstile, log
  Ultimate Member            GPLv2+   big free core            profiles
  ProfilePress               GPLv2+   free core                forms, account
  User Registration          GPL      free core                builder, approval
  Two Factor (WordPress.org) GPL      all free                 TOTP 2FA
  Nextend Social Login       GPLv2+   Facebook, Google, X      social sign-in
  Simple Cloudflare          GPL      all free                 bot check
    Turnstile
  CBX Bookmark & Favorite    GPLv2    free core                saved stories

Note: Loginizer is LGPLv2.1, not GPL.

Do not build on these: WP Bookmarks (closed 2025, security), WordPress
Social Login by Miled (closed 2023), Super Socializer (closed 2026),
Social Login for WordPress (closed 2022). [6]

The plain pick: add a free 2FA plugin and one bot check to the reader
sign-in. Do not add a second account system beside change-readers; the
reader account is the desk's. If social sign-in is needed, Nextend Social
Login sits on the normal WordPress login and does not make its own accounts.


5. The feature list for a newspaper
-----------------------------------

Must have — the site loses reach without it.

  feature                       why                             desk
  ----------------------------  ------------------------------  ----------
  NewsArticle structured data   Google reads the dates, the     yes
                                headline and the author from it
  visible and marked dates      updated stories need a new      part
                                dateModified
  author page with a bio        the byline links to a page the  theme
                                search engine can trust
  news sitemap                  the crawl path for the last     yes
                                two days of stories
  opinion marked as opinion     a trust rule, and Apple News    no
                                asks for the word in the title
  sponsored content marked      Google News policy              no
  about, owner, contact pages   Google News policy              yes (pages)
  stable section addresses      Googlebot-News reads plain      yes
                                links, not scripts
  tags and topics               sections, related stories,      part
                                archive
  breaking news slot            speed is the only edge a        no
                                small paper has
  fast pages, no heavy ads      page speed is a ranking input   theme
  big picture for Discover      1200 px wide, 16:9, and         part
                                max-image-preview:large
  canonical and noindex         stops a copy competing with     yes
                                the original
  accessible pages, WCAG 2.2    the legal floor for a public    theme
                                site
  analytics and Search Console  you cannot see a News penalty   no
                                without it
  takedown contact (DMCA)       the safe harbour rule           no

Should have — clear gain in readers or money.

  feature                       why                             desk
  ----------------------------  ------------------------------  ----------
  metered paywall + markup      the wall must carry              part
                                isAccessibleForFree
  reader accounts               the base for metering, mail     yes
                                and comments
  newsletter                    the channel you own             no
  advert slots and programmatic the first income line           yes
  related stories               cheap second read               no
  live blog                     one page for a running story    no
  RSS and Atom feeds            other outlets and apps          yes
  push notifications            breaking news, no algorithm     no
  comments with a queue         community, and a legal risk     core
  editor's picks and most read  one for meaning, one for heat   part
  picture credit and licence    stops a rights dispute          yes
  fact-check label              makes a fact check eligible     no
  Apple News delivery           a second big audience           no
  archive search                the archive beats social        part
  social auto-post              speed, with a per-post edit     no
  tip line                      readers bring documents         no
  video and podcast             both are news surfaces          yes

Nice to have — a difference, or a test.

  feature                       why
  ----------------------------  ------------------------------------------------
  Web Stories                   Discover traffic, but must be valid AMP
  AMP                           not needed; Google dropped the rule in 2021
  multilingual with hreflang    good in a bilingual town, doubles the work
  e-paper or PDF edition        loyalty for print readers; buy, do not build
  weather and market widgets    stickiness; load them late, they are slow
  bookmarks                     only pays off after accounts
  events calendar               community and newsletter material
  obituaries                    local value, paid notices
  classifieds and jobs          a revenue line of its own
  paid newsletters              after the metered wall works
  partner and syndication mark  when you republish a partner's story


6. Rules when a new plugin arrives
----------------------------------

1. GPL, or a licence that lets us ship it. Read the licence line.
2. One job per plugin. No second SEO suite, no second account system.
3. The plugin must not make a post type the desk makes.
4. The plugin must not print on a page the desk prints: a place, a card or
   a wall. Two prints mean two frames.
5. The theme still holds the look only. A plugin that needs theme code
   gets one plain call or one shortcode, and the desk names it in
   BLANK-DESK-FEATURES.md.
6. Turn a plugin off before you judge a page. The desk must still work.


7. Sources
----------

[1] Leaky Paywall, free tier and fee
    https://leakypaywall.com/free
    https://leakypaywall.com/pricing
[2] Paid Memberships Pro, core and add-ons
    https://www.paidmembershipspro.com/license
    https://www.paidmembershipspro.com/add-ons/pmpro-limit-post-views
[3] Kadence Memberships (Restrict Content)
    https://wordpress.org/plugins/restrict-content/
[4] Ghost newsletters and Mailgun
    https://ghost.org/docs/newsletters
[5] The Newsletter, MailPoet, Listmonk
    https://wordpress.org/plugins/newsletter
    https://wordpress.org/plugins/mailpoet
    https://listmonk.app/
[6] Login and registration plugins
    https://wordpress.org/plugins/clean-login/
    https://wordpress.org/plugins/fluent-security/
    https://wordpress.org/plugins/two-factor/
    https://wordpress.org/plugins/nextend-facebook-connect/
    https://wordpress.org/plugins/simple-cloudflare-turnstile/
    https://wordpress.org/plugins/cbxwpbookmark
[7] SEO plugins and the news sitemap gap
    https://wordpress.org/plugins/wordpress-seo/
    https://rankmath.com/free-vs-pro/
    https://wordpress.org/plugins/wp-seopress/
    https://wordpress.org/plugins/slim-seo/
    https://wordpress.org/plugins/xml-sitemap-feed/
    https://wordpress.org/plugins/gn-publisher/
[8] Google, paywalled content markup
    https://developers.google.com/search/docs/appearance/structured-data/paywalled-content
[9] Google, flexible sampling
    https://developers.google.com/search/docs/appearance/flexible-sampling
[10] Google, article structured data and news sitemap
    https://developers.google.com/search/docs/appearance/structured-data/article
    https://developers.google.com/search/docs/crawling-indexing/sitemaps/news-sitemap
[11] Google News policies and technical guidelines
    https://support.google.com/news/publisher-center/answer/6204050
    https://support.google.com/news/publisher-center/answer/9606708
[12] WCAG 2.2
    https://www.w3.org/TR/WCAG22/
[13] DMCA, section 512
    https://www.copyright.gov/512/
