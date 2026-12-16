# SiedeStudios

Portfolio, client payments and studio tools for [siedestudios.co.uk](https://siedestudios.co.uk), built with **Laravel 13**, **Inertia 3 + Vue 3**, **Tailwind CSS 4** and **GSAP**.

- **Public site:** Home, Work (projects by category, with screenshot galleries), Services, Contact, and Pay (invoices via PayPal).
- **Fields of Sorrow:** the game's own page at `/fields-of-sorrow`, with a production fund that takes donations through the same PayPal IPN pipeline as invoices, and a playtest sign-up.
- **Hidden tools:** a private pastebin (`/s/{id}`) and testimonial invite links (`/testimonial/{token}`).
- **Admin panel** at `/admin`, with **Discord-only sign-in**. It has a dashboard, projects, categories, services, testimonials, invoices, donations, playtest sign-ups, the PayPal IPN log, shares, messages and settings. Settings are stored in the database and include logo, favicon, social image, accent colour and PayPal email uploads/fields.

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/SiedeStudios/siedestudios.co.uk?ref=redesign)

## Try it in your browser (GitHub Codespaces)

Open **<https://codespaces.new/SiedeStudios/siedestudios.co.uk?ref=redesign>** and click **Create codespace**. The first build takes about 3–5 minutes. It starts PHP and a MySQL 8 container, installs everything, loads demo content, and opens the site on port 8000.

- Admin: go to `/admin` and click **Demo sign-in**. This button only exists in Codespaces and local dev (`APP_ENV=local` with `DEV_LOGIN=true`). It is never available on a production server.
- The PayPal checkout runs in sandbox mode with a placeholder business email, so it won't take real payments.
- If the site isn't running after the codespace restarts, run `bash .devcontainer/serve.sh`.

---

## Install on a server

On a fresh **Ubuntu 22.04/24.04** or **Debian 12/13** server, as root:

```bash
apt-get update && apt-get install -y git
git clone -b redesign https://github.com/SiedeStudios/siedestudios.co.uk.git /var/www/siedestudios
BRANCH=redesign bash /var/www/siedestudios/deploy/install.sh
```

(After the redesign is merged into `main`, drop `-b redesign` and `BRANCH=redesign`.)

The installer asks for your domain, a Let's Encrypt email, the server IP (default `138.201.130.254`), a **Cloudflare API token**, your Discord app keys and your admin Discord ID. It then:

1. Installs Nginx, PHP 8.3 (FPM), **MariaDB**, Node 22, Composer and Certbot with its Cloudflare plugin.
2. **Points your DNS at the server through the Cloudflare API.** It creates or updates the A records for the domain and `www` and removes old CNAME/AAAA records that would send traffic elsewhere. Other records, such as MX for email, are left alone.
3. **Creates its own MariaDB database and user**, with a random 32-character password, and checks that the user can connect. It then writes a production `.env` with `APP_DEBUG=false` and secure cookies.
4. Installs dependencies, builds the front-end, migrates and seeds starter content.
5. Configures an Nginx site for `/var/www/siedestudios/public` with gzip, caching and security headers.
6. **Issues a Let's Encrypt SSL certificate** for the domain and `www`, redirects HTTP → HTTPS, and verifies automatic renewal. With a Cloudflare token it uses the DNS challenge, so it works straight away even before DNS has propagated, and also with the Cloudflare proxy on.
7. Adds the Laravel scheduler cron job (it prunes expired shares).

It's safe to re-run. The `.env`, database, DNS records and certificate are kept or updated in place.

### Cloudflare API token

In Cloudflare, go to **My Profile → API Tokens → Create Token** and use the **Edit zone DNS** template. Under **Zone Resources**, choose **Include → Specific zone → siedestudios.co.uk**. Paste the token when the installer asks. It's stored only in `/root/.secrets/cloudflare.ini` (root-only), so certificate renewals keep working.

The DNS records are created **DNS only** (grey cloud) by default. Answer `yes` to the proxy question, or set `CF_PROXIED=yes`, to put the site behind Cloudflare's proxy (orange cloud). The installer then also tries to set Cloudflare's SSL mode to **Full (strict)**. That needs the token to have **Zone Settings: Edit** too; otherwise set it in the dashboard yourself.

### Unattended install

Every prompt can be answered with an environment variable:

```bash
BRANCH=redesign DOMAIN=siedestudios.co.uk LE_EMAIL=you@example.com \
SERVER_IP=138.201.130.254 CF_API_TOKEN=... CF_PROXIED=no \
DISCORD_CLIENT_ID=... DISCORD_CLIENT_SECRET=... ADMIN_DISCORD_IDS=123456789012345678 \
NONINTERACTIVE=1 bash /var/www/siedestudios/deploy/install.sh
```

If the MariaDB root account uses a password instead of the default socket login, add `DB_ROOT_PASSWORD=...`. Use `DB_NAME`, `DB_USER` and `DB_PASS` to choose your own database name, user and password.

> **Private repository?** Clone over SSH with a [deploy key](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys) (`git clone git@github.com:SiedeStudios/siedestudios.co.uk.git …`) and pass `REPO_URL` the same way.

### Deploying updates

```bash
sudo bash /var/www/siedestudios/deploy/update.sh
```

This enables maintenance mode, pulls the branch, reinstalls dependencies, rebuilds assets, migrates, re-warms caches, then brings the site back up.

---

## Discord login (admin panel)

There are no passwords. The admin panel only accepts Discord accounts whose user ID is on the allowlist.

1. Create an application at <https://discord.com/developers/applications>.
2. Under **OAuth2 → Redirects**, add `https://siedestudios.co.uk/auth/discord/callback`.
3. Put the client ID and secret in `.env`:
   ```dotenv
   DISCORD_CLIENT_ID=...
   DISCORD_CLIENT_SECRET=...
   ADMIN_DISCORD_IDS=123456789012345678
   ```
4. To find your Discord user ID: enable **Settings → Advanced → Developer Mode**, then right-click your name and choose **Copy User ID**.

More admins can be added later in **Settings → Access**. IDs in `.env` are always allowed. Removing an ID signs that account out on its next request.

---

## Payments (PayPal IPN)

1. In **Admin → Settings → Payments**, set your PayPal email and currency. Leave **Sandbox mode** on while testing, and use the email of a sandbox account from [developer.paypal.com](https://developer.paypal.com/dashboard/accounts) while it is on: the sandbox does not know your real PayPal email, so it holds payments sent to it (`Pending`, reason `unilateral`) and nothing is marked paid.
2. Create an invoice in **Admin → Invoices**. It gets a unique reference such as `SS-2611-K3F9QA` and a pay link: `https://siedestudios.co.uk/pay/SS-2611-K3F9QA`.
3. The client opens the link and pays with PayPal (card payments work via guest checkout).
4. PayPal posts an Instant Payment Notification to `https://siedestudios.co.uk/paypal/ipn`. The site verifies it with PayPal, checks it, and marks the invoice **Paid**. Every notification is recorded in **Admin → Payments**.

The IPN handler in `app/Services/PayPal` is a modernised port of [PHP-PayPal-IPN](https://github.com/imLiaMxo/PHP-PayPal-IPN). Compared with the original:

| Original | Now |
|---|---|
| Posts back to `www.paypal.com` | Uses PayPal's IPN verification hosts `ipnpb.paypal.com` / `ipnpb.sandbox.paypal.com` |
| Forces SSLv3 and ships a 2012 CA bundle, both rejected by PayPal today | Uses TLS 1.2+ and the system CA store |
| No `User-Agent` header (PayPal now requires one) | Sends a `User-Agent` |
| Re-encodes `$_POST`, which can break non-ASCII messages | Echoes the raw body back byte-for-byte |
| Matches the response with `strpos` | Requires an exact `VERIFIED` / `INVALID` body and handles timeouts and outages |
| Leaves the checks to you | Enforces PayPal's checks: `Completed` status, unique `txn_id`, receiver email, and exact amount and currency. It also handles refunds and reversals and locks the invoice row while updating it |

---

## Fields of Sorrow (game page and production fund)

`/fields-of-sorrow` is the page for the game. It has its own look (fonts, artwork and motion live in `resources/css/fields-of-sorrow.css`, `resources/js/components/fields-of-sorrow/` and `resources/images/fields-of-sorrow/`) and drops the studio header and footer.

The production fund uses the PayPal account and sandbox switch from **Settings → Payments**. Its limits are under **Settings → Fields of Sorrow**: open or closed, preset amounts, smallest and largest donation, an optional funding target, and whether the supporters list is shown. The fund stays closed until a PayPal business email is set.

How a donation is counted:

1. The form records a `pending` donation with a random token and hands the donor to PayPal (`/fields-of-sorrow/donate/{token}`), with the token in `custom`. It uses the same standard checkout as invoices rather than PayPal's Donate flow, which only Business accounts can use.
2. PayPal posts its IPN to the same `/paypal/ipn` endpoint as invoices. Once verified, the processor checks the receiver, the status (`Completed`), the currency and that the transaction is new, then marks the donation `completed` with the amount PayPal reports.
3. Refunds and reversals take the donation back out of the total; a cancelled reversal puts it back.

Nothing is counted from the donor's browser: the thanks page only reports what the IPN has recorded. Stored per donation: amount, currency, status, PayPal transaction ID, timestamps and the display name if the donor asked to be listed. The IPN log for a fund payment keeps only the payment fields, so no donor email address is stored. Donations that are started and never reach PayPal are pruned after 14 days.

**Admin → Donations** lists confirmed donations with the totals, and can take a name off the public supporters list. A payment PayPal is holding (`Pending`) is listed there as **Held by PayPal** with the reason, and is counted when PayPal reports it as completed.

### Playtest sign-up

The page has a sign-up form for playtests: name, email address and Discord username. Nobody can sign up without ticking that they agree to the playtest terms at `/fields-of-sorrow/playtest-terms`, whose main rule is that nothing from a playtest is shared with anyone. The wording lives in `app/Support/PlaytestTerms.php`; each sign-up stores the version it agreed to, so bump `VERSION` there whenever the wording changes.

**Admin → Playtesters** lists sign-ups, downloads them as CSV and can remove one. The form is switched on and off under **Settings → Fields of Sorrow**, and a Discord alert for new sign-ups under **Settings → Notifications**. Signing up twice with the same email changes nothing. Sign-ups are deleted after 24 months (`privacy:prune`).

To show the game's opening film instead of the studio ident, put it at `public/video/fields-of-sorrow/intro.mp4`.

Fonts on the page are self-hosted: League Gothic, Old Standard TT and Stardos Stencil (SIL Open Font License) and Special Elite (Apache License 2.0).

## Testimonials

1. **Admin → Testimonials → Invite client.** Enter their name, company and role, and optionally upload an avatar and attach the testimonial to a project.
2. Copy the private link (`/testimonial/{token}`) and send it to the client.
3. They choose a star rating, write their testimonial and submit. The link only works once.
4. Approve or reject it from the dashboard or the Testimonials page. Approved testimonials appear on the home page and on the attached project's page.

## Shares (private links)

**Admin → Shares.** Every share gets its own unlisted, `noindex` link like `/s/k3x9ab12cd34`.

- **Text or code** (**New share**): paste it, pick the syntax, and optionally set a password, an expiry or **burn after reading**. Viewers get syntax highlighting, copy, download and a raw view at `/s/{id}/raw`.
- **Files and photos** (**Upload files**): drop in zips, documents, photos or anything else, several at once if you like. Each file becomes its own share. Photos (JPEG, PNG, GIF, WebP, AVIF) open in a viewer; everything else is a download page. You can set a password, an expiry and a **download limit**, after which the link stops working until you raise the limit.

How file shares behave:

- Files upload in pieces, so they are not held back by PHP's `upload_max_filesize`. The cap per file is `SHARE_MAX_FILE_MB` in `.env` (2048 MB by default).
- Files are kept on the private disk (`storage/app/private/shares`) under random names and are only ever sent through the share link. Anything that is not a photo is always sent as a download, so an uploaded HTML or SVG file can never run on the site.
- Each fetch of the file uses one download. Opening a photo's page counts as one, because the page shows the photo. Your own downloads while signed in as an admin are not counted, and resuming an interrupted download is not counted twice.
- **Auto-delete.** Shares are deleted, with their files, a day after they expire, and 7 days after they use up their download limit (`SHARE_DELETE_USED_AFTER_DAYS` in `.env`). The Shares page shows when each one will go.
- **Do not auto-delete.** Turn this on for a share you want to keep. It stays until you delete it yourself, even after its link has stopped working.

## File requests (upload links)

**Admin → File requests → New request.** A file request is the reverse of a share: you get a private link like `/r/k3x9ab12cd34ef56`, send it to someone, and whatever they upload lands in the admin panel.

- Say what you are asking for and add instructions; both are shown on the upload page.
- Set how long the link accepts files, the most files it will take, and the most space they can use in total. You can also add a password, or close the request by hand.
- The sender can add their name and a note. They never see what anyone else sent, and nothing can be downloaded through the link.
- Received files are listed on the request's page, where you can download or delete them. They are kept until you delete them or the request.
- A Discord alert is sent when files arrive, at most once every ten minutes per request (**Settings → Notifications**).

Received files come from whoever has the link, so treat them like email attachments from a stranger. They are stored on the private disk under random names and are only ever sent to a signed-in admin, as downloads. Uploads from anyone stop when the server has less than `SHARE_MIN_FREE_MB` (1024 MB) of disk space free.

## Deploy by voice (Alexa)

Say **"Alexa, update portfolio"** and the server runs `deploy/update.sh`. Install it on the server with `sudo bash deploy/alexa.sh`, then follow [`deploy/alexa/README.md`](deploy/alexa/README.md) to create the private skill on Amazon and the two Alexa routines. Remove it with `sudo bash deploy/alexa.sh --uninstall`.

## Security notes

- **Visitor IP addresses.** Rate limits are per IP address. Only Cloudflare's published ranges are trusted to say who the visitor is, which is right whether the DNS records are proxied or not. If you ever put a different proxy in front of the site, set `TRUSTED_PROXIES` in `.env`, or every visitor will share that proxy's rate limit.
- **Host names.** In production the site only answers for the domain in `APP_URL` and its subdomains (so `www` works). Requests for any other host name get a 400. If you move domain, update `APP_URL` and run `deploy/update.sh`.
- **Admins.** Removing a Discord ID from the allowlist takes effect on that person's next request, everywhere on the site.

## Notifications

Add a Discord webhook URL in **Settings → Notifications** to get a channel alert for new enquiries, paid invoices and testimonial submissions.

---

## Local development

Requirements: PHP 8.3+, Composer, Node 20.19+ (or 22.12+), and MariaDB 10.6+ (or MySQL 8).

```bash
mysql -uroot -e "CREATE DATABASE siedestudios CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
composer install
npm install
cp .env.example .env                      # then set DB_USERNAME / DB_PASSWORD
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder   # optional sample testimonials, invoices, shares (local only)
php artisan storage:link
composer run dev                          # or: php artisan serve & npm run dev
```

### Tests

```bash
php artisan test
```

The feature tests cover the IPN rules (verification, amount, currency, receiver, duplicates, refunds, outages), the Fields of Sorrow donation flow and playtest sign-up, Discord sign-in and the allowlist, public pages and forms, invoices, shares (text, files, photos, download limits and auto-delete), file requests, testimonials and settings uploads, plus regression tests for the security review (spoofed IP addresses and host names, rate limits, removed admins, forged payment messages).

### Project layout

```
app/Services/PayPal/     IPN listener + payment processor (invoices and donations)
app/Services/ProductionFund.php  Fields of Sorrow fund: limits, totals, PayPal hand-over
app/Support/Settings.php Database-backed settings (schema in config/site.php)
app/Http/Controllers/    Public pages, Discord auth, admin (Admin/*)
resources/js/pages/      Inertia pages (public + Admin/*)
resources/js/components/ Logo, aurora, header/footer, admin UI pieces
resources/js/lib/        GSAP/Lenis motion helpers, formatting, syntax highlighting
deploy/                  install.sh (server + SSL) and update.sh
```

All editable settings are declared in `config/site.php`. Adding a field there adds it to the admin Settings page automatically, along with its validation.
