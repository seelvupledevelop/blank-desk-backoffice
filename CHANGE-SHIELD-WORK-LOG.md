# Change Shield — work log for later rework

Date: 2026-12-13
Desk: http://127.0.0.1:8230 (blank-backoffice container, cikk-iroda 2.6.0)
Admin login: deskadmin / change-local-desk

## What was done

Wordfence was deactivated on the desk. A custom security plugin, Change Shield 0.1.2, was built and activated in its place. It lives at
`blank-backend/change-shield/` and installs as `change-shield.zip`.

## Files created

- change-shield/change-shield.php        (main plugin, menus, activation)
- change-shield/inc/helpers.php          (desk_t, shield_option, client_ip, ip_in_range)
- change-shield/inc/tables.php           (5 tables: blocks, logins, traffic, audit, scans)
- change-shield/inc/firewall.php         (WAF rules, block, country, is_blocked, block_ip)
- change-shield/inc/brute.php            (failed login counting, lockout, XML-RPC)
- change-shield/inc/loginsec.php         (TOTP 2FA, CAPTCHA, HIBP breach, strong password)
- change-shield/inc/ratelimit.php        (per-address throttling, 404 flood)
- change-shield/inc/blocking.php         (WHOIS)
- change-shield/inc/scanner.php          (core checksums, malware signatures, scheduled)
- change-shield/inc/vuln.php             (outdated/abandoned/removed plugins)
- change-shield/inc/traffic.php          (live traffic log)
- change-shield/inc/audit.php            (audit log + event hooks)
- change-shield/inc/alerts.php           (e-mail alerts)
- change-shield/inc/settings.php         (8 admin screens)
- change-shield/inc/api.php              (3 plain calls)
- change-shield/readme.txt
- change-shield.zip

## Features mapped to Wordfence

| Wordfence feature | Change Shield status |
|---|---|
| Endpoint WAF | Done (rule-based, learning/enabled/disabled) |
| Brute force protection | Done |
| Login security (2FA, CAPTCHA) | Done (TOTP, reCAPTCHA v3) |
| Rate limiting | Done |
| IP blocking | Done (manual, range, expiry) |
| Country blocking | Done (free ip-api.com lookup, cached) |
| Malware scanner | Done (signature-based) |
| File integrity | Done (core checksums) |
| Vulnerability scanner | Done (WPVulnerability DB + version + abandoned + removed + closed) |
| Live traffic | Done |
| Audit log | Done |
| Alerts | Done (e-mail) |
| 2FA passkeys | Not done |
| Real-time threat feed / IP blocklist | Not done (no external feed) |
| Wordfence Central | Not done |
| Multisite | Not tested |

## Auto-prepend (optional, new in 0.1.2)

- File: `change-shield-waf.php` (early loader, no WordPress dependency).
- Install/uninstall via the Firewall screen. Writes `.user.ini`, a block in
  `.htaccess`, copies the loader to the site root, and maintains a flat file
  `wp-content/change-shield-blocks.txt` with the blocked addresses.
- The early loader inspects raw request data with the same regex rules and
  the flat-file IP blocklist, and returns 403 before WordPress loads.
- Verified on the desk: with the WP-level firewall disabled, a SQLi request
  still returned 403 through the auto-prepend loader.

## Known limitations for the developer

1. Rate limiting now uses a dedicated table with an atomic
   INSERT ... ON DUPLICATE KEY UPDATE upsert. Verified: 50 concurrent
   requests counted as 50, no lost increments.
2. The firewall runs on `plugins_loaded` priority 1; it cannot run before
   other plugins load. For true pre-PHP protection, add an auto-prepend file
   (like Wordfence's `.user.ini` / `wordfence-waf.php`).
3. Country lookup uses a free, keyless HTTP service (ip-api.com) with a
   1-day transient cache. For production, bundle a MaxMind GeoLite2 database.
4. Malware scanner uses regex signatures only. Add entropy/heuristic checks
   and a file allow-list baseline.
5. Vulnerability check now consults the WPVulnerability API (free, no key)
   for plugins and themes, including CVE/source and affected version ranges.
   Full scan takes ~20s because of one HTTP request per plugin/theme.
6. TOTP secrets are stored in user meta without encryption. Encrypt at rest.
7. CAPTCHA is reCAPTCHA v3 only. Add hCaptcha and Cloudflare Turnstile.
8. No multisite or network-wide mode was tested.
9. Audit log is stored in the local database only; not tamper-proof or remote.
10. No settings import/export or diagnostics screen yet.
11. The firewall's `firewall_block()` calls `exit` directly; consider a
    cleaner 403 template and a bypass URL for lockouts.

## Security headers (added 0.1.2)

- File: change-shield/inc/headers.php.
- Sends on send_headers: X-Frame-Options, X-Content-Type-Options,
  Referrer-Policy, Permissions-Policy, Content-Security-Policy (report-only
  by default), and HSTS only when is_ssl().
- Verified on the front page and the admin area: 200 with headers present.

## Hardening toggles (added 0.1.2)

- File: change-shield/inc/hardening.php.
- Applied on plugins_loaded priority 1: file editing disabled, XML-RPC off,
  user enumeration blocked, REST users endpoint restricted, PHP execution
  in uploads blocked (.htaccess written or removed), version strings hidden,
  login error messages generic.
- Each toggle tested; site and admin returned 200.

## Open tasks

- Passkeys / WebAuthn for 2FA.
- Real-time IP blocklist feed integration.
- Vulnerability database integration.
- Tests: PHPUnit for helpers, firewall rules, TOTP.
- Packaging: include in install.sh plugin activation list.

## Credentials / URLs

- Desk: http://127.0.0.1:8230
- Admin: http://127.0.0.1:8230/wp-admin (deskadmin / change-local-desk)
- Plugin zip: blank-backend/change-shield.zip
- Tables: wp_change_shield_blocks, _logins, _traffic, _audit, _scans
- Option key: change_shield

## Actions taken on the running desk

- Wordfence deactivated (plugin files left in place).
- Change Shield activated.
- Firewall set back to "learning" after testing (default).
- A block entry added for 10.0.0.5 (test) and removed after testing.