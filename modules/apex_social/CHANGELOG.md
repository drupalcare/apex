# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Logo-only artwork (`icon_glyph` in `config/platforms.yml`) for the Solid and Outline fills. The tile or ring is
  already the shape, so it now holds each brand's logo alone instead of a second disc; Fill style "None" keeps the
  disc. There is no separate setting: the fill decides (`ApexSocialDefaults::FILL_ARTWORK`). Brand logos from Simple
  Icons (https://simpleicons.org, CC0-1.0); email from Google Material Symbols (Apache-2.0).

### Changed

- `PlatformRegistryInterface::getIcon()` takes an optional second argument, `$fill` (default `'none'`), which picks
  the artwork. Code that implements this interface itself must add the parameter.
- Solid fill: the icon inside the tile is 55% of it (was 80%), as the logo alone needs room around it.

_Pre-release alpha. Eleven runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Removed

- The empty `hook_page_attachments()` implementation: its body was a comment
  and nothing else. The block's own build still attaches the feature
  libraries it needs (`SocialIconsBlock::build()`, `$featureLibraries`).

### Security

- **A stored per-link color injected TWO CSS declarations into the `style`
  attribute.** A single value was escaping its own declaration and adding
  another.
- The block's **URL validator was rewritten onto core's**, rather than a
  hand-rolled check.

### Fixed

- **Switching off Custom color mode now DELETES the color it gated**, so
  re-enabling starts from the brand color rather than silently restoring an
  old override.
- **One `mailto:` prefix, not two.**
- **Add Link validates its URL and fills an empty row** instead of accepting
  and discarding.
- Inline SVG icons carry the suite's alignment class.

### Changed

- **One owner for the social brand colors.**
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
