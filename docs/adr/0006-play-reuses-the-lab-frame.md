# Play entries reuse the lab's frame

The site gets a `/play` section for the games at play.ivankristianto.com. It works like `/lab` (see [ADR 0005](0005-lab-shell-and-separate-instance.md)): a post type here, a page per game at `/play/<slug>/`, and the game itself on its own origin in a sandboxed iframe.

The lab's code now serves both sections. `FRAME_ORIGINS` in `lab.php` maps each post type to the one origin it may frame and to the setting that overrides it locally (`IK2_LAB_ORIGIN`, `IK2_PLAY_ORIGIN`). The `ik2/lab-tool` block, its styles, the resize script, the editor panel and the entry patterns are shared. Play adds only what differs: the post type (`play.php`), the index block with pictures (`ik2/play-archive`) and two templates.

Game entries store their address and starting heights in the same `lab_*` meta keys as lab entries. The keys are registered per post type, so this changes no stored lab data and needs no migration.

## Considered Options

- **A parallel copy of the lab code for games.** The names would match the section, but the origin check, the sandbox flags and the resize rules would exist twice, and a security fix to one could miss the other.
- **Games as lab entries with a kind.** No new post type, but the URLs would be `/lab/<slug>/`, and every place that lists lab entries would have to filter games out.
- **Renaming the shared code to something neutral.** Cleaner names, but the block name is in saved templates and the meta keys are in stored entries, so it would need a migration for no gain a reader can see.

## Consequences

A game page has no "loading" label and no "did not load" note. The lab hides a frame that has not reported its height after eight seconds. A browser can hold back that report until the frame scrolls into view, so on a game page the same rule could hide a game that works. The frame stays at its starting height until a message arrives, so each entry needs starting heights measured from the game.

The resize message is `ik2-play:resize` for games and still `ik2-lab:resize` for tools. Each frame accepts its own section's message only, from its own origin and window.

The page also tells a game which theme to show: `{ type: 'ik2-play:theme', theme: 'light' | 'dark' }`, sent to the play origin when the frame loads and whenever the page's theme changes. A game can't work this out itself, because the header switch pins a theme on the page only. The block sets `data-theme-message` on game frames only, so a lab frame gets no message.

A game's featured image is its tile on `/play/` and its social card, so it has to be 1200 by 630 or larger at the same ratio. The sources for the first four are in `design-system/play-cards/`. They are pictures, so they stay light in dark mode.

Posts have no checklist for games as they do for projects and lab entries. A post links to a game with a normal link. If games collect posts of their own, `entry-links.php` can add the checklist later.
