# SkillForge — public live demo

A complete, self-contained demo of the LMS for the marketplace listing. It is a
copy of the product with its own database seed, generated course media and a
nightly reset, so visitors can explore every screen without leaving permanent
data behind.

Nothing outside this `demo/` folder is required, and nothing here changes the
real `localhost/` or `frontend/` applications.

---

## What is included

| Area | What the demo shows |
| --- | --- |
| Storefront | Home page, catalogue, categories, course detail, curriculum, preview videos, blog, instructors, certificates |
| Student | `jordan@skillforge.demo` — four enrollments (one free), lesson progress, a completed course with a certificate, wishlist and cart |
| Instructor | `marcus@skillforge.demo` — courses, sales, earnings, payout request, instructor profile |
| Admin | `admin@skillforge.demo` — the full Filament panel at `/admin`, with every write action disabled and explained |
| Catalogue | 7 published courses with designed covers and preview videos; one course has 11 lessons with lesson videos (4 unique lesson recordings) |
| Social proof | Reviews and replies, paid orders, payments, instructor earnings, quiz, certificate, support tickets, blog posts |
| Demo safety | Read-only API guard, disabled admin actions, a persistent demo banner, nightly `demo:reset` |

All accounts use the fixed public password **`Demo1234!`**. It is written in
`DemoSeeder` and echoed on the login page; change both if you want a different
one before publishing.

---

## Deploy on a server

Requirements: a Linux server with Docker Engine + Compose, ports 80 and 443
open, and **two** hostnames pointed at the server — the same two-domain layout
as the product:

- `WEB_DOMAIN` — the Next.js storefront, e.g. `demo.example.com`
- `API_DOMAIN` — Laravel: the API, `/admin` and `/storage`, e.g.
  `api.demo.example.com`

```bash
# 1. Copy this demo folder to the server, then:
cd demo
cp .env.example .env
nano .env          # set WEB_DOMAIN, API_DOMAIN and the database passwords

# 2. Start the stack (first build takes a few minutes)
docker compose up -d --build

# 3. Follow the boot (first request seeds the whole demo)
docker compose logs -f api
```

Open `https://demo.example.com` — Caddy requests both TLS certificates on its
own. The admin panel is at `https://api.demo.example.com/admin`; the storefront
redirects `/admin` there.

Both DNS records must resolve **before** the first start; Caddy cannot issue a
certificate for a name that does not point at the machine yet.

### Sizing

The demo is small: 1–2 vCPU, 2 GB RAM and 20 GB disk is enough for a normal
evaluation. The image contains all generated videos and covers (about 25 MB);
uploads from visitors are disabled, so disk use stays flat.

### What is intentionally disabled

- Checkout, payments and all real gateway configuration. No card data is ever
  collected and `MAIL_MAILER=log` means no email is sent.
- Account changes, password changes, account deletion and instructor
  applications through the API.
- Every create/edit/delete/save action in the Filament admin panel.

The demo banner on the storefront and the notice in the admin panel say this
in plain English.

---

## Nightly reset

The `api` container runs Laravel's scheduler. Once a day at **03:00 UTC**
(`DEMO_RESET_AT` in `.env`) it executes:

```bash
php artisan demo:reset
```

That command:

1. puts the site in maintenance mode for a few seconds,
2. deletes visitor-uploaded files and all database rows,
3. runs `migrate:fresh --seed` (the complete `DemoSeeder` dataset),
4. reinstalls the generated covers, avatars and videos from
   `backend/database/demo-media`,
5. clears caches and brings the site back up.

Run it manually whenever needed:

```bash
docker compose exec api php artisan demo:reset
```

Safety: the command refuses to run unless `DEMO_MODE=true` (or
`--force` is passed), so this folder can never accidentally wipe a production
installation it was copied into.

---

## Local trial

The two-domain defaults in `.env.example` already work locally:

```bash
cp .env.example .env
# WEB_DOMAIN=demo.localhost
# API_DOMAIN=api.demo.localhost
docker compose up -d --build
```

Browsers resolve every `*.localhost` name to `127.0.0.1`, so no hosts-file edit
is needed. Caddy signs both names with its local CA; accept the warning once per
host:

- Storefront: `https://demo.localhost`
- Admin panel: `https://api.demo.localhost/admin`

`http://` redirects to HTTPS on both.

The stack also publishes loopback ports for debugging. They are fine for
`curl` and for checking that a container answers, but signing in there fails:
the pages are built for the HTTPS hostnames above, and Laravel only sets its
session cookie over HTTPS.

- API / admin: `http://127.0.0.1:8080`
- Storefront: `http://127.0.0.1:3000`

---

## Structure

```
demo/
├── backend/                    Laravel API + Filament admin (copy of localhost/)
│   ├── app/Support/DemoMode.php
│   ├── app/Http/Middleware/DemoReadOnly.php
│   ├── app/Console/Commands/DemoReset.php
│   ├── database/seeders/DemoSeeder.php
│   ├── database/demo-media/     generated covers, avatars, videos, branding
│   └── docker/                  demo entrypoint, nginx, php, supervisor
├── frontend/                   Next.js storefront (copy of frontend/)
│   └── src/components/DemoBanner.jsx
├── docker/caddy/Caddyfile      two-hostname routing (storefront / API+admin)
├── scripts/make_demo_media.py  reproducible media generator
├── docker-compose.yml
└── .env.example
```

The catalogue is defined in one place: `backend/database/seeders/DemoSeeder.php`.
Changing a course title there also changes the database row; the cover image
name follows the course slug, so regenerate media after changing slugs.

### Regenerating media

Requires Python 3, Pillow and `imageio-ffmpeg`:

```bash
python -m pip install pillow imageio-ffmpeg
python demo/scripts/make_demo_media.py --force
```

The script writes into `backend/database/demo-media`; the next reset installs
the new files. Videos are short branded slide previews (H.264, browser
compatible, no audio).

---

## Demo credentials

These accounts are fixed rows in `DemoSeeder`; the login page shows the same
addresses and password.

| Role | Email | Where to sign in |
| --- | --- | --- |
| Student | `jordan@skillforge.demo` | `/login` |
| Instructor | `marcus@skillforge.demo` | `/login` |
| Admin | `admin@skillforge.demo` | `/admin` |

Password for all three: `Demo1234!`

---

## Troubleshooting

**The site loads but every API call fails with 419.**  
Your browser is on `http://`, or on one of the loopback debug ports, while
`SESSION_SECURE_COOKIE=true`. Always use `https://` with the two hostnames from
`.env`. If the storefront and the API ended up on different hosts than the
ones baked into the bundle, rebuild the web image — `NEXT_PUBLIC_*` values are
compiled in, not read at runtime.

**The admin panel has no styles, or /admin on the storefront answers 404.**  
The admin panel is served by the API hostname, which proxies everything to the
api container (Filament's `/css/*`, `/js/*`, `/fonts/*` included). The
storefront redirects `/admin*` to `API_DOMAIN`. If you put the stack behind
another proxy, route both hostnames and do not strip those paths.

**Login says the credentials are wrong.**  
Use the three addresses above with `Demo1234!`. If you changed the password,
edit `DemoSeeder` **and** `frontend/src/app/(main)/(auth)/login/Login.jsx`, then
rebuild the images (`docker compose up -d --build`) and reset once.

**My `DEMO_RESET_AT` change did nothing.**  
The schedule is read when `schedule:work` starts; restart the API container
(`docker compose restart api`) after changing it.

**The demo reset failed and the site stayed in maintenance mode.**  
Run `docker compose exec api php artisan up` and check
`docker compose logs api`. The reset re-raises the original error in the log.

**I want a clean database without re-downloading media.**  
The media is in the image; `demo:reset` only rebuilds the database and recopies
the files. It does not need the network.

---

## Marketplace form answers

- **Demo URL:** `https://demo.example.com` (the storefront host)
- **Admin URL:** `https://api.demo.example.com/admin` (the API host)
- **Student login:** `jordan@skillforge.demo` / `Demo1234!`
- **Instructor login:** `marcus@skillforge.demo` / `Demo1234!`
- **Admin login:** `admin@skillforge.demo` / `Demo1234!`

Use a dedicated subdomain (for example `demo.yourdomain.com`) so the demo can
be taken offline later without affecting the product site.
