# Kfet ENSIM

Plain PHP 8 + mysqli, jQuery and Bootstrap 4. No framework, Composer, npm or build step. UI text is in French.

## Run
- `docker compose up --build` - site :8001 (https :8002), phpMyAdmin :8003, MySQL :9906
- The build needs `ssl/fullchain.pem` and `ssl/privkey.pem`, which are not in the repo. `ssl/` is not gitignored: never commit it.
- `kfet.sql` only loads into an empty volume. `docker compose down -v` forces a reload but wipes the local DB.
- `php -l <file>` - the only check available, there are no tests (XAMPP: `C:/xampp/php/php.exe -l`)
- Does not run as is from XAMPP's `htdocs/kfet-lemans2`: `lib/connect.php` reads `database_logs.txt` from DOCUMENT_ROOT, and its host `db` only resolves in Docker.

## Production (InfinityFree)
- A push on `main` deploys to production: `.github/workflows/deploy.yml` uploads the changed files by FTP (`.github/deploy.sh`) and writes `database_logs.txt` from the GitHub secrets
- Files that must not be public go in the `excluded` list of `.github/deploy.sh`, and in `.htaccess`
- No SSH, cron or remote MySQL, and PHP cannot write outside `htdocs`
- `lib/backup.php` dumps the database to `backups/` every 2 weeks, triggered by a visit of `index.php`; admins download it from `administrate_backups.php`
- Never commit a database dump: the GitHub repository is public

## Layout
- `*.php` - pages; `lib/*.php` - helpers and form handlers; `lib/admin/<entity>_{add,edit,delete}.php` - admin handlers
- `administrate_<entity>.php` pairs with `js/administrate_<entity>.js`
- `plugins/` - vendored; X-editable-file is patched for Bootstrap 4, do not upgrade it blindly

## Conventions
- Pages start with `session_start()`, `require_once('lib/redirect.php')`, `auth_level(n)`: 0 = user, 1 = barista, 2 = admin
- Feedback: redirect with `?<name>_status=<code>`, then map the code to text with `addStatusMessage('<name>', {...})` in JS
- Inline edits (X-editable) POST `pk`, `name`, `value`, or `file` for uploads; `name` is the DB column
- New queries: prepared statements with `bind_param`. Avoid `insert()` in `lib/util.php`, it does not escape values.
- Pass student numbers through `formatStudentNumber()`, which strips a leading letter

## Gotchas
- PHP 8.1+ mysqli throws on error, so `else` error branches do not run unless `mysqli_report(MYSQLI_REPORT_ERROR)` is set
- Upload paths go through `IMAGES_PATH` (`lib/file.php`); `res/images/baristas/` is created at runtime and is not in git
- Dates are stored in UTC: `lib/connect.php` sets the timezone
- Product category 3 = Formule, missing from the column comment in `kfet.sql`

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- For codebase questions, first run `graphify query "<question>"` when graphify-out/graph.json exists. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
