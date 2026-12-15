# Rule: CI/CD — One Local Environment Only

- One CI/CD environment exists: `blank-desk-backoffice/blank-desk/scripts/ci-local.sh`.
- Use only that environment for every local CI/CD run: `bash scripts/ci-local.sh`.
- GitHub Actions uses only that same script (`.github/workflows/ci.yml`). Do not add another workflow or pipeline.
- Do not put CI steps in any other place. Put a new check into `scripts/check-all.sh`; the environment runs it.
- Every CI/CD run must run `scripts/check-all.sh --both --install`, write one report under `reports/`, and return one exit code.
- The CI/CD tests are `scripts/ci-test.sh`. Run them after every edit to the CI/CD files.
- The environment starts its own clean stacks on private ports and removes them after the run. It never touches a developer stack.
- A fresh checkout has no `dev-plugins/` (gitignored) and no `wordpress-plain/`. `scripts/ci-local.sh` downloads Action Scheduler 4.2.0, Query Monitor 4.2.0 and the WordPress core it needs from public wordpress.org URLs. Do not add a token or submodule requirement for them.
- No push and no deploy without operator approval (see `no-push-no-prod.md`).
