---
name: verify
description: Verify a change in the running site. Starts a throwaway WordPress stack from this checkout on port 8090, loads test data, exercises the changed part, tries a case that should fail, and shows the output or a screenshot. Use before committing a theme, plugin, template or block change, or when asked to verify, run or screenshot the site.
---

# Verify a change in the running site

Unit tests and `scripts/check.sh` say the code is consistent. This skill shows the site actually does the new thing. Every step works from a fresh clone, headless, against test data only. Never point it at production or the everyday `ik2org` stack.

## The throwaway stack

`compose.verify.yml` gives the stack its own project name, volumes and port (8090), so it runs beside the everyday stack on 8080 and never touches its database. Start every shell call from the repo root with this line; without it, `docker compose` drives the everyday stack:

```bash
export COMPOSE_PROJECT_NAME=ik2-verify COMPOSE_FILE=docker-compose.yml:.claude/skills/verify/compose.verify.yml
```

## 1. Start it

```bash
open -a OrbStack 2>/dev/null; until docker info >/dev/null 2>&1; do sleep 2; done
[ -f .env ] || cp .env.example .env
docker compose --profile tools run --rm -T composer install --no-interaction
docker compose --profile tools run --rm -T pnpm install --frozen-lockfile
docker compose --profile tools run --rm -T pnpm build
docker compose build --pull     # --pull matters: the Dockerfile rejects a stale PHP base image
docker compose up -d --wait
```

The first build takes about 90 seconds; later runs reuse the cache. Done when `up --wait` reports app and nginx healthy.

## 2. Install WordPress and load test data

```bash
wp() { docker compose exec -T wp-cli wp "$@"; }
wp core install --url=http://localhost:8090 --title=ik2-verify --admin_user=admin --admin_email=admin@example.test --skip-email   # prints a random password; nothing here needs a login
wp theme activate ik2
wp plugin activate ik2
wp ik2 setup                    # pages, permalinks and options the theme expects; must end "0 failed"
wp post generate --count=3 --post_status=publish
```

Then add a fixture shaped like the change: a post with the block you touched, a `lab` entry, a page using the template. `wp post create --post_status=publish --post_title='...' --post_content='<!-- wp:... -->' --porcelain` prints the new ID. Content made here is the only test data you use; never import or copy from production.

## 3. Exercise the change

For each changed part, record what you ran and what came back:

- **The changed part works.** Request the page that renders it and match the markup: `curl -s http://localhost:8090/<slug>/ | rg '<expected markup>'`. For anything visual, take a headless screenshot with the playwright-cli skill (`playwright-cli open http://localhost:8090/<slug>/`, then `playwright-cli screenshot --filename=<scratch dir>/shot.png`) and look at it. Check both colour schemes when styles changed.
- **Something that should fail, fails.** Pick the edge the change guards: a missing page returns 404, a lab tool URL off the lab origin is rejected, a REST route refuses an anonymous write, an empty attribute renders nothing. Show that output too.
- **No new PHP errors.** `docker compose exec -T app sh -c 'tail -n 20 wp-content/debug.log 2>/dev/null'` shows nothing from your change.

The step is done when every changed part has a passing output, a failing-case output, and a clean debug log. Paste those outputs (or the screenshot path) into your report or PR body.

## 4. Tear down

```bash
docker compose down -v          # with the export above, removes only ik2-verify containers and volumes
```

Delete scratch screenshots unless the user asked to keep them.
