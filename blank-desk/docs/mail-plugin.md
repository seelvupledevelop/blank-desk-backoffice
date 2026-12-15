# Mail plugin — FluentSMTP or WP Mail SMTP

Date: 2026-12-14. Decision: **FluentSMTP** is the recommended engine. The new `blank-desk-mail` plugin does not require it, but it is built so FluentSMTP picks the mail up when it is active.

## Research summary

| | FluentSMTP | WP Mail SMTP |
|---|---|---|
| Measured memory (PluginTests.com) | ~228 KiB | ~432 KiB |
| Paid tier | None. All features free. | Pro from $49 first year, $99/yr after |
| Email logging | Free, on by default | Pro only |
| Fallback connection | Free | Pro only |
| Smart routing by From address | Free | Pro only |
| Failure alerts | Free (Slack/Discord/Telegram) | Pro only |
| Amazon SES, Microsoft 365 | Free | Pro only |
| Open/click tracking | No | Pro only |

## Why FluentSMTP

- Logging, failover and routing by From address are free. The same three things cost $99/yr on WP Mail SMTP.
- Routing by From address fits this project: transactional and newsletter mail keep separate From addresses.
- It is lighter.
- No paid tier means no locked features later.

## Architecture: two streams, kept apart

Transactional mail: verification, password reset, account, receipt, admin. It sends from the transactional From address. It is logged in the transactional log.

Newsletter mail: campaign, morning. It sends from the newsletter From address. It is logged in the newsletter log. The newsletter plugin owns the lists and the campaigns. The mail plugin only transports.

The readers mailer (`bd_mail_config`, `BD_SMTP_*`) stays for backwards compatibility. The mail plugin reuses it when present, so there is one SMTP home. New code uses `bd_mail_send_transactional()` and `bd_mail_send_newsletter()`.

## What the plugin does

- Settings screen: SMTP host, port, encryption, user, password, both From addresses, transport.
- Password stays in wp-config.php in production. The screen masks it.
- Delivery log: one row per send attempt, stream, kind, To, subject, status, error. No mail body. 90-day retention.
- Test send works only to the local catcher. Refused on a real host.
- Fake transport writes to a local box only, for tests.
- Health: the mail plugin is part of the suite (24 plugins). The doctor checks the package list, so an untracked plugin is a FAIL.

## Not done

- No FluentSMTP install. The desk uses its own PHPMailer SMTP settings until the operator installs FluentSMTP.
- No real mail sent. No production change. No push.
- Live provider paths need provider keys.
