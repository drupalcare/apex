# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Nineteen runtime commits landed between the alpha tag and
2026-08-23 without being logged; the notable ones are reconstructed here from
the module's own git history._

### Security

- **One of three interpolations had no escape**, while its two neighbors did.
  A lone unescaped sink beside escaped ones is the shape worth remembering —
  `StyleAttributeEscapingContractTest` pins all three now.

### Fixed

- **A request the server never answers no longer locks the Save or Wipe
  button.** Every request chain (state load, CSRF token, save, wipe) now
  aborts after 15 seconds (`FETCH_TIMEOUT_MS`), the button comes back, and the
  toast says the outcome is unknown, because the POST may have been stored.
  The hard-coded `/admin/api/...` fallback URLs are gone: without the
  endpoint from drupalSettings, Save and Wipe show an error instead of posting
  to a path that ignores the base path. Pinned by
  `LiveEditorRequestTimeoutTest` and `FetchCarriesTimeoutDriftTest`.
- **The toggle button is rendered into the page instead of fetched over
  HTTP.** It had been fetched and injected by JavaScript, which added a round
  trip, a race and an invisible failure path, and the button vanished
  intermittently for months. Every condition gating it is known server-side.
- **Five client-side defects where the editor's state disagreed with the page
  or the server.**
- The saved stylesheet's URL is cache-busted, so a save is visible immediately.
- The editor button and toast sit above the preloader overlay rather than
  behind it.
- The panel opens and closes smoothly.
- Inline SVG icons carry the suite's alignment class; several also outranked
  the CSS meant to size them.

### Changed

- **Reset is global only, and it deletes** rather than writing defaults back.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Changed

- **Opening and closing the editor panel is smooth instead of jumpy.** Three separate causes, none of which a longer duration would have helped: (1) the open state carried a `min-width: 400px` that is not part of the transition, so the panel snapped seven eighths of the way open on the first frame and only animated the last 60px, and a 360px phone was forced to render a 400px panel; (2) `height`, `position`, `flex-shrink` and `overflow` all flipped at the same instant the width transition started, so the panel's contents re-wrapped roughly eighteen times during the 0.3s open; (3) the layout swaps the document's scrollbar for an inner one on the preview column, and the new scroller began at zero, so a page scrolled anywhere but the top snapped to the top the moment the panel opened. Opening now changes exactly one property, the contents are laid out at the panel's final width and revealed by the growing clip box, and the scroll offset is carried across the swap in both directions. The panel's open width is now one token, `--apex-live-editor-panel-width`.
- The category swatch colors now come from their owner, `apex_color.fields:category_legend.<key>.color`. They used to be restated in `js/live-editor.js` and again in the style sheet, so the owner's value was loaded on every page and thrown away: editing the YAML moved nothing on screen. `ColorAttributeProvider::getColorGroups()` passes the color through (validated with core's `Color::validateHex()`, since it reaches an inline `background-color`), the JS paints from it, and the style sheet keeps only one neutral default to fall back on.
- `drupal:block` is no longer declared as a dependency. Nothing in the module used it.

### Fixed

- **The toggle button is now rendered into the page instead of fetched over HTTP, which is the second and larger reason it sometimes did not appear.** It was `fetch()`ed from `apex_color.render_button` and appended to `document.body` by JavaScript, and the client read `response.text()` **without checking `response.ok`**, so a 403, a 404 or a 500 all resolved normally, the error page's HTML was treated as button markup, `firstElementChild` was not the button, and nothing was added. No console message, no log entry, no button. Flushing all caches rebuilds the router, which is one window in which that request does not answer with the button; a stale browser-cached response is another. Nothing about the button ever needed a round trip: the gate was already known server-side one render earlier. `hook_page_bottom()` now renders the SDC behind the same gate as the library, and core prints `page_bottom` from `html.html.twig`, so this reaches every vertical with no theme change. Deleted with it: the `apex_color.render_button` route, `RegionColorController::renderButton()`, the `endpoints.button` entry, the client-side race guard against a double append, and the silent `.catch()`.

- **The floating editor button no longer appears on some page loads and not others.** Both the library attachment and the panel-shell preprocess branch on the `administer themes` permission and on `{theme}.settings:color_editor__on`, and neither declared any cacheability. Nothing obliged Dynamic Page Cache to keep an administrator's variation of a page apart from an anonymous one, so whether the editor was in the page depended on who happened to warm that page's render cache; and switching the editor off left pages cached with it still on them. Both hooks now declare `user.permissions` and `theme` contexts and a `config:{theme}.settings` tag, before the early returns so the negative case caches correctly too.
- **A save now actually repaints, instead of possibly serving the browser its cached copy of the old style sheet.** The generated `region-colors.css` has a constant filename, and the save endpoint returned its URL with no cache-busting query string, so every save handed the editor a byte-identical URL for different bytes. The URL now carries core's global asset cache buster, appended exactly as core's own `CssCollectionRenderer` appends it, which also means the href the editor writes into the page matches the one the next page load renders.
- **The editor now works on sites with CSS aggregation on**, that is, on every production site. It locates the persisted `region-colors.css` in order to swap it after a save and remove it after a wipe, and it did so by matching a substring of the stylesheet's `href`. Under aggregation the file's bytes are folded into `css_<hash>.css` and no element on the page carries that name, so the selector matched nothing: **Wipe All appeared to succeed while every wiped color kept painting**, and a color the owner cleared could never be un-painted without a cache rebuild. The sheet is now excluded from aggregation and carries `data-apex-generated="region-colors"`, which is what `js/live-editor.js` matches on. Only local development ran un-aggregated, which is why the feature always looked correct in testing.

### Removed

- **The `use live color editor` permission is gone from `/admin/people/permissions`, and the gate is core's `administer themes` everywhere.** It was declared with `restrict access: true` and read by nothing: all three routes and all three hooks already required `administer themes`, so granting it opened nothing while the permissions page implied a role existed that did not. It was deleted rather than wired up, because wiring it up would have created the delegable role the product deliberately does not have: **applying colors to the site is an advanced operation, and whoever administers, installs or uninstalls the theme is the only one who may recolor it.** No site loses access: an account that could use the editor before still can, since the permission it actually needed never changed. A test now asserts the inverse of the old one: the module declares no permission of its own, and every route requires `administer themes`, so both the dead-permission defect and a route silently moving off core's gate turn it red.

- **The panel's `Reset All` button is gone. Reset is `Wipe All`, and there is only one of it.** Product decision: reset means the site is to have no region colors at all: one confirmation, every region cleared, the generated style sheet deleted rather than rewritten empty, and the panel left open with every field blank so the work can start again. `Reset All` did something quite different: it restored the last-saved baseline in the browser and never contacted the server, and the two sat side by side as unlabeled icons, one destroying saved configuration and one not. Discarding unsaved edits is now what closing the panel does, which is what its confirmation always promised.
- **Three JSON endpoints, with the controller methods behind them: `apex_color.get` (one region's colors), `apex_color.reset` (clear one region) and `apex_color.active_regions`.** No shipped UI could reach any of the three: they were listed in `drupalSettings.apexColor.endpoints` and never called, which left an unexercised config-writing path and two unexercised read paths behind a permission. `RegionColorStateWriter::resetRegion()` and `RegionColorManager::getActiveRegions()` went with them (see `apex_color`'s changelog). The module's HTTP surface is now three endpoints: load all, save, wipe all.
- The `apex_color.render_button` route, `RegionColorController::renderButton()` and the `endpoints.button` entry in `drupalSettings.apexColor`. The button is rendered into the page; nothing fetches it.
- `ApexColorEditorHooks::theme()`, which returned an empty array and existed only to carry a comment.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
