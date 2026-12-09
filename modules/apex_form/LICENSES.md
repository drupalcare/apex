# Third-party files bundled by `apex_form`

**Everything in `apex_form` is GPL-2.0-or-later except the files listed here.**
They are redistributed under their own license, and the license text ships
beside them. This file is the index; the license files are the licenses.

| Files | License | License file | Source |
|---|---|---|---|
| `tests/themes/apex_form_icon_base_test/wysiwyg-icons/*.svg`, the 24 Material Symbols among them (Outlined, weight 400; test fixtures only) | Apache-2.0 | [`LICENSE-APACHE.txt`](tests/themes/apex_form_icon_base_test/wysiwyg-icons/LICENSE-APACHE.txt) | [Material Symbols](https://fonts.google.com/icons), [upstream repository](https://github.com/google/material-design-icons) |

**What was changed.** Each SVG was cleaned per APEX rule 39 (width and height
removed; `fill="currentColor"`, `class="apex-wysiwyg-icon"`,
`aria-hidden="true"` and `focusable="false"` added); the path data is
upstream's, unchanged. Upstream ships no NOTICE file (checked 2026-10-07), so
Apache-2.0 section 4(d) adds nothing to carry.

The icons offered on a site ship with apex_theme, in
`themes/apex_theme/wysiwyg-icons/`, with their own license file.
