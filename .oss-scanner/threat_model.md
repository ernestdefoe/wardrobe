# Threat model: Wardrobe (ernestdefoe/wardrobe)

## What this project does
Wardrobe lets a Flarum 2 forum offer several themes at once and lets each member and guest pick one. Flarum normally compiles every extension's LESS into one forum.css and every extension's JS into one forum.js. Wardrobe compiles those same sources again, once per theme, leaving every other theme (and any extension that depends on one) out, and writes forum-theme-<id>.css and forum-theme-<id>.js to the assets folder (src/ThemeAssets.php, through the core seams in src/CoreAssetSeam.php). On each forum page, src/ApplyTheme.php swaps the shared stylesheet, script and preload for the actor's theme and stamps `<html data-wardrobe-theme>`.

A member's choice is the user preference wardrobeTheme. A guest's choice is the cookie wardrobe_theme, read server-side. Admins pick which installed themes are offered, the default, whether members may choose, and whether plain Flarum is a choice (settings wardrobe.themes, wardrobe.default, wardrobe.allow_user_choice, wardrobe.offer_flarum).

No member or guest text is compiled. Builds use only the forum's own registered sources. Keeping it that way is the point of this model.

## Where untrusted input enters
- The wardrobe_theme cookie, sent by any guest on any forum page. ThemeRegistry::resolve only accepts it if it is exactly one of choices(); anything else falls back to the default.
- The wardrobeTheme preference, written by a member through core's PATCH /api/users/{id} preferences. extend.php registers a transformer (ThemeRegistry::validPreference) that stores '' for anything that is not an offered theme.
- Admin settings saved through core's settings endpoint. wardrobe.themes is JSON; ThemeRegistry::ids() drops any id that is not an enabled extension.
- Extension metadata (titles from composer.json, extension ids, dependency ids). This comes from installed packages and is trusted like any installed code.
- Page requests themselves: a page request rebuilds a stale theme lazily (ThemeAssets::rebuild, under a cache lock, never waiting for it). The AssetsRecompiled event marks every theme stale (src/InvalidateThemeAssets.php) and queues src/WarmThemeAssets.php when a real queue exists.

## Trust boundaries
- Guest and member values only ever select from a list the admin made. They must never reach LESS source, an @import, a file name, a cache key or the HTML unchecked. Today the file name (`forum-theme-` plus the id with non-alphanumerics replaced by "-"), the build lock (wardrobe.build.<id>) and the built mark (wardrobe.built_for.<id>) are only made after compilersFor() checks the id against choices().
- One visitor's choice must never decide what another visitor gets inside Flarum. The built assets are shared per theme, not per visitor, and are keyed only by theme id. A guest who never picks sends no cookie, so their HTML is the same as every other guest's. A full-page cache in front of Flarum must add the cookie to its key; the README says so.
- When the admin turns member choice off, resolve() ignores stored preferences and cookies. That is enforced on the server, not only by hiding the picker.
- Leaving a theme's JS and CSS out of a bundle is not a security boundary. The theme's PHP, API routes and permissions still run for everyone.
- WardrobeServiceProvider replaces core's AssetsRevision with AssetsRevisionWithoutThemes, so theme builds do not change the "site updated, reload" token.
- compat.php adds an autoloader for the old namespace spelling. It only maps ErnestDefoe\Wardrobe\ class names to files under src/.

## Components that matter most / least
- Most: src/ThemeRegistry.php (resolve, validPreference, ids, choices), src/ApplyTheme.php (cookie read, URL swap, payload), src/ThemeAssets.php (file names, cache keys, which sources are replayed, lazy rebuild and lock), src/CoreAssetSeam.php, the preference transformer in extend.php.
- Less: src/InvalidateThemeAssets.php and src/WarmThemeAssets.php (staleness and warm-up), src/AssetsRevisionWithoutThemes.php, the admin settings JS, the forum picker JS (js/src/forum).
- Out of scope: Flarum core's LESS compiler, asset publishing and revision manifest; bugs in the themes themselves; caches and CDNs the forum owner puts in front of Flarum.

## How to exercise it
- `ext-test` runs the integration suite (tests/integration, PHPUnit) offline on SQLite: WardrobeTest, CoreAssetsContractTest and NamespaceCompatTest. There is no unit suite.
- `forum-start` serves a forum with Wardrobe enabled at http://127.0.0.1:8080/ (PHP's built-in server, no proxy). Accounts: admin (administrator), mod (Mods group), alice and bob (members), password "password"; a discussion by alice exists. No network; mail goes to the log.
- With no theme extension installed, Wardrobe leaves the shared assets alone. The tests treat ordinary enabled extensions (flarum-tags, flarum-flags) as "themes" by naming them in wardrobe.themes; do the same in the admin page or settings to exercise builds.
- Try odd wardrobe_theme cookies as a guest (path separators, "..", very long values, ids of enabled but unoffered extensions, the "flarum" id with offer_flarum off). Set preferences as alice through PATCH /api/users/{id} and check what is stored. Look in public/assets for the files written.

## How we rate severity
- Critical: a guest or member gets code execution, or gets their own text into the LESS or JS that is compiled and served to others; a cookie or preference value that writes or overwrites a file outside public/assets, or overwrites forum.js/forum.css; admin takeover.
- High: a guest or member value that reaches a file path, cache key or lock name without the allow-list check (path traversal); one visitor's choice changing the stylesheet or script another visitor gets from Flarum itself (cache poisoning inside Flarum); stored or reflected XSS from the cookie, a preference or the payload Wardrobe adds to the page; a member storing a preference that bypasses the transformer and is then trusted elsewhere.
- Medium: issues that need an admin to act on attacker input in a non-obvious way; serving a theme the admin did not offer, or ignoring "members may not choose"; a guest forcing repeated full recompiles (beyond one per theme per rebuild) from ordinary page requests.
- Low: denial of service that needs an admin (for example offering many themes and rebuilding often), extra disk use from old builds, hardening without a demonstrated exploit.
- Administrators are fully trusted. An admin offering a broken or hostile theme they installed is not a vulnerability.

## Anything to leave alone
- Replaying Assets::$sources and reading the `flarum.extensions['<id>']` line is a deliberate use of core internals, pinned by CoreAssetsContractTest.
- A failed theme build falls back to the shared assets and logs; that is intended.
- Switching theme reloads the page on purpose.
- A shared page cache that ignores the wardrobe_theme cookie is the owner's setup, documented in the README.
