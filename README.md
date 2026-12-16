# Synbarq - synbarq.ca

Marketing website for Synbarq, a Canadian cloud / DevOps / AI consultancy: static
HTML/CSS/JS pages plus a small PHP backend that stores contact requests in MySQL and
serves a one-page admin panel.

## Pages
`index.php`, `services.php`, `about.php`, `team.php`, `contact.php`, `insights.php`, `privacy.php`, `terms.php` - plain HTML/CSS/JS, no build step. Static twins (`*.html`), French pages (`*-fr.html`, with hreflang alternates and a language switch) and RSS feeds (`feed.xml`, `feed-fr.xml`) sit alongside them.

## Run locally
The contact form and admin panel need PHP with `pdo_mysql`, and a MySQL/MariaDB database.
The pages themselves are static, so a browser alone shows everything except the form submit.

```sh
cp .env.example .env              # fill DB_* and APP_SALT
mysql -uroot -p -e "CREATE DATABASE synbarq CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -uroot -p -e "CREATE USER 'synbarq'@'localhost' IDENTIFIED BY '...'; GRANT ALL ON synbarq.* TO 'synbarq'@'localhost'"
php scripts/migrate.php           # applies db/migrations/*.sql once each
php scripts/create_admin.php you@synbarq.ca "Your Name"   # prints a generated password
php -S 127.0.0.1:3000 -t .        # http://127.0.0.1:3000
```

Or run the container (needs Docker Hub for the `php:8.5-fpm-alpine` base):

```sh
docker compose up --build         # app on http://localhost:8080, MySQL in the db service
```

## Backend

`api/` is the JSON API, `admin/` the single-page admin UI (plain JS, no framework).
All responses are JSON in the shape `{data: ...}` or `{error: {code, message, details}}`,
always with a `request_id` for the structured log line written to stderr.

| Method | Path | Auth | Purpose |
| --- | --- | --- | --- |
| POST | `/api/contact.php` | public, rate limited | Store a contact request (JSON body: `name`, `email`, `company?`, `message`, `website?` honeypot) |
| POST | `/api/admin/login.php` | public, rate limited | Sign in; sets an HttpOnly session cookie |
| POST | `/api/admin/logout.php` | admin + CSRF | Sign out |
| GET | `/api/admin/session.php` | admin | Current admin and CSRF token |
| GET | `/api/admin/messages.php` | admin | List (`view=inbox\|deleted`, `status`, `assigned`, cursor `after`/`limit`) |
| GET | `/api/admin/message.php?id=` | admin | One message with notes |
| PATCH | `/api/admin/message.php?id=` | admin + CSRF | Change `status` (`new`, `in_progress`, `closed`) or `assigned_to` |
| DELETE | `/api/admin/message.php?id=` | admin + CSRF | Soft delete (`deleted_at`), idempotent |
| POST | `/api/admin/restore.php` | admin + CSRF | Restore a soft-deleted message |
| POST | `/api/admin/notes.php` | admin + CSRF | Add an internal note |
| GET/POST | `/api/admin/admins.php` | admin + CSRF | List admins / add one |

Validation runs on both sides: the browser checks fields before the fetch (`js/main.js`),
and `api/bootstrap.php` re-validates every field, rejects unknown keys and returns 422
with per-field messages. `contact_messages` keeps a `deleted_at` column instead of
removing rows; status changes and notes are written in transactions. Visitor IPs are
hashed with `APP_SALT` for the rate-limit table, so no raw addresses are stored.

## Tests

```sh
bash tests/run.sh    # 84 assertions against a real MySQL/MariaDB database (synbarq_test)
```

The suite migrates a throwaway `synbarq_test` database, starts a PHP server on a free
port and exercises the contact endpoint, login/CSRF, pagination, status, assignment,
notes, soft delete and restore.

## CI
`.github/workflows/ci.yml` runs on every push/PR: internal-link check (`scripts/check_links.py`), docker build, and a curl smoke test of all pages plus robots.txt, sitemap.xml and asset routes.

## Deployment and rollback
- The Docker image is the deployable artefact: `php:8.5-fpm-alpine` with nginx and PHP-FPM in one non-root-capable image, port 8080, health check; the entrypoint runs `php scripts/migrate.php` before starting the servers (idempotent, tracked in `schema_migrations`).
- It needs a MySQL 8 database: set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `APP_SALT` and `COOKIE_SECURE=1` (HTTPS) on the host. `APP_SALT` must stay stable or rate-limit hashes change; it is not a password and can be any random hex string.
- Deploy: build and push the image or `docker compose up -d` on the server, then point synbarq.ca at it. The admin panel lives at `/admin/` and is `noindex`.
- Rollback: images are immutable - redeploy the previous image tag. Migrations only add tables/columns, so a rollback does not require undoing schema changes.
- Health check after deploy: `curl -fsS https://synbarq.ca/robots.txt`, `curl -fsS https://synbarq.ca/feed.xml`, `curl -fsS https://synbarq.ca/insights.php`, `curl -fsS https://synbarq.ca/index-fr.html`, and `curl -fsS -X POST https://synbarq.ca/api/contact.php -H 'Content-Type: application/json' -d '{}'` should return HTTP 422 with a JSON error (proves nginx → PHP-FPM → MySQL is wired). If any check fails, redeploy the previous image tag and confirm the same checks pass.
- Vercel and other static CDNs cannot run PHP or MySQL: they can host the marketing pages only. The form and `/admin/` need the container (or any PHP 8.3+ host with MySQL), pointed at the same domain so `/api/` stays same-origin.
