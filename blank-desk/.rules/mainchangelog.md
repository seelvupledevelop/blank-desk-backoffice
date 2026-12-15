# Rule: Always Use Main Changelog .txt

## The file
- Name: `Mainchangelog-YYYY-MM-DD.txt`
- Example: `Mainchangelog-2026-12-14.txt`
- Place: root folder of this repo (`blank-desk-backoffice/blank-desk/`).
- Copies may also live in the workspace root and `wordpress-plain/`.
- Cap: 3 MB. That is 3,000,000 bytes.

## How to use it
1. Every change must append to the Mainchangelog .txt file. No change is finished without its entry.
2. Before work, open the file for today.
3. If no file for today exists, make one.
4. After every change, add one entry with date and time.
5. Each entry must say: what changed, which files, what was tested, what was not tested.
6. Check the file size after each write.
7. If the file is over 3 MB, remove the oldest entries first. Never remove the newest entry.
8. Never delete the file.
9. Never put secrets, passwords, or personal data in the file.
