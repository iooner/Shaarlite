<p align="center"><img src="logo.svg" width="96" height="96" alt="Shaarlite"></p>

# Shaarlite

*[Lire en français](README.fr.md)*

Your links, on your own server, in a single folder.

Shaarlite is a personal, minimalist bookmark manager. Drop the folder on any PHP host, open the page, and it is
installed: no database server, no dependencies, no command line.

It keeps the spirit and the URLs of [Shaarli](https://github.com/shaarli/Shaarli). If you are coming from it,
your links, tags and permalinks carry over as they are, and nothing already indexed breaks.

- **Simple**: one folder to copy, setup in the browser.
- **Light**: PHP and SQLite, pages served in a few milliseconds.
- **Careful**: dead-link checking, archive.org copies, a security check at install.
- **Yours**: your data lives in one file you can back up or take with you.

> The interface ships in six languages — French, English, Spanish, Italian, German and Dutch — and more can be added (see Translations).

## Why start from scratch?

Shaarlite began with a Shaarli installed in 2013 that had grown to more than 5,000 links. The goal was to
modernise it without losing a single address that search engines already knew.

Rewriting rather than upgrading was a choice, not a criticism of Shaarli, which does far more than Shaarlite
ever will. The idea was to keep only what a personal link collection needs, and to get four things in return:

- **Code you can read in one sitting.** About 2,000 lines of plain PHP: no framework, no template engine,
  no build step, nothing to install besides the folder itself.
- **A real search over thousands of links.** SQLite with full-text indexing instead of one big file loaded
  on every request.
- **Care for old collections.** After ten years, one link in five is dead. Checking links, flagging them and
  offering the archived copy is built in rather than left to a plugin.
- **An install anyone can do.** FTP access is enough: setup, import, settings and link checking all happen
  in the browser.

What Shaarlite deliberately leaves out: plugins, themes, the REST API, thumbnails, the daily view and the
picture wall. If you need those, Shaarli is the right tool.

## Origin and credits

Shaarlite is freely inspired by [Shaarli](https://github.com/shaarli/Shaarli), created by
[Sébastien Sauvage](https://sebsauvage.net/) and maintained by
[its contributors](https://github.com/shaarli/Shaarli/graphs/contributors). It borrows the concept, the URL
structure, the permalink format and the bookmarklet, so that an existing Shaarli can be replaced in place.
The code itself is written from scratch.

## Install

1. Upload the contents of this folder to your host (FTP or file manager), at the site root or in a subfolder.
2. Open the site in a browser **right away**: the setup page asks for a title, a username and a password.
   Until this is done, the first visitor could create the account.
3. A security check reviews the server configuration.
4. The next step offers to import your links: from a Shaarli, from a bookmarks export, or start empty.

No terminal, no domain configuration.

Requirements: PHP 8.1 or later with `pdo_sqlite`; the `data/` folder must be writable.
The `curl` extension is only needed for link checking and update notices.

## Coming from Shaarli

Right after setup (or later in **Outils → Importer**), upload the `data/datastore.php` file of your Shaarli.
Everything comes across: public and private links, tags, dates and, above all, permalinks, so addresses that
are already indexed stay valid.

Other accepted formats: the JSON of the Shaarli API (same guarantees) and an HTML bookmarks export
("Netscape" format), which has no permalinks: those links get new addresses.

Importing can be repeated without creating duplicates. If the file is larger than your host's upload limit,
drop it by FTP into `data/import/`: it will show up on the tools page.

Older Shaarli versions stored some titles and URLs already escaped (`&amp;`, `&quot;`): they are cleaned up
on import.

To replace a live Shaarli: install Shaarlite at a temporary address, tick "Site de test" in the settings
(search engines are asked to ignore it), check everything, then put it in place of the old one and untick
the option.

## What is kept from Shaarli

- Identical `/shaare/<hash>` permalinks; the old `/?<hash>` form is redirected with a 301.
- `?page=N`, `?searchtags=`, `?searchterm=`, `/feed/atom`, `/feed/rss`, `/tags/cloud`.
- The existing bookmarklet (`/admin/shaare?post=…` and the older `/?post=…`).
- Added: `/sitemap.xml` and `/robots.txt`.

## Reserved tags

Any tag that starts with a dot is **private**: it shows only when you are signed in, and never to visitors — not on link cards, in the tag cloud, in feeds, or through a tag filter. Use them to organize your own collection without exposing it: `.to-read`, `.perso`, a language or status tag. In the add/edit form they appear with a dashed outline. This is the same convention as Shaarli's private tags.

## Appearance and options

A few things can be changed in **Settings**, once signed in:

- **Theme**: light, dark or follow the system, switched from icons in the header.
- **Accent colour**: a colour of your own for the light theme and for the dark theme (Settings → Appearance).
- **Open links in a new tab**: the link title and its archive.org copy open in a new tab.
- **Click counter**: outgoing clicks are counted per link and shown to the administrator only; on by default, can be turned off.

In the add and edit forms, the tag field shows each tag as a removable bubble.

## Translations

The interface ships in six languages — French, English, Spanish, Italian, German and Dutch. The admin picks the language in the settings, and the installer follows the browser's language. Each language is one JSON file in `app/lang/`; French is the reference that defines every key, and a missing key falls back to English, so a partial translation stays usable. Adding a language is just copying `fr.json`, translating the values and opening a pull request — it then appears in the settings on its own. See `app/lang/README.md`; `php bin/lang.php` checks a file and reports how complete it is.

## Updates

If you ask for it (a box ticked at setup, changeable in the settings), Shaarlite checks once a day whether a
new version has been published on GitHub. When there is one, a banner is shown to the logged-in administrator
with a link to the release notes. Nothing is ever downloaded or installed automatically.

**One-click update.** From *Admin → Tools → Version*, the button installs the new version after asking for your password. Before replacing anything, the current code, the configuration and the database are copied to `data/backup/` (the last three are kept); your data folder is never written to. The archive is downloaded over HTTPS from this repository's release only, its SHA-256 is checked against the one GitHub publishes, and if anything fails midway the previous files are put back. It needs the PHP `curl` and `zip` extensions and files writable by the web server; otherwise, replace the files by hand as before. These backups can be listed and deleted from *Tools → Backups*.

To update: replace the files with those of the new version, **without touching the `data/` folder**.

## Docker

To run Shaarlite in a container: `docker compose up -d`, then open `http://localhost:8080`. The data (configuration and database) lives in the `shaarlite-data` volume and survives rebuilds; to keep it in a host folder instead, see the comment in `docker-compose.yml`. Under Docker, update by rebuilding the image rather than with the one-click updater. The `Dockerfile`, `docker-compose.yml` and `.dockerignore` are not part of a normal install and are excluded from the release archive.

## Link checking

Three ways to run it:

- **Outils → "Vérifier 40 liens maintenant"**, by hand.
- **Settings → background checking**: a few links are checked while you are logged in
  (every 10 minutes at most; requires PHP-FPM).
- **Cron job**: `php /path/to/bin/check.php --limit=300`, once an hour.

Links never seen go first; failing ones are rechecked daily, the others every 30 days.
A link is flagged "to verify" after 3 failures on 3 different days.
Nothing is ever deleted automatically.

| State | Meaning | Counts as a failure |
|---|---|---|
| ok | 2xx response | no (resets the counter) |
| dead | 404 or 410 | yes |
| dns | domain not found | yes |
| error | 5xx, timeout, TLS, redirect loop | yes |
| soft | redirected to the site's home page | yes |
| blocked | 401/403/429: the site refuses robots | no |
| skipped | internal address refused (anti-SSRF) | no |

Once logged in, the "À vérifier" menu lists flagged links with three actions: recheck, mark OK
(excludes the link from checking), or replace the URL with the archive.org copy.

## Security

Everything sits in the same folder as the site, to keep installation simple. Data is protected on three levels:

1. `.htaccess` denies `app/`, `data/` and `bin/` (Apache).
2. The database file has a random name (`links-….db`): even on a server that ignores `.htaccess`, it cannot
   be downloaded without knowing that name. Directory listing is blocked.
3. The configuration and the code are PHP files that output nothing when called directly.

Sign-in is rate limited over 15 minutes: 5 failures per address (per /64 network in IPv6), and after 30
failures in total sign-in closes to unknown browsers. A browser you have already signed in from stays
allowed, so an attack cannot lock you out. Visitors never get a session or a cookie.

`bash tests/run.sh` runs about 150 regression and security checks (access control, private links, CSRF,
XSS, injection, sessions, sign-in limits, files never served) against a temporary copy. The `tests/` folder
is not needed on the server and can be deleted there.

Right after setup, a **security check** page reviews the server configuration: `data/`, `app/` and `bin/`
unreachable from the web, `.git` repository not exposed, HTTPS in use, file permissions, random database name,
PHP error display, PHP version. Each item is marked OK, to improve or to fix, with what to do about it.
The page stays available from the tools. If the host prevents the site from calling itself, it lists the links
to check by hand.

**On nginx** (which ignores `.htaccess`), add to the site configuration:

```
location ~ ^/(app|data|bin)/ { deny all; }
location / { try_files $uri /index.php$is_args$args; }
```

**Moving the data out of the site** (optional): move `data/` elsewhere, then create a `data-path.php` file at
the root containing `<?php return '/absolute/path/to/data';`

Also:

- Password hashed with Argon2id; 5 attempts per IP address and 30 overall per quarter of an hour.
- Changing the password closes every other open session.
- Writes go through POST only, with a CSRF token and an `Origin` header check.
- Session cookie is `HttpOnly`, `Secure`, `SameSite=Lax` (Lax rather than Strict, otherwise the bookmarklet
  arrives logged out).
- CSP without inline scripts or styles, prepared statements, escaped output, only `http(s)` URLs accepted.
- Imported files are read as data: a `datastore.php` is never executed, and its objects are unserialised
  without their classes.
- The setup page only works while no configuration exists.

Backup: copy the `data/` folder.

## Trying it locally

In a terminal, go to the folder that contains `index.php`, then:

```
php -S localhost:8000 index.php
```

Open `http://localhost:8000`: setup happens in the browser. The `index.php` argument acts as a router and
replaces the `.htaccess` rules, which PHP's built-in server ignores.

To let the security check test itself locally, start the server with several workers:

```
PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 index.php
```

## Command line (optional)

- `php bin/setup.php`: install or change settings.
- `php bin/import.php file`: import a `datastore.php`, a JSON file or an HTML export.
- `php bin/check.php --limit=300 [-v]`: check links.

## Files

- `index.php` (router), `style.css`, `site.js`, `.htaccess`
- `app/`: `lib.php` (database, session, security), `views.php` (HTML, feeds), `admin.php` (setup, tools,
  settings, security check, update notice), `import.php`, `checker.php`
- `bin/`: command-line scripts
- `data/`: `config.php`, `links-….db`, `sessions/`, `import/` (created at setup)

## License

zlib license, the same as Shaarli: see the `LICENSE` file.
