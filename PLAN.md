# Synbarq - Website Plan

## Goal and users
Marketing website for **Synbarq** (synbarq.ca), a Canadian IT consultancy
offering cloud computing, DevOps, software development, AI automation, big data and
infrastructure migration services. Audience: prospective enterprise and mid-market
clients across Canada. "Working" = fast, responsive, accessible pages plus a contact
form that reliably reaches the team, served from a pinned PHP-FPM + nginx container
with MySQL, with CI validating every push.

## Scope
In scope:
- Five pages: Home, Services, About, Team, Contact (English)
- Self-contained HTML/CSS/JS - no build step, no front-end framework
- PHP backend: contact endpoint writing to MySQL, one-page admin panel (login,
  view, assign, notes, soft delete/restore)
- Dockerfile (PHP-FPM + nginx, pinned, health check) + hardened nginx config
- GitHub Actions CI: internal-link check, docker build, container smoke test
Out of scope for now: French translation, blog/insights, analytics, outbound email
notifications, production deploy/domain setup.

## Architecture
- **Stack**: Plain HTML5 + CSS + vanilla JS; PHP 8.5 (`api/`, `admin/`) with PDO and
  MySQL 8. No framework - the surface is small and the hosting constraint is PHP+MySQL.
- **Data**: `contact_messages` (soft delete via `deleted_at`), `contact_message_notes`,
  `admins` (password_hash), `rate_limits` (hashed IPs), `schema_migrations`.
- **Contract**: JSON only, `{data}` / `{error:{code,message,details}}` + `request_id`;
  validation and unknown-key rejection at the boundary; CSRF token on every mutation;
  cursor pagination on `id`.
- **Hosting/deploy**: the Docker image is the portable artefact (port 8080,
  HEALTHCHECK, migrations on start). Static CDNs such as Vercel can host the pages only.
- **Runtime config**: `DB_*`, `APP_SALT`, `COOKIE_SECURE` from the environment.
- **Rollback**: images are immutable; apply-only migrations mean rollback needs no
  schema undo (see README).
- **CI**: `.github/workflows/ci.yml` - link check → docker build → smoke test.

## Risks and assumptions
- Contact form submissions are stored in MySQL via `api/contact.php`; contact email is
  hello@synbarq.ca.
- No analytics/SEO tooling yet; meta descriptions and semantic HTML are in place.
- Assumed brand direction: deep-navy + maple-red accent, system fonts, no stock
  photos (SVG-only) to keep the site self-contained and fast.

## Phase 1: Site + container + CI
Ship the complete static site, containerised, with CI green on every push.
- [x] Home, Services, About, Contact pages (responsive, accessible, meta tags)
- [x] Shared stylesheet, JS (mobile nav, footer year, mailto form)
- [x] Dockerfile: pinned nginxinc/nginx-unprivileged base, non-root, port 8080, HEALTHCHECK
- [x] nginx config: gzip, security headers, cache headers, try_files fallback
- [x] scripts/check_links.py: verifies every internal href/src resolves
- [x] GitHub Actions CI: link check + docker build + curl smoke test of all pages
- [x] Validated locally: link check, docker build, container smoke test, browser checks

Acceptance: `docker build` succeeds; all four pages return HTTP 200 from the running
container; internal links all resolve; pages render correctly at 390px and 1280px.

## Phase 2: Deploy and domain
Publish to synbarq.ca on a hosting platform (container or static CDN), HTTPS,
www→apex redirect, uptime check, deployment + rollback runbook.
- [x] XML sitemap, robots.txt, OG/Twitter cards, favicon packaging
- [ ] Hosting connected and DNS for synbarq.ca configured
- [ ] Production deploy with health check and documented rollback

Acceptance: https://synbarq.ca serves the site over HTTPS with a green uptime check.

## Phase 3: Contact backend + admin panel
Store contact requests in MySQL and manage them from a one-page admin panel.
- [x] `db/migrations/001_init.sql`: messages, notes, admins, rate limits, migration log
- [x] `POST /api/contact.php`: validation, honeypot, rate limiting, structured logs
- [x] Admin API: session/login/logout, CSRF, list + cursor pagination, view, status,
      assignment, notes, soft delete, restore, admin management
- [x] `admin/`: login, inbox/trash tabs, detail pane, notes, delete/restore
- [x] `tests/run.sh`: 84 assertions against a real MySQL database - passing
- [x] README: setup, endpoints, deployment; .env.example
- [ ] Deployed to production (blocked: hosting + Docker Hub access)

Acceptance: a visitor submits the contact form without a page reload and the message
appears in `/admin/`, where an admin can assign it, add notes and soft delete it.
Verified locally against MariaDB; production deploy still pending.

## Phase 4: Content growth
- [x] Blog / insights section with an RSS feed (`insights.html`, `insights.php`, `feed.xml`, `feed-fr.xml`)
- [x] Bilingual English/French (en-CA / fr-CA) - `*-fr.html` pages with hreflang alternates and language switch
- [x] Privacy policy and legal pages (`privacy.html`/`.php`, `terms.html`/`.php`, French twins)
