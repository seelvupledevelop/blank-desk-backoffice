# Rule: Newsletter

- One home per fact. `blank-desk-newsletter` owns lists, campaign drafts and Morning mail. `blank-desk-readers` owns subscriber rows, consent, suppression and sending. Never a second subscriber table.
- Three lists only: `rome-it`, `rome-en`, `global`. A new list needs a design note first.
- Consent stays apart from paid membership. No list function reads or writes a plan or a subscription status.
- Double opt-in only. New rows are `pending`. Only `confirmed` rows get mail. Unsubscribe never deletes the reader account.
- One editor, one save path. A person and Hermes AI both call `bd_nl_save()`. A save writes a draft only. A save never sends mail.
- The sent mail uses the campaign subject and body, with the story list added below. Body keeps post HTML only. Subject is plain text.
- Automatic post-to-email is off. No publish hook may create a campaign. It needs option `bd_nl_auto_post_to_email` and a caller in one place, and a test.
- Morning mail: once a day per list, on real cron (`bd_cron_tick`), only when `bd_nl_morning_enabled` is on. Never a WP-Cron event.
- Hermes commands: `draft-newsletter` needs `newsletter:draft`, `queue-morning-mail` needs `distribution:queue`. Hermes cannot send while Morning mail is off. Hermes cannot publish a campaign by itself.
- Append to `Mainchangelog-YYYY-MM-DD.txt` after every change.
