# Rule: Every Plugin Is Its Own Folder and Can Be Sold Separately

## The rule
- Every plugin lives in its own folder: `blank-desk-backoffice/blank-desk/plugins/blank-desk-<name>/`.
- Save each plugin folder separately. One plugin folder = one zip = one product.
- No plugin folder may require or include a PHP file from another plugin folder. A sold copy must boot on a plain WordPress site by itself.
- Integration with sibling plugins is optional only: call them through `function_exists()`, `apply_filters()`, `do_action()` or the REST API. If the sibling is absent, the plugin still loads and works.
- The plugin folder must hold its own bootstrap file (`blank-desk-<name>.php`), its own `uninstall.php`, its own `readme.txt` and its own `tests/`.
- Release and sale zips hold no `tests/` and no `docs/` (DEC-001).

## Selling
- Sellable copies live in `Plugin/Wordpress-Plugins/Wordpress-<Descriptive>--<Fantasy>/` and are built by `sh scripts/export-sellable.sh`.
- Each sellable copy is a standalone copy of one plugin folder, with its own folder and its own zip in `Plugin/Wordpress-Plugins/dist/` plus `checksums.txt`.
- The sale name uses the product name plus the fantasy name. The header inside the copied bootstrap file is rewritten to `Plugin Name: WordPress <Descriptive>` and its own text domain.

## When you add or change a plugin
1. Keep all its code inside its own folder.
2. Add the folder to `bd_plugin_dirs()` in `blank-desk-core/includes/migrate.php`.
3. Add a mount in `docker-compose.staging.yml`, and the activation list in `scripts/setup-fresh.sh` and `scripts/wpcli-setup.sh`.
4. Add its test to `suite.json` and its table to `selfcheck.php` / `suite.json` if it adds one.
5. Add it to `scripts/export-sellable.sh` when it is offered for sale.
6. Write or update its own `docs/<name>-plugin.md` and append to `Mainchangelog-YYYY-MM-DD.txt`.

## Check
```bash
cd blank-desk-backoffice/blank-desk
sh scripts/build-zips.sh
cd dist && sha256sum -c checksums.txt
# every plugin folder must boot without any sibling plugin folder:
grep -rn "require.*\.\./blank-desk-" plugins/blank-desk-presentations plugins/blank-desk-mail plugins/blank-desk-consent plugins/blank-desk-statdesk plugins/blank-desk-scheduler || true
```
No output from the grep means the sellable plugins are self-contained.
