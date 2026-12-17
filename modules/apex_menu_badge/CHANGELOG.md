# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- A badged menu item no longer removes the icon spacing of the items inside its dropdown: the two icon-position rules
  now reach only the badged item's own icon (`> * > .apex-menu__icon`), as apex_menu_icon's matching rules already did.
  Before, every submenu heading under a badged item (e.g. "Patterns" with "New") had its icon touching its label.
- A badge keeps its text color when its menu item is hovered or open. Menu and theme hover rules recolored every
  span in the link, the badge too (measured 1.18:1 on the default scheme). Every type and style now sets its text
  color through `--apex-menu-badge-fg`, which menu-badge.css holds in every state; an editor's own text color
  (`text_color`) feeds the same variable, so it still wins and also survives hover.
- A container heading (a menu item with no page, rendered as one button) now has the badge gap between label and
  badge; the per-type gap rules skipped it because it carries the toggler class.

### Changed

- Pixel fields show "px" beside the number instead of in the label.
- The `custom` badge's default colors follow the active color scheme: ground = the region's menu text color, text =
  the region's background (a pair every scheme, including generated ones, holds at AA). The previous grays remain the
  fallback outside an APEX region. Editor-chosen `bg_color` / `text_color` still override them.

_Pre-release alpha. Fourteen runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed (cache)

- **Time-dependent badges now bound the menu's cache max-age.** A manual badge with an expiry date and the automatic New and Updated badges changed with the clock but the cached menu was kept for ever, so an expired badge, or one that was no longer new, stayed until a cache clear. The badge owner now adds the max-age, `config:system.date` and `node:N` tags to a collector the caller passes in. **Contract change:** `MenuBadgeProviderInterface::buildBadge()`, `MenuBadgeManagerInterface::getBadgeData()` and `AutoBadgeServiceInterface::getAutoBadgeForUrl()` / `getAutoBadgeForNode()` take a required `RefinableCacheableDependencyInterface $cacheability` argument. Anonymous pages behind Internal Page Cache are core's limit (see the README).

### Removed

- The empty `hook_page_attachments()` implementation: its body was a comment
  and nothing else. The library is still attached in preprocess.

### Fixed

- **Both settings forms' `#states` named the FORM ID rather than the field, so
  nothing was ever gated.** Every conditional field showed unconditionally, and
  the forms looked as though conditional visibility simply had not been
  configured.
- **Badge expiration was dead. It read a different key than the one stored.**
  A badge with an expiry date never expired.
- **One writer for `$item['badge']`.** Several paths wrote it, so the last one
  to run decided the result.
- The toggle now resets the settings it gates.
- The color path fixed in the twin module (`apex_menu_icon`) is fixed here too,
  with the reason recorded rather than the change copied blindly.

### Changed

- Per-menu opt-in; vestigial field config deleted.
- Defaults are single-sourced with `apex_menu_icon`.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
