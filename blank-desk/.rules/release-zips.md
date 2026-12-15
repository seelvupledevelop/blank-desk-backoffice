# Rule: Release Zips — Tests Stay Out of Every Zip

Decision DEC-001, 2026-12-14. This rule ends the flip between two chats.

## The decision

- No zip in `blank-desk-backoffice/blank-desk/dist/` contains a `tests/` path.
- No zip in `dist/` contains a `docs/` path.
- This holds for every plugin, including `blank-desk-editorial`.
- The editorial tests do NOT ship in the zip. BD-603's old line about this is closed by this rule.

## Why

- A release zip ships what a site runs. Tests are not site code.
- Every check runs from the repo tree. Both stacks mount the repo at `wp-content/plugins/<plugin>/`.
- The installer and the doctor run from the code-only zips, and this was proven: both stacks 1,019 passed, 0 failed, with code-only zips.

## The script

- Only `blank-desk-backoffice/blank-desk/scripts/build-zips.sh` builds the zips.
- The script uses one loop. The loop excludes `*/tests/*` for every plugin. No plugin is special.
- The script checks its own output. If any zip holds a `tests/` or `docs/` path, the build fails.

## If you disagree

- Do not edit the script to make one plugin special.
- Change this rule first, with the operator. Then change the script to match.
- One rule, one script. Never two.

## How to check

```bash
cd blank-desk-backoffice/blank-desk
sh scripts/build-zips.sh
cd dist && sha256sum -c checksums.txt
for z in *.zip; do unzip -l "$z" | grep -E '/(tests|docs)/' && echo "BAD $z"; done
```

No output from the `grep` loop means all zips are clean.
