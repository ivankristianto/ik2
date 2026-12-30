# ivankristianto.com

The WordPress project behind [ivankristianto.com](https://www.ivankristianto.com/) — Ivan Kristianto's personal engineering blog. WordPress, plugins, and the **IK2** block theme, with the _"Ink, Paper, and Signal"_ design system as the single source of truth for visual tokens.

## Repository layout

```
.
├── composer.json              # PHP 8.4, plugins via wpackagist, PHPCS + PHPStan
├── package.json               # pnpm, @wordpress/scripts, ESLint/Stylelint/Prettier
├── phpcs.xml.dist             # WordPress Coding Standards ruleset
├── phpstan.neon.dist          # PHPStan level 6 + phpstan-wordpress
├── design-system/             # "Ink, Paper, and Signal" — tokens, previews, UI kit
├── samples/                   # (gitignored) extended prototype sandbox
└── wp-content/
    ├── plugins/               # composer-managed (gitignored)
    ├── mu-plugins/            # custom must-use plugins (gitignored except own code)
    └── themes/
        └── ik2/               # the block theme
```

WordPress core itself is **not** managed in this repo — point your local WordPress install at this `wp-content/` directory (e.g. via `WP_CONTENT_DIR` in `wp-config.php`), or symlink the theme into your existing install.

## Requirements

-   **Docker** + **Docker Compose v2** (the only hard requirement for local dev)
-   Optional, if running PHP/Node directly on the host: **PHP 8.4**, **Node 24+**, **pnpm 12+** (`corepack enable` picks up the version pinned in `packageManager`), **Composer 2+**

## Local development

The whole toolchain runs in Docker — no PHP/Node/Composer/pnpm needed on the host. Helper services (`composer`, `pnpm`, `wp-cli`) live under the `tools` profile, so they're available via `docker compose run --rm <service>` without cluttering the always-on stack.

### First-time setup

```bash
cp .env.example .env
docker compose --profile tools run --rm composer install
docker compose --profile tools run --rm pnpm install
composer dev:build                                    # build images + start the stack
# WordPress  → http://localhost:8080
# DB         → localhost:3306 (user: wordpress / pw: wordpress)
```

First image build is 3–5 min (composer + pnpm + xdebug install inside the image). After that, **almost nothing needs a rebuild** — `wp-content/themes/`, `wp-content/mu-plugins/`, and `vendor/` are bind-mounted into the container.

### Composer dev commands

Composer wraps the most common Docker actions. Run these from the host (requires Composer 2+ installed locally — `brew install composer` on macOS):

```bash
composer dev                    # start the stack (app + nginx + db) in the background
composer dev:build              # rebuild images, then start
composer dev:logs               # tail logs from all services
composer dev:shell              # shell into the running app container
composer dev:wp                 # shell into persistent wp-cli container (then run `wp ...`)
composer dev:wp:cmd -- plugin list   # one-shot wp-cli command (note the `--`)
composer dev:down               # stop the stack (preserves DB and uploads)
composer dev:reset              # wipe DB + uploads, rebuild, start fresh
```

If you don't have Composer on the host, the underlying `docker compose ...` commands still work — see _Stack control_ below.

### The day-to-day loop

| You change…                              | What to run                                                | Need to rebuild? |
| :--------------------------------------- | :--------------------------------------------------------- | :--------------- |
| Theme PHP / mu-plugin PHP                | Reload browser                                             | No               |
| Theme CSS/JS source                      | Start the watcher (see below)                              | No               |
| `composer.json` (new plugin or PHP dep)  | `composer install` then `docker compose up -d --build app` | Yes              |
| `package.json` (new JS dep)              | `pnpm install`                                             | No               |
| `Dockerfile`, `docker/*`, PHP extensions | `docker compose up -d --build`                             | Yes              |
| `theme.json`                             | Reload browser                                             | No               |

### CSS / JS watch

`@wordpress/scripts` writes to `wp-content/themes/ik2/build/`, which is inside the bind mount — the container picks it up automatically.

```bash
docker compose --profile tools run --rm --service-ports pnpm start
```

Leave that terminal open while developing. Refresh browser to see changes.

### Helper services

All run via `docker compose --profile tools run --rm <service> <args>`:

```bash
# Composer
docker compose --profile tools run --rm composer install
docker compose --profile tools run --rm composer require wpackagist-plugin/wordpress-seo
docker compose --profile tools run --rm composer lint

# pnpm
docker compose --profile tools run --rm pnpm install
docker compose --profile tools run --rm pnpm build
docker compose --profile tools run --rm pnpm lint:js
docker compose --profile tools run --rm pnpm format

# WP-CLI
docker compose --profile tools run --rm wp-cli core install --url=http://localhost:8080 --title="Ivan" --admin_user=ivan --admin_email=ivan@example.com --admin_password=changeme
docker compose --profile tools run --rm wp-cli plugin list
docker compose --profile tools run --rm wp-cli theme activate ik2
```

If you prefer, alias the long form:

```bash
alias dc='docker compose'
alias dct='docker compose --profile tools run --rm'
# then:  dct composer install   ·   dct pnpm start   ·   dct wp-cli plugin list
```

### Stack control

```bash
docker compose up -d                       # start app + nginx + db
docker compose down                        # stop (preserves volumes)
docker compose down -v                     # stop + wipe DB and uploads
docker compose logs -f app                 # tail PHP-FPM logs
docker compose logs -f nginx               # tail nginx logs
docker compose exec app sh                 # shell into the running app container
docker compose exec db mariadb -u wordpress -pwordpress wordpress    # DB shell
docker compose restart app                 # restart PHP-FPM (e.g. after php.ini change)
```

### Xdebug

Xdebug is baked into the dev image (`INSTALL_XDEBUG=true` in `.env`). To activate at runtime:

```bash
XDEBUG_MODE=debug docker compose up -d app
```

Then point your IDE at `host.docker.internal:9003`, idekey `VSCODE`, and trigger requests with the _Xdebug Helper_ browser extension.

## Quality gates

Four linters run locally and in CI. **Third-party code under `wp-content/plugins/` is excluded from all four** — those plugins are composer-managed and we never modify them.

| Tool                                          | Scope                                            | Config                              | Excludes                                                  |
| :-------------------------------------------- | :----------------------------------------------- | :---------------------------------- | :-------------------------------------------------------- |
| **PHPCS** (WordPress Coding Standards)        | `wp-content/themes/ik2`, `wp-content/mu-plugins` | `phpcs.xml.dist`                    | `wp-content/plugins/*`, `vendor`, `node_modules`, `build` |
| **PHPStan** (level 6 + phpstan-wordpress)     | same as PHPCS                                    | `phpstan.neon.dist`                 | same as PHPCS                                             |
| **ESLint** (`@wordpress/eslint-plugin`)       | `wp-content/{themes,mu-plugins}/**/*.{js,jsx}`   | `.eslintrc.json` + `.eslintignore`  | same                                                      |
| **Stylelint** (`@wordpress/stylelint-config`) | `wp-content/{themes,mu-plugins}/**/*.{css,scss}` | `package.json` + `.stylelintignore` | same                                                      |

### Run all gates locally

```bash
docker compose --profile tools run --rm composer quality      # PHPCS + PHPStan
docker compose --profile tools run --rm pnpm lint             # ESLint + Stylelint
```

Individually:

```bash
docker compose --profile tools run --rm composer lint         # PHPCS only
docker compose --profile tools run --rm composer lint:fix     # PHPCBF auto-fix
docker compose --profile tools run --rm composer analyse      # PHPStan only
docker compose --profile tools run --rm pnpm lint:js
docker compose --profile tools run --rm pnpm lint:js:fix
docker compose --profile tools run --rm pnpm lint:css
docker compose --profile tools run --rm pnpm lint:css:fix
```

### CI

`.github/workflows/quality.yml` runs the four gates on every push to `main` and every pull request (two parallel jobs: `php` and `js`). To make these blocking, set GitHub **branch protection** on `main` to require both `Quality / PHP (PHPCS + PHPStan)` and `Quality / JS + CSS (ESLint + Stylelint)` to pass before merge.

A third job, `Secrets (Betterleaks)`, scans each push and pull request for credentials. The same scan runs locally from an opt-in pre-push hook. Setup, coverage and limits are in [docs/secret-scanning.md](docs/secret-scanning.md):

```bash
scripts/secret-scan.sh install           # pinned binary into .tools/
git config core.hooksPath .githooks      # opt in to the pre-push hook
```

The `Build & push images` workflow doesn't run on pushes to `main` or on PRs. `pnpm release tag` refuses to push the release tag that starts it until Quality has passed on that commit.

### Running tools on the host instead

If you do have PHP 8.4 / Node 24 / pnpm / Composer locally, the helper services are optional — `composer install`, `pnpm start`, etc. work natively and write to the same paths the bind mounts pick up.

## Common commands

### PHP

```bash
composer lint          # phpcs against wp-content/themes/ik2 and mu-plugins
composer lint:fix      # phpcbf auto-fix
composer analyse       # phpstan analyse (level 6)
```

### JS / CSS

```bash
pnpm start             # wp-scripts dev (watch)
pnpm build             # wp-scripts production build
pnpm lint:js           # ESLint on theme JS/JSX
pnpm lint:css          # Stylelint on theme CSS
pnpm format            # wp-prettier across the tree
```

### Adding plugins

Plugins are installed via [wpackagist](https://wpackagist.org/):

```bash
composer require wpackagist-plugin/wordpress-seo
composer require wpackagist-plugin/cloudflare
```

They land in `wp-content/plugins/{name}/` (routed by `composer/installers`) and stay out of git.

## Deployment

This project deploys to [Dokploy](https://dokploy.com/) as **four Docker images**, built by GitHub Actions and deployed when a release tag is pushed (`pnpm release` opens the version bump PR, `pnpm release tag` tags it after the merge, see CLAUDE.md → Releasing):

| Image                                   | Contents                                                     | Base                                |
| :-------------------------------------- | :----------------------------------------------------------- | :---------------------------------- |
| `ghcr.io/ivankristianto/ik2-app`        | PHP-FPM + WP core + `wp-content` + `vendor` + theme build    | `wordpress:7.1.5-php8.5-fpm-alpine` |
| `ghcr.io/ivankristianto/ik2-nginx`      | nginx + the same public files (for static asset serving)     | `nginx:1.30-alpine`                 |
| `ghcr.io/ivankristianto/ik2-cli`        | wp-cli + the same core, theme, plugins and `wp-config.php`   | `wordpress:cli-php8.5`              |
| `ghcr.io/ivankristianto/ik2-embedder`   | The Corpus worker from `services/embedder`                   | `node:24-slim`                      |

### Image build pipeline

```
composer install (no-dev) ───────────┐
pnpm build                           ├─► production app image ─► nginx image
wordpress:7.1.5-php8.5-fpm-alpine ───┘
```

The `Dockerfile` has three final targets: `development` (with Xdebug, used by `docker-compose.yml`), `production` (locked-down, used by GH Actions) and `cli` (the wp-cli image).

### GitHub Actions

`.github/workflows/build.yml` builds and pushes the images on a `v*` release tag (tagged `X.Y.Z`, `X.Y`, `sha-*` and `latest`) and on manual dispatch (tagged `<branch>` and `sha-*`). Pushes to `main` and pull requests don't build images. Only a release tag triggers the Dokploy redeploy, via repo secret **`DOKPLOY_WEBHOOK_URL`**.

### Dokploy

`docker-compose.prod.yml` is a reference compose for the Dokploy service. Set the following environment variables in the Dokploy UI:

-   `WP_HOME`, `WP_SITEURL`
-   `WORDPRESS_DB_HOST`, `WORDPRESS_DB_USER`, `WORDPRESS_DB_PASSWORD`, `WORDPRESS_DB_NAME`
-   `CORPUS_DB_PASSWORD`: the `ik2_corpus` MySQL user's password, for the `embedder` service. Setup steps are in `wp-content/plugins/ik2/README.md`.
-   8 × WordPress salts (generate via `curl https://api.wordpress.org/secret-key/1.1/salt/`)
-   `IMAGE_TAG` (optional): pin or roll back to a release version such as `1.4.0`. Defaults to `latest`, which moves on each release.

`wp-content/uploads` is a Dokploy-managed persistent volume — everything else in the image is immutable and replaced on each deploy.

The MariaDB instance is **separate** (a Dokploy database service), not bundled in the app stack, so it survives redeploys independently.

### Caching

Two cache layers and a purge on publish, none of which writes to the immutable webroot:

-   **Object cache: `wp-redis`.** The `object-cache.php` drop-in is symlinked in during the build and the PhpRedis extension is compiled into the image. Connection details come from the `REDIS_SERVER` env var (parsed by `docker/wordpress/wp-config-redis.php`).
-   **Page cache: Cloudflare's edge.** A Cache Rule on `www` makes HTML eligible for the edge cache and skips `/wp-admin`, `/wp-json`, `/wp-login.php`, `/wp-cron.php`, `/xmlrpc.php`, `?s=` searches and requests carrying a `wordpress_logged_in_`, `wp-postpass_` or `comment_author_` cookie. Edge TTL follows the origin's `Cache-Control`, so 404s and redirects that send `no-store` are never cached; HTML without one stays at the edge for Cloudflare's default 2 hours.
-   **Purge on publish: the Cloudflare plugin.** With Automatic Cache Management on, it purges a post, its terms, feeds, the home page and the first blog index pages when a post changes. `wp-content/plugins/ik2/inc/cloudflare-purge.php` adds `/articles/`, its next two pages and the Yoast sitemaps through the `cloudflare_purge_by_url` filter, `/lab/` when a lab entry changes and `/play/` when a game changes (each lists every entry on one page, so there are no paged URLs). Connect it at **Settings > Cloudflare** with an API token from the dashboard's WordPress template.

The plugin drops HTML URLs from its purge unless the zone has APO or a legacy Page Rule with Cache Level "Cache Everything"; a Cache Rule alone doesn't count. Keep one of the two in place, or a purge only clears static files.

## Theme

The **IK2** block theme at `wp-content/themes/ik2/` consumes the design system:

-   Slug / text-domain / asset handle: `ik2`. PHP namespace: `IK2\Theme`. Display name: "IK2".
-   `theme.json` is the **single source of truth** for design tokens: presets (palette, font sizes, spacing, radii, shadows) plus `settings.custom` (font weight, line height, letter spacing, transitions, focus, scrim, syntax colors). SCSS reads them through the aliases in `src/styles/_tokens.scss`; block CSS uses `var(--wp--preset--*)` / `var(--wp--custom--*)`. Change tokens here, then run `pnpm tokens` to regenerate `design-system/theme.json` and `design-system/tokens.css`. CI fails if you forget.
-   `style.css` is the theme header; visual styles come from `theme.json` plus any block CSS you add.
-   PHP uses `declare(strict_types=1)` and modern namespacing. PHPCS rules are relaxed where they fight modern PHP (short arrays, namespaces).

The theme expects WordPress 6.6+.

## Design system

`design-system/` is the human-readable design reference (`README.md`). It owns the visual rules: colors, type, spacing, voice, iconography. Read it before writing UI code. Its token files (`theme.json`, `tokens.css`) are generated from `wp-content/themes/ik2/theme.json`, which is the canonical source, and `colors_and_type.css` only aliases them; nothing else may hardcode colors or spacing.

See [`design-system/README.md`](./design-system/README.md) and [`CLAUDE.md`](./CLAUDE.md).

## Conventions

-   One accent color: **Bookcloth green `#2F5D50`** (palette slug `signal`). Status colors (green/amber/red) are for status only.
-   Light and dark. Dark (Lamplight) follows the system, and a header switch pins either theme. Both palettes live in `theme.json`.
-   System fonts only — no webfonts.
-   Borders + whitespace do the hierarchy work. No drop shadows beyond card hover and the command palette.
-   First-person, working-engineer voice in any prose.

Full design rules live in `design-system/README.md`. Code-level guidance for AI assistants lives in `CLAUDE.md`.

## License

Proprietary — © Ivan Kristianto.
