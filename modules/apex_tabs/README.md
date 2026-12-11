# APEX Tabs

Configurable visual styles for Drupal local task tabs: pills, underline,
minimal, boxed. Includes color-coded system tabs feature.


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

APEX Tabs is part of the [APEX design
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
drush en apex_tabs
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **3 settings** under `apex_apex_tabs.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_tabs.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A tab style name is accepted in one place and rejected in another.** The tab
vocabulary has one owner now, pinned by `ApexTabsVocabularyDriftTest`. The
module's own tests had asked for that owner **in writing** before it existed,
which is worth noticing: **a test that describes the owner it wants is a design
document, and ignoring it costs the same bug twice.**

**A record says this module passed a tier that was red.** That happened once,
and the lane's auditor found it. If you are relying on a Stage record here,
**the evidence is the command output in it, not the verdict line.**


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
