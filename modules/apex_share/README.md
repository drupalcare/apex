# APEX Share

Adds social share buttons to node content with configurable platforms, styles,
and accessibility features.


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

APEX Share is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system
providing region-aware tokens, runtime color schemes, accessibility, and
editorial controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `drupal:node`
- `apex:apex`
- `apex:apex_theme_settings`
- `apex:apex_social`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_share
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **23 settings** under `apex_apex_share.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_share.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**The form rejects a value that config accepts.** Four form bounds existed that
**the schema never declared at all**, so the form enforced limits storage knew
nothing about. That is the mirror image of the lockout: instead of the schema
being looser than the form and jamming it, the form was stricter than a schema
that had no opinion. Both bounds have one owner now.

**A style is correct but applies in the wrong place.** One margin fix here
**had to move code rather than change it**: the declaration was right and its
position was wrong. When output looks nearly correct, check *where* the rule is
emitted before editing what it says.

**A share link's color is not the platform's.** Colors route through the
shared `CssColorSanitizer`, and the per-platform knock-out color is a separate
fact from the brand color. If they disagree, that is a bug.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
