# APEX Copyright

Provides a configurable copyright block with legal links, branding, and
Schema.org support for APEX theme.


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

APEX Copyright is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:filter`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_copyright
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **21 settings** under `block.settings.apex_copyright_block`. The full list with types, labels and defaults is `config/schema/apex_copyright.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**The copyright form will not save.** A particular legal value used to jam it.
If a save fails with no useful message, try clearing the legal-link fields
first to identify which value is responsible, and report it. The URLs and
extra classes are sanitized now, and a value that still blocks the form is a
bug rather than bad input.

**A setting I unchecked comes back when I re-check it.** It should not. Both
feature toggles delete what they gate on submit, so re-enabling starts from
defaults. If old values reappear, that is a regression worth reporting. A
value outliving its own toggle leaves "is it on?" with two disagreeing answers.

**The logo has no alt text and I cannot find the field.** There was once no way
to set it. If the field is still unreachable in your build, report it; an image
with no alt is an accessibility defect, not a cosmetic one.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
