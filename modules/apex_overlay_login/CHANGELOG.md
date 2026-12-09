# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Ten runtime commits landed between the alpha tag and
2026-08-23 without being logged._

### Fixed

- **Thirteen settings, none inert, and four defects underneath them.** This
  module is the counter-example to the suite's usual pattern: every control
  worked, and the bugs were in what they did rather than whether they did
  anything.
- **Trigger Text is applied on the client, where the link actually is.**
- **The Trigger Text toggle resets the text it gates.**

### Changed

- **One owner for every bound, including the validation message.** The message
  now derives its numbers from the same constants the validation uses, so a
  bound and the sentence describing it cannot disagree.
- Relicensed **MIT to GPL-2.0-or-later** with the rest of the free APEX suite.

### Fixed

- **The backdrop fade ignored `prefers-reduced-motion`.** `overlay-login.css`
  named only the popover and its panel in the reduced-motion block, and
  `::backdrop` is a pseudo-element that `transition: none` on the popover never
  reaches. It is named explicitly now. The omission had been masked while the
  block sat at its default, because the backdrop's duration reads a theme token
  that apex_theme itself zeroes under that media query, but the block wrote its
  own value inline on the dialog, which outranks a media-queried token, so any
  site that had changed Animation Duration faded regardless of the preference.
- **A default Animation Duration is no longer sent to the browser at all.**
  `OverlayLoginBlock::build()` emitted the value unconditionally and the JS wrote
  it inline, which made `overlay-login.css`'s own default —
  `var(--apex-duration-slow)`, unreachable on every install. A value left at its
  default is omitted now, so the stylesheet's declaration is the fallback
  (CLAUDE.md rule 34, clause 2). A changed value is still sent.
- **An out-of-range backdrop opacity reached CSS.** `blockValidate()` bounded it
  to 0-100 and was the only layer that did, so a config import, which never
  reaches the block form, could store `overlay_opacity: 500` and render
  `rgba(0, 0, 0, 5.00)`, an alpha only the browser was clamping.
  `hexToRgba()` clamps it.
- **The mobile padding override never applied.** It was written as
  `.apex-overlay-login` (0,1,0) against a base rule of
  `.apex-overlay-login[popover]` (0,2,0) and lost on specificity. Measured at a
  606px viewport with the query matching: 80px rendered where 32px was asked for.

### Changed

- `apex_overlay_login.schema.yml` now declares the same bounds the block form
  does: `Range` on the four numbers, and core's own `color_hex` type for the
  color rather than a hand-rolled pattern (rule 26). A drift test compares the
  schema's numbers against `blockForm()`'s so the two cannot separate. Note that
  config `constraints` are enforced by code that calls `validate()`, not by a
  plain `config:import`; the render-side clamp is what holds regardless.

### Removed

- A `#overlay-login-live-region` CSS block that re-implemented core's
  `visually-hidden` utility *and* named an id that never exists. The element
  the JS creates is `apex-overlay-login-live-region`.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
