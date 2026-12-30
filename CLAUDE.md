# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this repo is

The **WordPress project + design system** behind [ivankristianto.com](https://www.ivankristianto.com/) — Ivan Kristianto's personal engineering blog. PHP 8.4 / pnpm / Composer / Docker. Two-image deployment to Dokploy via GitHub Actions: an `app` image (PHP-FPM) and an `nginx` image with the same public files baked in — **no shared volume in prod**. Production deploys only when a release is cut (see **Releasing**); merging to `main` does not deploy.

The design system was historically the _only_ thing in the repo. It's now one part of a real WordPress site. `samples/` is gitignored.

## Commands

### Day-to-day

The `composer dev*` scripts wrap the most common Docker actions and are run **from the host** — see the `scripts` block in `composer.json` for the full list (`dev`, `dev:logs`, `dev:shell`, `dev:wp`, `dev:wp:cmd`, `dev:down`, `dev:reset`, `dev:build`).

For things without a composer shortcut, drop to Docker directly:

```bash
docker compose --profile tools run --rm pnpm start                # CSS/JS watch
docker compose --profile tools run --rm composer require <pkg>    # add a PHP dep
```

**No rebuild is needed** for theme PHP, mu-plugin PHP, `theme.json`, or theme CSS/JS — `wp-content/themes`, `wp-content/mu-plugins`, and `vendor` are bind-mounted. Rebuild only when `Dockerfile`/PHP extensions change, or `composer.json` adds a new wpackagist plugin (composer-installed plugins live under `wp-content/plugins/` which is **not** bind-mounted).

### Quality gates

Four linters, all configured to skip `wp-content/plugins/` (composer-managed third-party code). Every gate runs through the tools profile — `docker compose --profile tools run --rm composer <script>` for PHP (`quality`, `lint`, `lint:fix`, `analyse`) and `... run --rm pnpm <script>` for JS/CSS (`lint`, `lint:js`, `lint:css`, `format`):

```bash
docker compose --profile tools run --rm composer quality     # PHPCS + PHPStan
docker compose --profile tools run --rm pnpm lint            # ESLint + Stylelint
```

CI: `.github/workflows/quality.yml` runs all four on push/PR. **Always run the relevant gate before finishing a task** — `composer quality` for PHP changes, `pnpm lint` for JS/CSS changes. PHPCS rules are relaxed for modern PHP (short arrays, namespaces); don't add `// phpcs:disable` comments without checking `phpcs.xml.dist` first.

Secret scanning: `scripts/secret-scan.sh` runs a pinned Betterleaks from the opt-in `.githooks/pre-push` hook and the `Secrets (Betterleaks)` CI job. Change the wrapper only with `node --test tests/secret-scan.test.mjs` passing on the host. Never add `.betterleaks.toml`, `.gitleaks.toml`, `.gitleaksignore` or allow comments; false positives go in `.betterleaksignore` as commit-scoped fingerprints with a reason. Details in `docs/secret-scanning.md`.

## Design system status

`design-system/` is the human-readable design reference. `wp-content/themes/ik2/theme.json` is the source of truth. `pnpm tokens` (`scripts/sync-tokens.mjs`) copies it to `design-system/theme.json` and generates `design-system/tokens.css` with the same `--wp--*` custom properties WordPress prints. `colors_and_type.css` holds only aliases onto those. Quality CI runs `pnpm tokens:check` and fails when the generated files are stale. Never edit them by hand.

## Architecture

`wp-content/plugins/` is **composer-managed via wpackagist**. Don't commit plugin code into that directory; add it to `composer.json` and rebuild the app image.

### Lab

`/lab` is a shell only. The `lab` post type (`wp-content/plugins/ik2/inc/post-types/lab.php`) gives each tool or experiment a page, and the `ik2/lab-tool` block frames the tool from `lab.ivankristianto.com` in a sandboxed iframe. The tools live in a separate repo on a separate instance. Don't add tool code, REST routes for tools, or a tool image here; see `docs/adr/0005-lab-shell-and-separate-instance.md`. The tool URL is entry meta and must be on the lab origin (`IK2_LAB_ORIGIN` overrides it locally, `http://localhost:8787` in `docker-compose.yml`). Pure rules: `composer test` (`tests/php/LabRulesTest.php`) and `node --test tests/lab-tool-rules.test.mjs`. How a tool must look inside the frame is in `docs/lab-tool-guidelines.md`; the stylesheet that implements it lives in the lab repo (`shared/lab.css`), not here.

### Play

`/play` is the lab's shell for the games at play.ivankristianto.com: the `play` post type (`wp-content/plugins/ik2/inc/post-types/play.php`) reuses the lab's meta, the `ik2/lab-tool` block and the entry patterns. Change frame, origin or resize behaviour in the lab code only, never in a copy; see `docs/adr/0006-play-reuses-the-lab-frame.md`. Game URLs must be on the play origin (`IK2_PLAY_ORIGIN` overrides it locally, `http://localhost:8788` in `docker-compose.yml`). No game code goes in this repo.

### Prototype kits

`design-system/ui_kits/blog/` and `samples/` are two separate, diverged prototype kits — neither is the production theme, which is `wp-content/themes/ik2/`. Details in `design-system/CLAUDE.md` (loads when you work in that directory).

### Token flow

`wp-content/themes/ik2/theme.json` is the single source of truth for every design token. Its presets (`color.palette`, `typography.fontSizes`, `spacing.spacingSizes`, `border.radiusSizes` sm 4px / md 6px / lg 8px / pill / round, `shadow.presets` sm / md) become `--wp--preset--<type>--<slug>`. Its `settings.custom` groups (`fontWeight`, `lineHeight`, `letterSpacing`, `transition`, `focus`, `color.scrim`, `color.syntax`, `color.categoryWash`, `color.band*`, `scheme`, `width.full`, `width.measure`, `fontSize.numeral`, `target.size`) become `--wp--custom--<group>--<key>` in kebab-case. SCSS partials reach them through the `$` aliases in `src/styles/_tokens.scss`, which holds aliases only, no values. Plain block `style.css` files use `var(--wp--preset--*)` / `var(--wp--custom--*)` directly. `design-system/theme.json` and `design-system/tokens.css` are generated by `pnpm tokens`, `design-system/colors_and_type.css` aliases the kit's `--color-*` names onto `tokens.css`, and `samples/assets/tokens.css` (gitignored) is an older hand-made copy. Do **not** introduce new values inline: add the token to `theme.json`, alias it in `_tokens.scss` if SCSS needs it, then reference it. The Tokens section of `DESIGN.md` has the full map.

### Iconography

Brand/social icons are inline SVG in `design-system/assets/icons/` and `samples/assets/icons/`. UI-affordance icons pull from Lucide CDN. Do not introduce an icon font or sprite.

### CSS delivery (theme)

The theme's front-end CSS is split for load performance — there is **no monolithic stylesheet**. Do not reintroduce one.

- **Critical CSS** — `src/critical.scss` (reset, typography, layout, skip link, wordmark, header nav, footer) compiles to `build/critical.css` and is **inlined into `<head>` on every page** by `inc/assets.php`. On the front page and single posts the section styles are inlined alongside it, so those pages ship no render-blocking theme stylesheet.
- **Block styles** — each theme block owns a plain (hand-authored, no build step) `blocks/<name>/style.css` referenced from its `block.json` `style` field, so WordPress loads it only when the block is on the page. The plugin's `project-card` block works the same way. This is the pattern to follow for any new block.
- **Section styles** — page/template compositions that aren't blocks live in `src/styles/_*.scss`, are bundled by `src/sections/*.scss` (or compiled per-partial) to `build/section-*.css`, and are enqueued per template by `section_slugs_for_request()` in `inc/assets.php`.
- **Command palette** — `build/palette.css` loads asynchronously (never render-blocking).
- **Image lightbox**: single posts, projects, lab entries and games. `build/lightbox-loader.js` marks the article images worth enlarging (rules in `src/lightbox-rules.js`, run `node --test tests/lightbox-rules.test.mjs`) and imports the `lightbox.js` + `lightbox.css` chunk on first open. Core's `core/image` lightbox stays off; see `docs/adr/0001-own-image-lightbox-over-core.md`.
- **WebMCP tools**: `build/index.js` imports `webmcp.js` only where `document.modelContext` exists (Chromium behind `#enable-webmcp-testing`). It registers read-only `search_articles`, `list_articles` and `get_article` over anonymous `wp/v2/posts?status=publish` requests. Keep them read-only and public-only. Pure logic is in `src/webmcp-rules.js` (`node --test tests/webmcp-rules.test.mjs`); `pnpm test:webmcp` drives headless Chrome against the local stack, so run it from the host (it needs a local Chrome, set `CHROME_PATH` if it isn't in `/Applications`), not the tools container.

`src/styles/_tokens.scss` aliases the `theme.json` custom properties to SCSS vars so partials read naturally; block `style.css` files reference the `var(--wp--preset--*)` custom properties directly.

**Build:** `pnpm build` (`pnpm start` to watch) runs the root `webpack.config.js`, which composes the theme config (`wp-content/themes/ik2/webpack.config.js`, an entry per output) and the ik2 plugin config (`wp-content/plugins/ik2/webpack.config.js`, the syntax highlighter). Block `style.css` files are plain CSS and need no build (bind-mounted).

## Design rules that constrain code changes

These are enforced by the design brief (see `design-system/README.md`). They affect what you may add, not just what you write:

- **One accent color**: Bookcloth green `#2F5D50` (palette slug `signal`). Anything that looks "accent-y" must be `var(--wp--preset--color--signal)` in CSS or `$color-signal` in SCSS (`var(--color-accent)` in the prototype kits). The old terracotta and blue accents are retired. Status colors (green/amber/red) are for status only.
- **Light and dark (Lamplight).** Both palettes live in `theme.json` `settings.custom.scheme` as OKLCH; the palette presets stay hex for the editor. `src/styles/_color-scheme.scss` is the only place that maps them (system preference, plus `data-theme` from the header switch). Never write a one-theme colour in a component, never invert with a filter, and add any new colour to both halves of `scheme`. Details in DESIGN.md, Light and dark.
- **Drafting white `#FCFCFA`** is the page background; pure white Surface `#FFFFFF` is reserved for cards.
- **System fonts only.** Do not add a `@font-face` or load a webfont unless the user asks.
- **No shadows** beyond `--shadow-sm` (card hover) and `--shadow-md` (modal/palette). No gradients, no glassmorphism, no grain, no marketing-style hero imagery.
- **No emoji in chrome.** Body content is the writer's call.
- **No `!important`.** Fix specificity, source order, or the markup instead of forcing overrides.
- **Focus-visible is non-negotiable**: `2px solid` accent, `outline-offset: 3px` (`outline: $focus; outline-offset: $focus-offset;` in SCSS).
- **Sentence case** for body and most UI; tags in lowercase; dates in monospace, ISO 8601 (e.g. `2020-07-08`).
- **Article column 60rem / 960px** (`contentSize`, body 20px on desktop); wide images 75rem / 1200px (`wideSize`); full-bleed chrome 80rem / 1280px. Widths and breakpoints are rem/em so they follow the reader's text size.
- **No transforms / scales / bounces** on hover. Transitions are `200ms ease` (`$transition-base`, `var(--wp--custom--transition--base)`) on `color`/`background`/`border`/`box-shadow` only.

When in doubt, widen margins instead of adding a shadow; tighten type instead of adding an icon.

## When the user asks to "build a page" or "add a component"

1. Decide the target: WordPress production theme (`wp-content/themes/ik2/`) or one of the prototype kits (`design-system/ui_kits/blog/`, `samples/`).
2. Reference tokens — never hardcode hex/px.
3. Mirror the patterns in `design-system/preview/` and the existing JSX/block templates.
4. For prototype kits: register the new JSX file in `index.html` (order matters — components attach to globals).
5. For the WP theme: prefer block templates (`templates/*.html`, `parts/*.html`) over PHP templates. PHP goes in `inc/` under the `IK2\Theme` namespace.
6. If you add a token, add it to `wp-content/themes/ik2/theme.json` first, alias it in `src/styles/_tokens.scss` if SCSS uses it, run `pnpm tokens`, then alias it in `design-system/colors_and_type.css` if the kits use it.

## PHP conventions

- **Prefer named functions and class methods over anonymous closures and arrow functions.** Hook callbacks (`add_action` / `add_filter`), `auth_callback`, `sanitize_callback`, and non-trivial `usort` / `array_map` / `array_filter` callbacks should be named static methods on the registering class — pass `[ self::class, 'method_name' ]`. Local closures inside `render.php` / template files should be namespaced functions in the same file. Named callables show up in stack traces, can be removed by `remove_action` / `remove_filter`, and are easier to test.

## When the user asks to "add a plugin"

```bash
docker compose --profile tools run --rm composer require wpackagist-plugin/<slug>
docker compose up -d --build app
```

Never download a plugin zip into `wp-content/plugins/`. That directory is gitignored and managed entirely by Composer (`installer-paths` in `composer.json` routes `type:wordpress-plugin` packages there).

## Voice (matters for any copy you write into mocks)

First-person, working-engineer, conversational. "I use Cloudflare CDN…", not "We are delighted to announce." Straight quotes, no em-dash flourishes, no exclamation marks unless something genuinely deserves one. CTAs are verb-first with no period: **Browse Guides**, **Read more**, **Subscribe via RSS**.

## Committing

**Always use atomic commits.** One logical change per commit. Never bundle unrelated work into a single commit, even when several files happen to be modified at the same time.

- Group by intent, not by file or directory. A template change + the SCSS that styles it is one commit; a Docker config tweak is a separate commit; an unrelated pattern fix is its own commit.
- Stage explicitly (`git add <files>`), never `git add -A` / `git add .`. If unrelated changes share a file, split with `git add -p`.
- Commit messages follow Conventional Commits: `type(scope): summary`. Types in use here: `feat`, `fix`, `chore`, `refactor`, `docs`, `style`, `test`, `ci`. Scope is the affected area (`theme`, `single`, `articles`, `compose`, `ci`, etc.). Subject is imperative, lowercase, no trailing period, under ~72 chars.
- One commit should ideally pass lint/build on its own. If a commit needs a follow-up to compile, the split is wrong — fold them, or restructure the changes.
- Untracked debug artifacts (screenshots, dumps, `artifacts/`) are never committed without an explicit ask.

## Releasing

`build.yml` does not run on pushes to `main` or on PRs. It runs only when a `v*` tag is pushed or when triggered by hand (`workflow_dispatch`, which pushes `<branch>` + `sha-*` images and does not deploy). On a tag it builds the semver images, moves `latest`, and calls the Dokploy webhook. `docker-compose.prod.yml` pulls `${IMAGE_TAG:-latest}`.

A release is two commands with a PR merge between them. Run both from the host (they need your git and `gh` credentials, so not from the tools container), on a clean `main` that matches `origin/main`. Add `--dry-run` to either one to run its guards and see what it would do.

1. Open the version bump PR. This pushes a `release-vX-Y-Z` branch holding only the `package.json` bump, committed as `chore(release): vX.Y.Z`. Merging that PR does not release or deploy.

   ```bash
   pnpm release patch             # or minor / major / an explicit X.Y.Z
   ```

2. After the PR is merged and Quality has passed on `main`, tag it. This pushes only the tag, which starts the build and the production deploy, and creates the GitHub release with notes generated from the merged PR titles. The tag goes on the tip of `main`, so anything merged after the bump ships too.

   ```bash
   git pull --ff-only
   pnpm release tag X.Y.Z
   ```

Never push a commit to `main` for a release. The guards are in `scripts/release.mjs`, and `node --test tests/release.test.mjs` covers them.

Semver for a website: **patch** for fixes and dependency bumps, **minor** for new features, templates, or blocks, **major** for breaking changes to infrastructure or content structure (PHP major, URL scheme, data migrations).

Only open a release PR, merge it or tag it when the user asks. After the tag is pushed, watch the run with `gh run watch` and confirm the Dokploy deploy. To roll back, set `IMAGE_TAG` to the previous version in the Dokploy UI and redeploy; don't delete or move tags.

## Memory

Project-specific memory lives in `.claude/memory/`. The index is `.claude/memory/MEMORY.md` — read it at the start of each session and consult individual files when relevant. When saving new memories for this project, write them to `.claude/memory/`, not to the global memory store.
