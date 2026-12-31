# Be Bite Smart WP Content

![Playwright Analytics Tests](https://github.com/ghiblimagic/be-bite-smart/actions/workflows/playwright.yml/badge.svg?event=pull_request)

> **Scope:** This repo contains non-sensitive theme, plugin, analytic and test logic only.
> Sensitive server configuration files such as `wp-config.php` are not tracked
> here. To edit those, log into DreamHost and use the file manager directly.

### How to use the DreamHost File Manager to Change Sensitive Information

Step 1. Click SFTP Users & Files under Websites

![in the menu to the left find the website button, click it, then click the SFTP Users and files submenu item](readme-images/dreamhost-file-manager-step-1.png)

Step 2: Look for the username that has the domain name "bebitesmart.org" attached to i. Click File manager

![the items are placed in a single row, so once the domain bebitesmart.org is found you can click the file manager](readme-images/dreamhost-file-manager-step-2.png)

Step 3: Select the bebitesmart.org folder, then click the sensitive file you need to edit and select edit

![Show wp-config.php highlighted with a dropdown with edit as the first selectable element](readme-images/dreamhost-file-manager-step-3.png)

## Repository structure

This repo tracks the full `wp-content` directory. Only the plugin has a build step:

| Folder | What WordPress loads | After a change |
| --- | --- | --- |
| `plugins/custom-blocks-for-be-bite-smart` | Compiled files in `build/` | Run `pnpm run build` from inside this folder (not from the `wp-content` root) and commit `build/` too |
| `themes/twentytwentyfive-child` | `style.css` and `css/*.css` directly | Nothing to build |

Playwright tests and GitHub Actions live in `.github/workflows` and `tests/analytics`. These folders contain no CSS and do not require a build step
so changes can be committed and pushed directly.

## Key Locations:

### Custom Blocks Plugin for Be Bite Smart

CSS and logic for all custom blocks.

`plugins/custom-blocks-for-be-bite-smart`

### Child Theme

Site-wide CSS and logic via `functions.php`. We use a child theme so that
updates to the parent Twenty Twenty-Five theme don't wipe our customisations.

`themes/twentytwentyfive-child`

### Custom Plausible Events

Logic for Plausible custom events (kebab-case event names, no custom props).

`themes/twentytwentyfive-child/inc/analytics.php`

#### Event naming

| Pattern | Example |
|--------|---------|
| `{category}-{action}-{language}` | `coloring-books-viewed-english` |
| `{category}-{action}` (no language) | `documentary-watched`, `article-viewed` |

Actions: `viewed` (inline PDF), `downloaded`, `watched` (video), `switched` (site language).

#### Analytics / tracking (hardcoded + PDF overrides)

Most categories are defined in `analytics.php` (no editor setup). **Inline PDF opens** default to `pdf-viewed-english` / `pdf-viewed-spanish`. To track one PDF separately, set **PDF tracking slug (optional)** on that block (e.g. `partnership-pdf`) → View PDF fires `partnership-pdf-viewed-{lang}`, Download fires `partnership-pdf-downloaded-{lang}`.

| Behavior | How it’s determined | Event name(s) |
|----------|---------------------|----------------|
| Episode “Watch Now” / play | Hardcoded | `episodes-watched-english`, `episodes-watched-spanish` |
| Episode video downloads (`educational-video-download` block) | Block class on Education page | `episode-videos-downloaded-english`, … |
| Coloring book inline PDF (`educational-coloring-book-download` block) | View PDF button | `coloring-books-viewed-{lang}` |
| Coloring book PDF file download | `.download-card-pdf-download` in coloring block | `coloring-books-downloaded-{lang}` |
| Other educational PDFs / links (`educational-content-download` block) | Default PDF, or block slug if set | `pdf-viewed-{lang}`, `educational-content-downloaded-{lang}`, or `{slug}-viewed-{lang}` |
| `pdf-toggle` View PDF | Default, or block slug if set | `pdf-viewed-{lang}` or `{slug}-viewed-{lang}` |
| `pdf-toggle` / download-card PDF Download | Default, or block slug if set | `pdf-downloaded-{lang}` or `{slug}-downloaded-{lang}` |
| Mini-documentary | Hardcoded | `documentary-watched` |
| Article links, Read more | Hardcoded | `article-viewed` |
| TranslatePress switcher | Document click delegation (floater renders after footer script) | `language-switched-{lang}` (e.g. `language-switched-spanish`) |

Download-card block types live in `plugins/custom-blocks-for-be-bite-smart/src/shared/download-card/` (shared edit/save). Use **Episode Video Download** for `#download-videos`, **Educational Coloring Book Download** for coloring rows (View PDF + Download per language, like PDF Toggle), **Educational Content Download** for other worksheets/guides.

Optional PDF slugs live in **page content** (block editor), not in git. After deploying, replace old `educational-content-download` rows on Education with the matching new block type in the editor.

**Plausible dashboard:** add goals for `coloring-books-viewed-*`, `coloring-books-downloaded-*`, `pdf-viewed-*`, `episode-videos-downloaded-*`, etc. Retire old `pdf_viewed` / `video_watched` goals.

If the Plausible plugin also logs a generic **file download** goal for PDF clicks, disable automatic file-download tracking in the plugin settings (or ignore that goal) so custom events above are the source of truth.

**Download links:** custom events use `preventDefault` + `plausible(..., { callback })` before starting the file download, so the beacon is not dropped when the browser begins the download (Playwright tests can still pass while production missed events).

### Playwright Tests

Smoke, analytics, video, link, accessibility, and security tests. In GitHub Actions they run against **staging** (`https://staging.bebitesmart.org`) — as it currently stands: neither its database nor its code is refreshed automatically. Locally they default to production (`https://www.bebitesmart.org`). Override the target with `BASE_URL` or `PLAYWRIGHT_BASE_URL` for local or staging runs.

**Security tests always run against production**, regardless of what environment the rest of the suite targets — security checks validate server/file-level hardening specific to production's actual configuration, and staging is intentionally configured differently (no Wordfence, different `.htaccess` state).

**Wordfence is for production only. Don't install or activate it on staging.** The tests run against staging, and Wordfence can rate-limit or block them. Its database tables are also left out when a database is copied to staging, so production's block lists and settings don't come along. Details: [Why Wordfence is production-only](./server-scripts/README.md#why-wordfence-is-production-only).

**Non-technical overview:** see **[TESTING.md](./TESTING.md)** — what each test group checks, how to read results, and known issues in plain language.

**Server-side infrastructure:** see **[server-scripts/README.md](./server-scripts/README.md)** — how to check, pull and push the staging database, how deploys work, SSH key setup, troubleshooting, and the full security review.

**Copying databases between production, staging and local:** see **[local-only-scripts/README.md](./local-only-scripts/README.md)** — the scripts you run on your own computer, first-time setup, and how to avoid overwriting edits made on staging.

**Install and run** (from `app/public/wp-content`):

```bash
pnpm install --frozen-lockfile   # prefer when lockfile is committed
pnpm exec playwright install chromium   # first time only, local browsers
pnpm test                        # all suites
pnpm exec playwright test tests/a11y/axe.spec.js   # a11y only
pnpm exec playwright test tests/smoke/downloads.spec.js   # download URLs return files
pnpm exec playwright test tests/smoke/security.spec.js   # security hygiene
pnpm exec playwright test tests/smoke/seo.spec.js   # SEO essentials
pnpm exec playwright test tests/smoke/https-host.spec.js   # HTTPS + canonical www host
pnpm exec playwright show-report # open HTML report after a run
```

**HTTPS and canonical host** (`tests/smoke/https-host.spec.js`) — production DNS/host checks (skipped when `PLAYWRIGHT_BASE_URL` is not `https://www.bebitesmart.org`):

| Entry | Expected |
|-------|----------|
| `http://bebitesmart.org`, `http://www.bebitesmart.org`, `https://bebitesmart.org` | Resolve to `https://www.bebitesmart.org` (home + `/learn/`) |
| HTTP entry points | First redirect uses **HTTPS** |
| Canonical origin | Home returns **200** over HTTPS |

**Download URLs** (`tests/smoke/downloads.spec.js`) — auto-scans every critical page for download links:

| Pattern | Selector | Expected type |
|---------|----------|---------------|
| PDF-toggle | `.pdf-toggle-block .download-card-pdf-download` | `application/pdf` |
| Episode videos | `#download-videos .ecd-toggle--download` | `video/mp4` |
| Coloring books | `#download-coloring-books .download-card-pdf-download` | `application/pdf` |

Pages with no matching links are **skipped**. Any link found is verified for **HTTP 200** and the expected `content-type`. New PDF-toggle blocks on any critical page are picked up automatically — no per-page config updates needed.

**SEO essentials** (`tests/smoke/seo.spec.js`) — read-only checks on all critical pages plus crawl files:

| Check | Pass when |
|-------|-----------|
| `<title>` | Non-empty, not a WordPress error page |
| `<link rel="canonical">` | Present and matches `PLAYWRIGHT_BASE_URL` + path |
| `<meta name="description">` | Present, at least 50 characters |
| `/robots.txt` | HTTP **200**, non-empty body (`Sitemap:` line optional — noted in report) |
| XML sitemap | HTTP **200** at `/sitemap.xml` (fallbacks: `/sitemap_index.xml`, `/wp-sitemap.xml`) with valid `urlset` or `sitemapindex` |

**Security hygiene** (`tests/smoke/security.spec.js`) — read-only oops detector:

| Path | Pass when | Why |
|------|-----------|-----|
| `/.env`, `/wp-content/debug.log`, `/readme.html`, `/license.txt`, backup dirs, `/.git/HEAD`, `/composer.json` | **403 or 404** | Must not be web-readable |
| `/wp-config.php`, `/wp-config-sample.php` | **Any non-2xx** | Fail only on **2xx** (config served). **500** OK on DreamHost when PHP aborts |
| `/xmlrpc.php`, `/xmlrpc.php?rsd` | **Any non-2xx** | GET/RSD must not return a successful response (405 OK for bare GET) |

Hardening note: production may still serve `readme.html`, `license.txt`, or `xmlrpc.php?rsd` — the test flags those so they can be removed or denied in `.htaccess`.

**View results:** Terminal shows pass/fail during the run. After any run, `pnpm exec playwright show-report` opens `playwright-report/index.html`. In CI, download the `playwright-report` artifact. The wp-config test includes a **Why 500 is acceptable** attachment.

**A11y — what was checked:** Open a passed a11y test in the HTML report and expand **Attachments**. Each page has:
- `{Page} — what was checked` — plain-text summary: WCAG rule tags, pass/fail threshold, excludes, and every **passed rule id** with its description (e.g. `color-contrast`, `image-alt`)
- `{Page} — scan details (JSON)` — same data structured for tooling

Scope: **WCAG 2.0/2.1 A & AA** plus **best-practice** axe rules; fails on **critical, serious, and moderate**; **minor** listed in attachments but non-blocking; YouTube/Vimeo iframes excluded.

Failures usually mean: (1) the page returned HTTP 500 / WordPress error, (2) a block was removed from the page (e.g. Documentary Video, pdf-toggle), (3) WP Super Cache is serving stale HTML, or (4) for a11y tests, a **critical, serious, or moderate** axe violation on any critical page.

`tests/`

For pnpm install errors (`ERR_PNPM_NO_MATURE_MATCHING_VERSION`), see **Quick Start → pnpm install troubleshooting** — same policy for the plugin and theme.

### Github Actions

Workflow configuration for automated CI runs. On every **pull request to `main`**, the workflow runs the full Playwright test suite against staging as the merge gate. It does **not** touch staging's database, and deploying the PR's branch to staging is currently switched off (`deploy-staging` has `if: false`), so staging's code has to be updated by hand for a PR's changes to be tested.

On **merge to `main`**, the workflow deploys to production (requires manual approval).

See **[server-scripts/README.md](./server-scripts/README.md)** for the full infrastructure documentation.

`.github/workflows`

## Performance: Vimeo loads only on play

Guide videos show a text title card, and Vimeo's player loads only when a visitor presses play. This keeps pages light for visitors on slow connections or limited mobile data.

| Page         | Before   | After  | Reduction |
| ------------ | -------- | ------ | --------- |
| Guide page   | 1,029 KB | 482 KB | 53%       |
| Chapter page | 764 KB   | 371 KB | 51%       |

Initial download before pressing play, measured with Playwright on a local copy of the site on December 26, 2026 (one run per page). Vimeo requests before play went from 15 and 13 to 0.

## Quick Start: Setting Up Locally

### Step 1: Log into WordPress

Navigate to `bebitesmart.org/wp-admin` and log in.

### Step 2: Back up the site with Duplicator

In the WordPress dashboard, go to **Duplicator > Packages** and click
**Create New**. Once complete, click **Download Installer** and
**Download Archive** to save both files locally.

![](readme-images/back-up-site-duplicator.png)

**If the download button shows "problem loading web page":**
Log into DreamHost and open the file manager. Navigate to
`bebitesmart.org/wp-content/backups-dup-lite` and download the matching
`.zip` file. You can also download the installer.php.bak file from this folder, but it
will need to be renamed to `installer.php` before use.

You must use the matching installer for that backup, each installer.php is specific to the zip backup.

### Step 3: Set up a local WordPress site with LocalWP

1. Open [LocalWP](https://localwp.com/), click the + button to start a new site.

2. Drag the zip into the "select an existing ZIP or drag your file into the window to import a site' area.

3. Local will automatically detect the package and prompt you to set up a new site.

4. Follow the prompted steps to complete the import

### Step 4: Open the project in VS Code

In LocalWP, right-click your site and select **Open Site Folder** (or the
equivalent option to reveal it in your file manager). Open that folder in
VS Code. any edits made there will be reflected on your local site
immediately.

### Step 5: Install dependencies

Run `pnpm install` in each subdirectory that has a `package.json`. The theme only needs it for `pnpm lint:css`:

```bash
cd themes/twentytwentyfive-child && pnpm install --frozen-lockfile
cd ../../plugins/custom-blocks-for-be-bite-smart && pnpm install --frozen-lockfile
cd .. && pnpm install --frozen-lockfile   # Playwright tests (wp-content root)
```

The `.git` folder is already present since Duplicator included it in the
backup, so there is no need to run `git init` or clone the repo again.

#### pnpm install troubleshooting

**Do not** disable pnpm's release-maturity safety in this repo (no `minimumReleaseAge: "0s"` in any `package.json`, no `.npmrc` with `minimum-release-age=0`). Personal bypasses belong in user config only, if at all.

When install fails with `ERR_PNPM_NO_MATURE_MATCHING_VERSION`:

1. Note the blocked package and version in the error (e.g. old `fsevents` via `@playwright/test`, or a transitive dep of `@wordpress/scripts`).
2. From the failing directory, trace it:
   ```bash
   pnpm why <package-name>
   ```
3. **Fix upstream:** bump the direct dependency; regenerate and commit `pnpm-lock.yaml`.
4. **Lockfile already good:** `pnpm install --frozen-lockfile`
5. **Global pnpm config on your machine:** `pnpm config get minimum-release-age` — adjust user-level settings locally, not in git.

Applies to the Playwright test package, child theme, and custom blocks plugin equally.

### Step 6: Set up the database scripts (optional)

To copy the database from staging or production without a new Duplicator backup, follow the first-time setup in [local-only-scripts/README.md](./local-only-scripts/README.md). Your personal settings go in `local-only-scripts/config.sh`, which git ignores.

### Step 7: Push changes to GitHub and sync the server

#### Setting up SSH access

You will need two SSH keys. one for GitHub and one for DreamHost. Both need
to be set up once before you can push and deploy.

- **GitHub SSH key** follow [GitHub's guide to generating an SSH key and adding it to your account](https://docs.github.com/en/authentication/connecting-to-github-with-ssh)

- **DreamHost SSH key** follow [DreamHost's guide to enabling SSH and adding your key](https://help.dreamhost.com/hc/en-us/articles/216499537)

#### Deploying to the server

Once your SSH key is set up, connect to the server with:

```bash
ssh -i path/to/your-key/.ssh/id_ed##### YourSFTPUsername@bebitesmart.org
```

Replace `path/to/your-key` with the location of your SSH key on your machine
and `id_ed#####` with your actual key filename.
Your SFTP username can be found in DreamHost under **Websites > SFTP Users & Files**.

Then pull the latest changes and clear the cache:

```bash
cd bebitesmart.org/wp-content && git pull origin main && rm -rf cache/supercache/*
```

This pulls the latest commit from `main` and clears WP Super Cache so
visitors immediately see the updated site.

#### wp-config.php and the security test

`wp-config.php` is **not** in this repo. Our security test **does not require 403** for `/wp-config.php` — it fails only on **2xx** (config actually served). DreamHost often returns **500** when something requests that URL directly (PHP aborts before deny rules). That is **acceptable**; forcing **403** would mean moving `wp-config.php` above the web root or custom server config — extra work we skip for this lightweight CI check.

Optional `.htaccess` ideas are noted in `server-snippets/root-htaccess-wp-config.snippet` if you want to experiment; they are not required for CI to pass.

When `WP_DEBUG_LOG` is enabled, WordPress still writes `wp-content/debug.log`; keep debug off in production normally. The security test flags if that file is **web-readable** (HTTP 200). There is no repo `.htaccess` block for the log so you can enable debugging when needed — turn it off and delete the file when finished.

---

## Making Changes to the Child Theme Or Plugin

**Child theme** `app/public/wp-content/themes/twentytwentyfive-child`

No build step. Edit `style.css` or a file in `css/` and reload the page. To check
for duplicated CSS rules, run `pnpm lint:css` from inside this folder.

**Custom blocks plugin** `app/public/wp-content/plugins/custom-blocks-for-be-bite-smart`

Run the build after editing anything in `src/`, before committing. Without it the
site keeps using the old compiled files.

```bash
cd app/public/wp-content/plugins/custom-blocks-for-be-bite-smart
pnpm run build
```

Then do the normal `git add`, `git commit`, `git push` flow.

### How the child theme's cache busting works

`get_css_version()` in the theme's `functions.php` hashes each CSS file's content
and passes it as the version parameter to `wp_enqueue_style()`, which adds it to
the URL (e.g. `style.css?ver=abc123`). When the CSS changes, so does the URL, and
browsers fetch the new file.

**Why the theme has no build step:** it had one until December 2026, but only to
generate this version number; the compiled CSS was never loaded. The number also
didn't change on CSS-only edits, so `get_css_version()` replaced it and the unused
build was removed.

**Why not `filemtime()`?** File modification timestamps aren't preserved on git clone or pull, so the version would change unpredictably across environments.

Content hashing is reliable regardless of how files were deployed.

### Troubleshooting

**Logged-in users still seeing old styles after a deploy**

**Problem:** Occasionally a browser session will stubbornly cache a stylesheet despite a new hash being deployed.

**Solution** Hard refresh
with `Ctrl+Shift+R` / `Cmd+Shift+R` to force a fresh fetch.

**Why this happens** This is a browser quirk, not a build or server issue.

**How to diagnose if its a browser quirk or a bug:** Open the page in an incognito window (logged out).

- **Correct styles do NOT appear in incognito** The change probably isn't on the
  server yet, or the page cache wasn't cleared (see **Deploying to the server**).
  For a block's styles, you may also have forgotten to run `pnpm run build` in the
  plugin: check that its `build/` files were updated on GitHub.

- **Correct styles DO appear in incognito but not in your logged-in session**

  The build and server are fine. WordPress doesn't cache pages for logged-in
  users, so they should always receive a fresh page with the updated stylesheet URL.

  Occasionally a browser will still serve the old stylesheet from its own
  cache despite the URL changing. This is the browser misbehaving, not a
  build or server issue. A hard refresh (`Ctrl+Shift+R` / `Cmd+Shift+R`) forces the browser to bypass its cache and fetch the latest version.

## Child Theme `functions.php` Overview

A quick reference for what each section of `functions.php` handles, so you
know where to look when making changes.

| Section                                   | What it does                                                                                                                                                                            |
| ----------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `get_css_version()`                       | Hashes a CSS file's content for cache busting, so its URL changes whenever the CSS does. Falls back to version `1.0.0` if the file is missing so the site stays up                      |
| `twentytwentyfive_child_enqueue_styles()` | Loads the parent theme CSS, then the child theme stylesheets with their content hashes as version strings. The Forminator stylesheet is only loaded on the contact page                 |
| Hero image preload                        | On the front page only, preloads the hero background image at the correct breakpoint size to improve LCP                                                                                |
| Font preload                              | Preloads the three above-the-fold fonts (Urbanist 400, Urbanist 600, Omnes 500) on the front page only                                                                                  |
| UTM + QR param preservation               | Prevents WordPress's canonical redirects from stripping UTM params and the `?qr` flag used to detect QR code visitors                                                                   |
| Font display                              | Sets `font-display: optional` to prevent layout shift when fonts load slowly                                                                                                            |
| Shared block styles                       | Loads `shared-block-styles.css` via `enqueue_block_assets` so styles apply in both the editor and the front end                                                                         |
| jQuery defer                              | Defers jQuery on the front page for logged-out visitors to improve load speed. Logged-in users and the contact page are excluded                                                        |
| Autosave cleanup                          | Deletes autosave revisions on post save to keep the database tidy                                                                                                                       |
| Submenu hover logic                       | Handles desktop submenu open/close via CSS hover, with JS only handling click-to-close and `aria-expanded` syncing. Bypasses WP's Interactivity API using capture phase event listeners |
| Show more button                          | Toggles hidden content sections on the front page with an `is-visible` class                                                                                                            |
| LCP lazy load fix                         | Forces `loading="lazy"` and `fetchpriority="low"` on images marked with `no-lcp` that WordPress would otherwise eagerly load                                                            |
| Scroll to top accessibility               | Sends keyboard focus to `<main>` when the scroll-to-top button is clicked, using capture phase to beat jQuery's `stopPropagation`                                                       |
| Discord embed                             | Strips author name and URL from oEmbed responses to avoid exposing account information in Discord link previews                                                                         |
| QR experience template                    | Swaps in a header/footer-free template for pages using the `custom/qr-experience` block                                                                                                 |

## Child Theme stylesheets

WordPress loads these files directly, with no build step:

| File                          | Purpose                                                              |
| ----------------------------- | -------------------------------------------------------------------- |
| `style.css`                   | Main child theme stylesheet                                          |
| `css/navbar.css`              | Navbar styles                                                        |
| `css/forminator.css`          | Contact form styles, only loaded on the contact page                 |
| `css/contact-page.css`        | Other contact page styles, only loaded on the contact page           |
| `css/shared-block-styles.css` | Styles shared across blocks, loaded in both the editor and front end |

## Custom Blocks Plugin `custom-blocks-for-be-bite-smart.php` Overview

### Dynamic blocks (PHP rendered)

These blocks use a `render_callback` instead of a static `save()` function,
meaning PHP generates the HTML on each page load rather than storing it in
the database.

| Block         | Why dynamic                                                                                                                                 |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Bio Card      | Uses `wp_get_attachment_image()` to generate correct `srcset`/`sizes` for photos. Template changes update all bio cards site-wide instantly |
| Hero          | WordPress's content sanitizer was mangling `<picture>` and `<source>` tags on static save, so PHP renders them instead                      |
| QR Experience | Swaps in a header/footer-free template for QR code landing pages                                                                            |
| Video Quote   | Appears on high-traffic pages — dynamic rendering allows `srcset` to serve correctly sized thumbnails per device                            |

### Static blocks

These blocks use a standard static `save()` function:
Research Article, Episode Card, Article or Commentary, PDF Toggle,
Unfunded Episode, Educational Content Download, Sponsorship Contact,
News and Coverage, Press Release.

### Shared scripts (manual enqueues)

These JS files are shared across multiple blocks so they can't be owned by
a single block's `viewScript` — they're enqueued manually and only on the
pages that need them:

| Script                                   | Loaded on                             |
| ---------------------------------------- | ------------------------------------- |
| `video-toggle.js`                        | Front page, Education                 |
| `read-more.js`                           | Every page                            |
| `toggle-system.js` + `pdf-toggle` styles | Education, News & Media, Partnerships |

#### How `read-more.js` handles keyboards and screen readers

Its buttons sit **below** the text they open, so the button to close is where
the reader finishes. That means someone using a keyboard or screen reader would
have to go backwards to find the new text, so the script makes up for it:

- **Opening** moves focus to the start of the new text (or the first new card).
  Tab then goes through it and back to the button. Mouse users see no change.
- **Closing** puts focus on the button and scrolls to the top of the block. The
  scroll is instant for people who have asked their device to reduce motion.
- **A link to a `#section`** opens it without moving focus into it, because the
  visitor didn't press a button.

Bio cards have their own script (`bio-toggle.js`) because they swap between two
buttons, but focus works the same way. Both scripts use
`src/shared/open-close-focus.js`, so use that for any new open/close button.

When adding a block that uses it:

- Keep the button after the text in the HTML. Don't reorder them with CSS: the
  keyboard order would no longer match the screen.
- If the same button repeats on a page, add what it's for in
  `.screen-reader-text`, as the book cards do ("Show details: *book title*").
- If it opens a list of cards, name each `<article>` with `aria-labelledby`, so
  a screen reader says which card it landed on.

Tests: `tests/smoke/read-more.spec.js`, "keyboard focus", and
`tests/smoke/bio-card.spec.js`.

### Other

- **Application Passwords** — disabled site-wide for security
- **`wp_kses` allowlist** — adds `<picture>`, `<source>`, and `<iframe>` to
  WordPress's allowed HTML in post content, since WordPress strips these by default

---

## Custom Blocks Plugin webpack entry points

Each block compiles its own `index.js` (editor + frontend logic). A few blocks
or shared scripts have additional entries:

| Entry                    | Purpose                                                                  |
| ------------------------ | ------------------------------------------------------------------------ |
| `bio-card/bio-toggle`    | Open/close logic for bio cards; shares its focus handling with `read-more` |
| `qr-experience/frontend` | Frontend-only JS for the QR experience block, separate from editor logic |
| `read-more`              | Shared open/close logic: Read More, Show More Books, book details        |
| `toggle-system`          | Shared toggle logic used across PDF toggles and related blocks           |
| `video-toggle`           | Shared video toggle logic for front page and education page              |
