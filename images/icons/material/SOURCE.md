# Material Symbols source for the APEX suite's shared action icons

License: Apache License 2.0, copyright Google LLC (Material Symbols). The full text is in
`LICENSE-material-symbols.txt` in this folder, copied unchanged from
`themes/apex_theme/images/icons/material/LICENSE-material-symbols.txt` (same package and version).
drupal.org allows these icons as non-code assets distributed in aggregate, with provenance, license and
source documented here (https://www.drupal.org/docs/develop/git/setting-up-git-for-drupal/drupal-git-usage-policies/policy-on-3rd-party-assets-on).

Package: `@material-symbols/svg-400` (outlined), exact version `0.47.6` (the same package and version as
`themes/apex_theme/images/icons/material/SOURCE.md`). Fetched 2026-11-13 from
`https://cdn.jsdelivr.net/npm/@material-symbols/svg-400@0.47.6/outlined/<name>.svg`.

Cleaning (the only changes): the `width="48" height="48"` attributes are removed, and the `viewBox` is
trimmed to the drawing's painted edge (`~/.claude/rules/svg-no-empty-space.md`). The path data is
Google's, unchanged. Never edit by hand; never add an icon from anywhere else.

These files are the ONE copy of each icon in the suite. They are drawn by CSS as
`mask-image: url(...)` painted with `currentColor`:

- `content_copy`, `check`: `css/components/apex-icon-button.css` (library `apex/clipboard`), used by
  apex_share, apex_form (inline messages) and apex_toast.
- `arrow_upward`, `arrow_downward`: apex_toast's move button
  (`modules/apex_toast/css/components/apex-toast.css`).

| name | used for | upstream sha256 | saved sha256 |
|---|---|---|---|
| content_copy | copy button | f5d88bba24bdf6ba7340b342d9c41a084d9a11b272efbd1b2c99b86140009ec3 | 13f3cf3cf4de7ee75460a695df27eba0a955f70e3acdd3e5a9b567266d63c07e |
| check | copied confirmation | 474d3792934bcd04134bb05e5c4ebec752c894e487adb7983d8859c3d9cf0552 | 980df45278d723afe789c0f05a496b8203c0c1caa116b0c69b3461af6756e10c |
| arrow_upward | move toasts to the top | d88cba50ba5970b10a51daef875c1c8fa066c198e235f634f5379b8db8eeb903 | 5579aafe3ff314dcac1bd42ca5026e180deaaa6952e21888036a1ca2ae913a46 |
| arrow_downward | move toasts to the bottom | 37038af301242a4dc180f63f28af878b15b35bb15770e24cbb9534894411dbca | 3105aa0815965023c30c42dc896d3525dba407c4177af45049d8b990f166654f |
