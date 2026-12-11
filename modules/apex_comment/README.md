# APEX Comment

Provides comment display preprocessing for APEX theme. Controls heading order,
date formatting, visibility of author, date, picture, permalink, and new comment
indicators.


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

APEX Comment is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:comment`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_comment
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **9 settings** under `apex_apex_comment.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_comment.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**Comment dates show "3 hours ago" when I configured a pattern.** This is the
one worth knowing, and it is a **name collision**, not a bug in your format.
`comment__date_format` stores a core `date_format` config-entity id, and you
may create one with any machine name at
`/admin/config/regional/date-time/formats/add`. The module used to match a bare
`'relative'` as a synthetic value: **core ships no `relative` format and
reserves no machine name**, so a site that created its own had it silently
intercepted. Only `apex_relative` is synthetic now, and
`RelativeSentinelDoesNotShadowASiteFormatTest` pins that exactly one id is.

**Why it stayed hidden:** every existing date test passed `'medium'`, so the
collision was unreachable from inside the module's own suite. Stage 1 filed it
as *"a second spelling that nothing offers"* and **declined to call it dead
without a `file:line`**, which was right, because settling it at the source
showed it was worse than dead.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
