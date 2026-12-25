# Review instructions

Failure in this repo means a reader gets a broken or blank page on ivankristianto.com, a release fails to deploy, or something private (a secret, a draft, a client detail) becomes public. The repo and its PRs are public. Any of those is always Important.

- A claim about behaviour needs a file and a line as evidence.
- If a bug is part of a pattern, say so, so every case gets fixed.
- When these change, re-check what they guard:
  - `wp-content/themes/ik2/inc/assets.php`: every template still gets its critical and section CSS, and nothing new blocks render.
  - `wp-content/themes/ik2/src/webmcp*.js`, REST routes, anything reading posts: only published, public data, read-only.
  - Lab code (`wp-content/plugins/ik2/inc/post-types/lab.php`, `wp-content/plugins/ik2/blocks/lab-tool/`): lab tool URLs stay on the lab origin, game URLs stay on the play origin, and the iframe stays sandboxed.
  - `Dockerfile`, `docker/`, `docker-compose.prod.yml`: the app and nginx images both carry the same public files, with no shared volume.
  - `docker/nginx/default.conf`, `wp-content/plugins/ik2/inc/csp/`: security headers and the CSP are still sent.
  - `scripts/secret-scan.sh`, `scripts/release.mjs`, `.claude/hooks/`, `scripts/check.sh`: no guard weakened or skipped.
  - Copy, commits and docs: no client names, private repos or private URLs.
- Skip lockfiles, generated code (`build/`, `design-system/tokens.css`, `design-system/theme.json`) and anything CI already checks (PHPCS, PHPStan, PHPUnit, ESLint, Stylelint, token sync, secret scan).
- Style and naming are a Nit. Report five of those at most.
