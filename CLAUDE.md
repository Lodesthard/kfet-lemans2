# Kfet ENSIM

Plain PHP 8 + mysqli, jQuery and Bootstrap 4. No framework, Composer, npm or build step. UI text is in French.

## Run
- `docker compose up --build` - site :8001 (https :8002), phpMyAdmin :8003, MySQL :9906
- The build needs `ssl/fullchain.pem` and `ssl/privkey.pem`, which are not in the repo (`ssl/` is gitignored)
- `kfet.sql` data only loads into an empty volume (`docker compose down -v` forces a reload but wipes the local DB). Its structure is applied to any database by `lib/schema.php`.
- `php -l <file>` - the only check available, there are no tests (XAMPP: `C:/xampp/php/php.exe -l`)
- `lib/connect.php` reads `database_logs.txt` from the root of the site (`KEY value` or `KEY=value`). Its host `db` only resolves in Docker; mysqli takes no port in the host, use `-d mysqli.default_port=N`.
- To test without Docker: copy the site to a temp folder with its own `database_logs.txt`. Temp DB: `C:/xampp/mysql/bin/mysql_install_db.exe --datadir=<dir> --port=3407 --password=root`, then `mysqld.exe --defaults-file=<dir>/my.ini`
- Serve it: `php -S 127.0.0.1:8092 -t <copy> -d mysqli.default_port=3407 -d output_buffering=0 -d extension=gd` (GD is off in XAMPP). `php -S` ignores `.htaccess`: test caching/deny rules with a second `httpd.exe -f <minimal conf>` (AllowOverride All)
- Browser tests: the Playwright MCP wants Chrome, which is not installed. Use `playwright-core` from `~/AppData/Local/npm-cache/_npx/*/node_modules` with `executablePath` = `~/AppData/Local/ms-playwright/chromium-*/chrome-win64/chrome.exe`
- `kfet.sql` holds real user data on huge single-line INSERTs: read it with `grep -v '^INSERT'`, edit CREATE TABLE blocks with exact-string edits

## Production (InfinityFree)
- A push on `main` deploys to production: `.github/workflows/deploy.yml` uploads the changed files by FTP (`.github/deploy.sh`) and writes `database_logs.txt` from the GitHub secrets
- Files that must not be public go in the `excluded` list of `.github/deploy.sh`, and in `.htaccess`
- No SSH, cron or remote MySQL, and PHP cannot write outside `htdocs`
- `lib/backup.php` dumps the database to `backups/` every week, triggered by a visit of `index.php`, then emails it through Gmail SMTP (`lib/mail.php`: `mail()` is disabled, only port 587 is open); admins download it from `administrate_backups.php`
- Schema changes: edit the `CREATE TABLE` of `kfet.sql`. `lib/schema.php` applies them on the first connection after a deployment (add/modify only, never drop; strict mode refuses data loss). `deploy.sh` uploads kfet.sql without its INSERT lines. State and errors in `backups/schema.state`, shown on `administrate_backups.php`
- Never commit a database dump: the GitHub repository is public
- Every push on `main` deploys, even a documentation change. Only the files changed since the commit in `htdocs/.deployed-commit` are sent; without that file, all of them are (about 10 min).
- The FTP server drops connections, and seems to rewrite PNG/JPG files after upload: error 553 = file locked for a while, and remote sizes cannot be compared. Files still locked after 5 passes are listed in `htdocs/.deploy-pending` and sent again by the next deployment
- The log of a deployment is only readable once it is finished (`gh run view <id> --log`): a silent run is not a stuck run
- A PHP page cannot be checked with curl or from a workflow: InfinityFree answers with a JavaScript challenge, so use a browser

## Layout
- `*.php` - pages; `lib/*.php` - helpers and form handlers; `lib/admin/<entity>_{add,edit,delete}.php` - admin handlers
- `administrate_<entity>.php` pairs with `js/administrate_<entity>.js`
- `plugins/` - vendored; X-editable-file is patched for Bootstrap 4, do not upgrade it blindly

## Conventions
- Money-moving forms (order, recharge) carry a `request_token` claimed in `processed_requests` inside the payment transaction (`lib/request_token.php`): a resent request is not paid twice. Tables are InnoDB for this.
- Link CSS/JS/images with `asset()` (`lib/asset.php`, adds `?v=mtime`): `.htaccess` caches CSS/JS for a year
- Icons are inline SVG (`icon()` in `lib/asset.php`, class `svg-icon`); `.icon` is taken by the cart buttons
- Pages start with `session_start()`, `require_once('lib/redirect.php')`, `auth_level(n)`: 0 = user, 1 = barista, 2 = admin
- Feedback: redirect with `?<name>_status=<code>`, then map the code to text with `addStatusMessage('<name>', {...})` in JS
- Inline edits (X-editable) POST `pk`, `name`, `value`, or `file` for uploads; `name` is the DB column
- New queries: prepared statements with `bind_param`. Avoid `insert()` in `lib/util.php`, it does not escape values.
- Pass student numbers through `formatStudentNumber()`, which strips a leading letter
- AJAX handlers: send `X-Requested-With: XMLHttpRequest`. `redirectTo()` then answers 403 instead of redirecting, and `lib/command.php` answers JSON

## Gotchas
- PHP 8.1+ mysqli throws on error, so `else` error branches do not run unless `mysqli_report(MYSQLI_REPORT_ERROR)` is set
- Upload paths go through `IMAGES_PATH` (`lib/file.php`); `res/images/baristas/` is created at runtime and is not in git
- Dates are stored in UTC: `lib/connect.php` sets the timezone
- Working copy files are LF (despite `core.autocrlf=true`): write LF when editing with a script. `*.sh` must stay LF (`.gitattributes`).
- Some `users.username` values end with a space, and some names are shared by two people: look up typed names with `findUser()` (`lib/find_user.php`), which handles both
- `auth_level` is copied to the session at login: log in again after changing it in the database

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- For codebase questions, first run `graphify query "<question>"` when graphify-out/graph.json exists. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
