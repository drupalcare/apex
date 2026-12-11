# APEX Typography

Provides font size controls (global, site name, page title) with px input and
rem output. Integer fields with automatic px to rem conversion via CSS
variables.


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

APEX Typography is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_typography
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **13 settings** under `apex_apex_typography.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_typography.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**Every heading renders at its mobile size on desktop.** This was real and the
cause is worth knowing: **`array_merge` renumbered the breakpoint-scale keys.**
The scale existed, was configured correctly, and was silently discarded because
the merge turned its keys into a fresh 0..n sequence. **`array_merge`
renumbers integer keys. `+` and `array_replace` do not.** If a keyed scale
behaves as though only its first entry exists, look for a merge.

**The page-title size setting does nothing.** It had **never worked**, and the
front page was wrong with **no setting at all** that could explain it, so the
symptom pointed at a control that was not even involved.

**The settings form will not save.** A **step value** was silently bricking it.
A `#step` that does not divide the range makes every value invalid, and the
message does not say so.

**A typography value is accepted that should not be.** Every field has a
server-side bound now; the fluid scale **clamps its own inputs**, and the base
font-size bound has one owner rather than four.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
