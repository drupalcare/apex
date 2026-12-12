# APEX Width

Provides custom width controls for APEX theme. Configure site-wide,
per-content-type, and per-node width settings with flexible px/rem units.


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

APEX Width is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:node`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_width
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **85 settings** under `apex_apex_width.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_width.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**Site width will not accept a large value.** It should. **Site width is
deliberately unbounded above.** The old 2560 cap was a leftover from a select
list and was already below a 5K display. **Magnitude is not a safety
property**: the floor and the px/rem allowlist are the guards, and a `max` here
must be a real domain limit or `NULL`.

**Two modules validate the same width and disagree.** They did, and the lesson
is the direction: **the module WITHOUT the duplicate was the broken one.** The
obvious reading, that the duplicate is the mistake, was backwards. **Before
deleting a duplicate, check which copy is the working one.**

**Per-node widths do not disappear when I switch the feature off.** That is
deliberate and is the documented exception to the reset rule. Per-node widths
are **editor-entered content**, not configuration, unrecoverable and absent
from any config export, so the toggle **locks instead of deleting**: it stays
disabled while data exists, shows the count, and offers an explicit "clear all"
confirm form. **Everything else in the suite deletes; this one does not, and
that difference is on purpose.**


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
