---
name: verify
description: Verify a change in the running site. Starts a throwaway WordPress stack from this checkout on port 8090, loads test data, exercises the changed part, tries a case that should fail, and shows the output or a screenshot. Use before committing a theme, plugin, template or block change, or when asked to verify, run or screenshot the site.
---

# Verify a change in the running site

Unit tests and `scripts/check.sh` say the code is consistent. This skill shows the site actually does the new thing. Every step works from a fresh clone, headless, against test data only. Never point it at production or the everyday `ik2org` stack.

## The throwaway stack

`compose.verify.yml` gives the stack its own project name, volumes and port (8090), so it runs beside the everyday stack on 8080 and never touches its database. Every command below names the project and files itself. Bash tool calls don't share shell state, so define `vc` at the start of each call, from the repo root:

```bash
vc() { docker compose -p ik2-verify -f docker-compose.yml -f .claude/skills/verify/compose.verify.yml "$@"; }
```

A call that forgot it fails with "command not found" instead of reaching the everyday `ik2org` stack.

## 1. Start it

```bash
open -a OrbStack 2>/dev/null; until docker info >/dev/null 2>&1; do sleep 2; done
[ -f .env ] || cp .env.example .env
vc --profile tools run --rm -T composer install --no-interaction
vc --profile tools run --rm -T pnpm install --frozen-lockfile
vc --profile tools run --rm -T pnpm build
vc build --pull                 # --pull matters: the Dockerfile rejects a stale PHP base image
vc up -d --wait
```

The first build takes about 90 seconds; later runs reuse the cache. Done when `up --wait` reports app and nginx healthy.

## 2. Install WordPress and load test data

```bash
vc exec -T wp-cli wp core install --url=http://localhost:8090 --title=ik2-verify --admin_user=admin --admin_email=admin@example.test --skip-email   # prints a random password; nothing here needs a login
vc exec -T wp-cli wp theme activate ik2
vc exec -T wp-cli wp plugin activate ik2
vc exec -T wp-cli wp ik2 setup  # pages, permalinks and options the theme expects; must end "0 failed"
vc exec -T wp-cli wp post generate --count=3 --post_status=publish
```

Then add a fixture shaped like the change: a post with the block you touched, a `lab` entry, a page using the template. `vc exec -T wp-cli wp post create --post_status=publish --post_title='...' --post_content='<!-- wp:... -->' --porcelain` prints the new ID. Content made here is the only test data you use; never import or copy from production.

## 3. Exercise the change

For each changed part, record what you ran and what came back:

- **The changed part works.** Request the page that renders it and match the markup: `curl -s http://localhost:8090/<slug>/ | rg '<expected markup>'`. For anything visual, take a headless screenshot with the playwright-cli skill (`playwright-cli open http://localhost:8090/<slug>/`, then `playwright-cli screenshot --filename=<scratch dir>/shot.png`) and look at it. Check both colour schemes when styles changed.
- **Something that should fail, fails.** Pick the edge the change guards: a missing page returns 404, a lab tool URL off the lab origin is rejected, a REST route refuses an anonymous write, an empty attribute renders nothing. Show that output too.
- **No new PHP errors.** `vc exec -T app sh -c 'tail -n 20 wp-content/debug.log 2>/dev/null'` shows nothing from your change.

The step is done when every changed part has a passing output, a failing-case output, and a clean debug log. Paste those outputs (or the screenshot path) into your report or PR body.

## 4. Tear down

```bash
docker compose -p ik2-verify -f docker-compose.yml -f .claude/skills/verify/compose.verify.yml down -v
```

Never run `down -v` without `-p ik2-verify`: without it, Compose deletes the everyday `ik2org` stack's volumes, including its local database.

Delete scratch screenshots unless the user asked to keep them.
