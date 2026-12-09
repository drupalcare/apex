# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

_Pre-release alpha. Notable changes since the alpha tag are listed here as work proceeds toward 1.0.0 final._

Everything below came out of the module's Stage 1 walk (2026-08-12 → 2026-08-13),
which **cleared** it. Record: `stage1/apex_back_to_top.md`.

**The three entries dated 2026-08-22 were added by the Stage 3 pilot**, which
compared this file against the module's own git history and found three commits
that shipped runtime code after the newest entry. Record:
`stage3/apex_back_to_top.md`.

### Fixed

- **The scroll progress ring has smooth edges.** It was a scaled SVG stroke,
  which rendered as a jagged hairline against the border. It is now a CSS border
  at the configured thickness, and it fills clockwise from the top. (2026-12-08)
- **The button returns when the window widens.** With *Hide below viewport width*
  set, a page loaded on a narrow screen never showed the button after widening.
  (2026-12-08)
- **The button stays clear of the admin sidebar.** In the bottom left position it
  was hidden behind it for signed-in users. (2026-12-08)
- **The outline style keeps its icon visible.** The button is see-through with a
  tint of its background color instead of fully transparent. (2026-12-08)
- **Icons in the button carry the shared alignment class.** An inline `<svg>`
  inherits the line box of the text beside it, so without `apex-icon` it sits
  fractionally off the baseline wherever it appears. The button's arrow now
  feeds `apex_theme`'s `.apex-icon`; the progress ring is deliberately excluded,
  because it is positioned `inset: 0` at 100% and fills the button rather than
  sitting in a line of text. (2026-08-22, `5356fb671`)
- **The Views-context responsive flag reaches the template.** A preprocess hook
  passed the wrong context, so the *Responsive horizontal scroll* setting could
  not affect a Views table. (2026-08-22, `674bdde8a`)

### Changed

- **New look.** The border and the progress ring share one line, the button has
  a soft shadow and lifts on hover, and the three icons are redrawn so they look
  different from each other. All settings are unchanged. (2026-12-08)
- **One set of defaults.** The module's defaults now match the ones `apex_theme`
  ships: a dark button with a blue ring. A theme with no saved settings changes
  from the white button to the dark one. (2026-12-08)
- **The progress ring is on by default.** `BackToTopDefaults::PROGRESS_ON` is
  now `TRUE` (schema `default_value` and the SDC `progress_on` prop agree), and
  the decision service and the settings form fall back to it when
  `back_to_top__progress_on` is not stored, instead of reading an absent key as
  off. A sub-theme that ships no value now gets the ring; a stored `false` still
  turns it off. Pinned by `BackToTopDecisionProgressDefaultTest`. (2026-10-12)
- **The four keyword vocabularies had four separate statements and nothing
  compared them.** They now derive from `BackToTopDefaults`, so a keyword added
  in one place cannot go missing from the other three. Behavior is unchanged —
  this is a one-owner refactor, listed because it altered shipped code.
  (2026-08-22, `e72ef1872`)

- **The scroll threshold now controls when the button appears. It never had.**
  `overflow: clip` on the zero-height sentinel wrapper collapsed the observed
  sentinel's IntersectionObserver rect to zero height, so the button appeared at
  roughly 54px of scroll whatever the setting said. Measured 54 for a stored
  800 and 55 for a stored 200. The sentinel is absolutely positioned inside a
  non-clipping wrapper now; the same measurement gives 854 and 254. Sites that
  set this and saw no effect were not imagining it. (`3511ebc1d`)
- **Color settings are validated server-side.** `#12345` used to save, report
  *"The configuration options have been saved."*, store a schema-invalid value
  and render as `#ffffff`, and the site owner was told "saved" and silently got the
  default. (`b58828a40`)
- **The theme-settings form submits again when a numeric value is out of
  range.** Every bound was stated three times and the three disagreed on six of
  nine keys, so a schema-legal `button_size: 120` made the whole
  `system-theme-settings` form fail validation: **every** APEX module's tab,
  with no error shown. `BackToTopDefaults::BOUNDS` is the single owner now, and
  the form, the render clamp and the help text all read it. (`56b940311`)
- The two progress-ring controls are hidden by `#states` when the progress ring
  is switched off. (`b58828a40`)
- Dropped `core/dom-ready` from the component's library list. No such library
  exists in Drupal core, so core was silently discarding it. (`b181b7e3f`)

### Changed

- **The theme now owns every default; the module writes only what the site owner
  actually changed.** Six inline `var(--apex-back-to-top-size, 46px)` fallbacks
  are gone from `button.css`, and an unset setting is now *omitted* rather than
  re-stated as a constant, so `apex_theme`'s declaration applies. One value, one
  owner. (`70726931d`)

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.

## [1.0.0-alpha1] — 2026-04-27

Initial public alpha. Tagged for v1.0 production-readiness gate (Phase 0 of the APEX v1.0 launch plan).

### Added

- Module shipped as part of the APEX v1.0 alpha. Feature set, services, and integration points captured in the module's `README.md`.

### Notes

- Phase 0 work toward production-readiness (tests, full PHPDoc, security audit, performance audit, docs polish) tracked in the project's v1-readiness workstream.
