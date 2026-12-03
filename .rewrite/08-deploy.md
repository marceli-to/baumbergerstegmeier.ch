# Deploy and go-live

Everything that has to happen on the server or before go-live, in one
place. Started 2026-10-20 from the plan, before any code was written. Add
to it as the work lands, as cra did ("Deploy notes" in its
`06-progress.md`, which this follows).

Hosting: **Hostpoint** (D10). Deploy as cra/oxid: SSH + `git pull`, built
assets committed (`public/build`), nothing built on the server.

## Before go-live

- [x] The site's PHP is ≥ 8.3 for web **and** CLI (Hostpoint panel + the
      `php` on the SSH path). Record Imagick/GD, WebP/AVIF,
      `upload_max_filesize`, `post_max_size`, `memory_limit` (`04` #1).
- [x] Every user has `email_verified_at` set (production dump of
      2026-10-21: 7 users, none unverified). Email verification is
      removed with the own login (D5).
- [x] Mail sender `noreply@baumbergerstegmeier.ch` (already the local
      `MAIL_FROM_ADDRESS`). SPF did **not** cover Hostpoint: the client's
      mail runs on their own server, SPF `-all`, DMARC `p=reject`. Fixed at
      go-live with `include:spf.mail.hostpoint.ch` (see "Go-live"). Only the
      admin password reset sends mail (below).
- [ ] Optional: an SMTP account for that address. Without one,
      sendmail takes over.
- [x] `/usr/sbin/sendmail` exists on the server (`ls -l /usr/sbin/sendmail`).
- [ ] Leftovers confirmed unused outside the repo (`04` #6):
      `public/js/`, root `public/mix-manifest.json`,
      `public/assets/js/{fancybox,modernizr}.js`, `config/cors.php`.
      `composer.phar` is gone (2026-12-02): the pull deletes it on the
      server, so `composer install` must use the server's own `composer`.
- [ ] Tell the editors: saving a text in the new editor (Tiptap) tidies
      its stored HTML (`04` #3). The visible text does not change.
- [ ] Tell them: login, logout and password reset look slightly different
      (own login with a background image); URLs stay the same.

## Go-live (2026-12-03)

Fresh dump (13:59) and `storage/app/public` loaded locally with
`data:import-production --check`: 137 projects, 1228 image rows, 7 users
(all verified), 43 migrations, nothing pending; all 96 pages and 4973
`/img/…` URLs 200, nothing new in the log. `content.js` before the
deploy: 85 pages identical, the 11 known differences.

On the server, in the order below: CLI PHP 8.4.28 (already on PATH).
`.env`: `CACHE_DRIVER` → `CACHE_STORE`, `MAIL_MAILER=failover` with no
SMTP account (sendmail), `MAIL_FROM_ADDRESS=noreply@baumbergerstegmeier.ch`,
`MAIL_FROM_NAME="Baumberger Stegmeier"`, `SESSION_SECURE_COOKIE=true`;
`BS_*`, `WIRETAP_*`, `MAIL_DRIVER` and the `hundekot.ch` SMTP lines
removed (`BROADCAST_DRIVER`, `REDIS_*`, `PUSHER_*`, `MIX_*`,
`MAIL_ENCRYPTION` still there, unused). Working tree clean, `git pull`,
`composer install` (Laravel 11.44 → 13.38, `robots.txt written for
production`), nothing to migrate, `public/storage` link correct,
`optimize` passes, old `cache/` removed, `images:warm --concurrency=2`:
a few 503 (server load, as on staging), a second run all 200.

`content.js` after: production before vs after differs only on home
(random) and the two "Nächstes Projekt" pages; the Werkliste order is
unchanged on production (the local difference is MySQL vs MariaDB tie
order). `robots.txt`, `index, follow`, sitemap and `llms.txt` checked.

**Mail:** sendmail on Hostpoint works (`/usr/sbin/sendmail` →
`mailwrapper`, Exim relay `webout*.mail.hostpoint.ch`), but the first reset
mail never arrived: `baumbergerstegmeier.ch` mail is on the client's own
server (MX `mail.baumbergerstegmeier.ch`, 212.25.2.194), SPF ended in
`-all` without Hostpoint, DMARC `p=reject`. The DNS (at Hostpoint) now reads
`v=spf1 mx ip4:212.25.2.194/29 ip4:109.70.113.113/32
ip4:109.70.113.114/32 include:spf.mail.hostpoint.ch -all`; the reset mail
then arrived. The failover logs one `Transport "smtp://127.0.0.1:2525"
failed` ERROR per mail (no SMTP configured): expected, not a fault.

**Pre-existing:** `/projekte` answers 500 (route to
`ProjectController::index`, removed in 2023, `7da988f`); nothing links to
it, not in the sitemap. Old production did the same.

**Open:** two `Maximum execution time of 30 seconds exceeded` in the log
(13:34, 13:36 server time, during the deploy) not yet looked at; the admin
checks below (edit/save, reset link) not reported back; rotate the Slack
log webhook (it was pasted into a chat); `images:prune` any time; tell the
editors (Tiptap, login look).

## Dry run with production data (2026-10-21)

The production dump (`sisecufi_bsa`, MariaDB 10.11) and
`storage/app/public` were loaded locally. Production has run the same
migrations as the branch, so the deploy has nothing to migrate. All 94
sitemap URLs answer 200, and so do the 230 image URLs on home, a project,
team and publications. Nothing new in the log. 177 image rows have no file,
all of them soft-deleted (127 on projects), so nothing visible is missing.

## Loading production data locally

Put the production dump (one `.sql` file) and production's
`storage/app/public` as `public/` into `_import/` (gitignored), then:

```
php artisan data:import-production --check
```

It drops and reloads the local database, moves `_import/public` to
`storage/app/public` (the `.sql` stays), runs pending migrations, deletes the old image cache
and the Glide cache (deploy step 7), relinks `public/storage`, and reports the
counts and any live image without a file. `--check` then runs
`images:warm`: every sitemap URL and every `/img/…` URL on those pages,
failing on anything but 200 or a new log entry. No backup is made; refused under
`APP_ENV=production`. `--force` skips the prompt.

## Second dry run (2026-11-27)

Fresh dump (`sisecufi_bsa`, phpMyAdmin, 27 Nov 2026 09:28) and
`storage/app/public` loaded locally, deploy order followed: 43 migrations,
all already run (nothing pending); `optimize` passes; deploy step 7 done
(old `storage/app/public/cache`, 805 MB, removed; Glide cache started empty).
137 projects, 1228 image rows, 7 users (all verified). 177 image rows have no
file, all soft-deleted, the same as in October. All 96 sitemap URLs answer
200; all 4973 `/img/…` URLs on those pages answer 200 (every size, JPEG/WebP/
AVIF), rendering ~635 MB of Glide cache from cold. Nothing new in the log;
190 tests pass. The `files` table is empty, so no publication links to
`/storage/uploads/…` yet; the server still needs the `public/storage`
symlink for when one is uploaded.

Compared with production on the same data (`qa/content.js`: body text and
upload file names of all 96 sitemap pages, both sides; `qa/shots.js` +
`compare.sh` at 1440/390): 85 pages identical, every page 200 on both
sides, no console errors, page heights equal (±2 px). The rest is known:
home is random; the Werkliste orders by `year` only, so projects of the same
year come in the database's tie order (MySQL 5.7 locally, MariaDB on
production; same entries); two projects not in the Wohnen landing
(`gemeindezentrum-38`, `alterswohnungen-rosenau-116`) get no "Nächstes
Projekt" under `/projekte/gebaut/wohnen/…` where production linked an
arbitrary one (the browsing fix of 2026-10-21); the login is the new one.
Pixel differences otherwise are image encoding (Glide vs the old cache).
For go-live: run `content.js <production> <local> /tmp/before` right
before the deploy and `content.js <production> <local> /tmp/after` right
after; `diff -r /tmp/before/a /tmp/after/a` is what the deploy changed in
what the site says (expected: the same differences as above).

## Third load, for staging (2026-12-02)

Dump of 2 Dec 2026 08:19 and `storage/app/public` loaded with
`data:import-production --check`: nothing pending (43 migrations), 137
projects, 1228 image rows, 7 users (all verified), 178 image rows without a
file (one more than before, all soft-deleted, none live). Every sitemap URL
and all 4973 `/img/…` URLs answer 200, nothing new in the log. This is the
data set for the staging site.

## Staging for the client (planned 2026-11-26, set up 2026-12-02)

Set up on `staging.baumbergerstegmeier.ch` with the 2 Dec data; details in
`05-progress.md` ("Staging"). Learned there, for production:

- CLI PHP on the account was 8.2: put `/usr/local/php84/bin` first in
  `PATH` in `~/.bash_profile` (a login shell there doesn't read
  `~/.bashrc`; a new session was back on 8.2 and artisan stopped at
  Composer's platform check). Composer then runs on 8.4 too. The website's PHP
  is set per site in the control panel.
- `git pull` stops on a locally modified `public/robots.txt` (it leaves
  git with this release): `git checkout -- public/robots.txt` first.
- `images:warm --concurrency=2`: at 8, Hostpoint answered 503/500 for a
  few large AVIFs.

Sequence: fresh production dump + `storage/app/public` locally, full
check there, then a staging site with that data for the client to go
through, then the production deploy. Staging data need not match
production exactly: production stays the live data, nothing moves from
staging to production.

- **Not indexed:** anything but `APP_ENV=production` gets `Disallow: /`
  in `robots.txt` (`php artisan seo:robots`) and `noindex, nofollow` on
  every page (`Seo`, `app()->isProduction()`). Use `APP_ENV=staging`;
  HTTP basic auth on top if it shouldn't be public at all.
- **Mail:** the users table holds the real admin addresses, so a reset
  request would mail the editors a staging link. `MAIL_MAILER=log`
  unless delivery is being tested on purpose.
- **Logins:** the client logs in with their usual accounts (the hashes
  come with the dump).
- **Edits are thrown away:** tell the client staging is a copy; nothing
  done there reaches production.
- **Server rehearsal:** on the same Hostpoint account, staging is where
  to settle the server items before the real deploy: PHP ≥ 8.3 for web
  and CLI, Imagick/GD and WebP/AVIF, upload limits (`04` #1), the `.env`
  table below (`APP_URL`, `SANCTUM_STATEFUL_DOMAINS`, …), write access to
  `storage/app/.glide-cache`, `optimize` passing, `ls -l /usr/sbin/sendmail`.
- **Local check before staging:** the "After deploy: check" list below
  (all but the mail tests), plus
  `BASE=… QA_EMAIL=… QA_PASSWORD=… node .rewrite/tools/qa/admin-tour.js`
  for every admin screen.

## Production `.env`

Laravel 13's config files fall back to the framework's defaults, and some
of those changed. Set explicitly:

| Key | Value | Why |
|---|---|---|
| `DB_CONNECTION` | `mysql` | default is now `sqlite` |
| `SESSION_DRIVER` | as today (`file`/`cookie`) | default is now `database` |
| `CACHE_STORE` | `file` | was `CACHE_DRIVER`; default is now `database` |
| `QUEUE_CONNECTION` | `sync` | default is now `database` |
| `FILESYSTEM_DISK` | as today | was `FILESYSTEM_DRIVER` |
| `MAIL_MAILER` | `failover` | SMTP → sendmail → log (D11, below) |
| `MAIL_FROM_ADDRESS` | address on the site's domain | spam (see above) |
| `MAIL_SENDMAIL_PATH` | only if `-bs` fails: `/usr/sbin/sendmail -t -i` | |
| `APP_URL` | exact production origin | Sanctum stateful domains |
| `SANCTUM_STATEFUL_DOMAINS` | production host(s) | admin API |
| `SESSION_SECURE_COOKIE` | `true` | |
| `LOG_STACK` / `LOG_LEVEL` | what the old `logging.php` hard-coded | |

Remove: `BS_*` (`config/client.php` is gone), `MAIL_DRIVER` (dead since L7), `CACHE_DRIVER`,
`FILESYSTEM_DRIVER`, `WIRETAP_*` (D1), `BROADCAST_DRIVER`, `PUSHER_*`,
`MIX_*`, unused `REDIS_*`.

The local `.env` currently sends via a `hundekot.ch` SMTP account as
`marcel@jamon.digital`. **Don't carry that over.**

## Mail: SMTP, then sendmail (D11)

The only mail the application sends is the **admin password reset**
(`AuthController::sendResetLink`, Laravel's `ResetPassword`
notification), to the 7 admin logins. The public site sends nothing (no
contact form). The newsletter leftover `App\Mail\SubscriberVerifyEmail`
and `config/client.php` (read only by it) were removed on 2026-11-26.
Remove the `BS_*` keys from the production `.env`.

Password reset stays (D11), so mail must work even if nobody sets up a
mail account. `config/mail.php`:

```php
'failover' => [
    'transport' => 'failover',
    'mailers' => ['smtp', 'sendmail', 'log'],
],
```

- With working `MAIL_HOST`/`MAIL_USERNAME`/`MAIL_PASSWORD`, SMTP is used.
- If they are missing or wrong, the SMTP connection fails and sendmail
  takes over.
- `log` is the last resort: a reset request never ends in a 500, but the
  mail only lands in `storage/logs/laravel.log`.

## What the pull changes on disk

- `public/build/` (site and admin) is committed; nothing is built on the
  server
- Gone with the pull: `public/assets/js/cms` (Vue 2 admin + TinyMCE),
  `public/assets/css/cms/app.css`, `public/assets/css/app.css`,
  `public/assets/js/app.js`, `public/mix-manifest.json`. The admin fonts in
  `public/assets/css/cms/fonts` stay (the new admin uses them)
- Still there, to decide (`04` #6): `public/js/`, `public/assets/js/
  {fancybox,modernizr}.js` — nothing in the repo uses them
- `composer.phar` is deleted (removed from the repo 2026-12-02); run
  `composer install` with the server's own `composer`
- `storage/app/.glide-cache/` is created on the first image request
- `public/robots.txt` is no longer in git (SEO, 2026-10-21): the pull
  deletes it, `composer install` writes it again (`php artisan seo:robots`,
  per `APP_ENV`). Production gets the crawl rules and the `Sitemap:` line
  from `APP_URL`, every other environment `Disallow: /`

## Removed with the admin UI from oxid (2026-10-21)

`public/assets/css/cms/` (admin fonts) and `public/assets/img/cms/`
(admin icons, placeholder) are deleted from git; delete them on the server
too if the deploy doesn't (rsync without `--delete`). The admin loads
Google Sans from Google Fonts.

## Order on the server

1. Snapshot the production DB and `storage/`.
2. Prepare `.env` (above). Check the PHP version and upload limits.
3. `git pull`, `composer install --no-dev --optimize-autoloader` (also
   writes `public/robots.txt`; without composer: `php artisan seo:robots`).
   `APP_ENV=production` and `APP_URL` must be set before.
4. `php artisan migrate --force`, if the rework adds migrations.
   Check `ls -l public/storage` points at this site's `storage/app/public`
   (not in git; publication PDFs are served from `/storage/uploads/…`);
   if not, `php artisan storage:link --force`.
5. `php artisan optimize:clear && php artisan optimize` (must work: both
   `config:cache` and `route:cache`).
6. Warm the image cache: `php artisan images:warm --concurrency=2` (every sitemap page and
   every `/img/…` URL on them, 8 at a time; `--url=` for another base than
   `APP_URL`, `--concurrency=`). Optional: without it each image renders on
   its first request (JPEG ~0.1 s, WebP ~0.25 s, AVIF ~0.3 s at 1600 px
   locally). It also fails on anything but 200 or a new log entry, so it
   doubles as the check after the deploy.
7. Delete `storage/app/public/cache/` (image-cache renditions, replaced by
   Glide in `storage/app/.glide-cache`).
8. Optional, any time later: `php artisan images:prune` reports uploads
   nothing shows (images uploaded in a form that was never saved, rows
   whose entry is gone, files without a row), `--force` deletes them (row
   soft-deleted, file and image cache removed). On the data of 2 Dec: 122
   owner-less images (258 MB) and 17 stray files from 2023 (1.4 MB); none
   referenced by a teaser, landing place or text. Only uploads older than
   24 h (`--hours=`), so nobody's open form is touched.

## After deploy: check

- [ ] Public: home, projects (overview, landing by state/category, a
      project page), office, team, contact, a 404. Images load, WebP/AVIF
      served where supported.
- [ ] Lightbox on a project page and on a teaser column with two projects.
- [ ] Login (random project cover as background), wrong password message,
      logout from the admin sidebar, `GET /logout` → 405.
- [ ] Password reset over **SMTP**: request it for an admin address, the
      German mail arrives, the link resets and logs in.
- [ ] Password reset over **sendmail**: break the SMTP password in
      `.env` for a moment (`php artisan config:clear` afterwards), request
      again, the mail arrives (and not in spam). Put the password back.
- [ ] Admin: list, edit, save one of each entity; an image upload and
      crop; reorder a list; the editor's link dialog (page list, Icon ↗).
      `.rewrite/tools/qa/admin-tour.js` against production with a real
      account visits every screen (read-only).
- [ ] SEO: `/robots.txt` has the production rules and the `Sitemap:` line;
      `/sitemap.xml` and `/llms.txt` list production URLs; a page's source
      shows `<meta name="robots" content="index, follow">`; a project's
      og:image (`/img/og/…`) opens at 1200 × 630. Submit the sitemap in
      Google Search Console if the site is registered there.
- [ ] Admin → System → Benutzer: list loads; deleting one's own account
      is refused. `/projekt/vorschau/{id}` as a guest redirects to the login.
- [ ] `storage/logs/laravel.log` free of new errors.
