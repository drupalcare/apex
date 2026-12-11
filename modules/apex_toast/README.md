# APEX Toast

Converts Drupal status messages into auto-dismissing toast notifications.
Configurable position, delay, and animation style.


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

APEX Toast is part of the [APEX design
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
drush en apex_toast
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **5 settings** under `apex_apex_toast.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_toast.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

Every toast has three buttons, always on: **copy** (copies the message text,
also over plain http), **move** (switches all toasts between the top and the
bottom of the screen, keeping the side, so a toast never has to cover what the
visitor is reading; the choice is kept for the browser tab) and **close**.
The copy routine and the icons come from the parent module's `apex/clipboard`
library.

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**Toasts dismiss sooner or later than the configured duration.** Check the
clock on the machine you are testing from before checking the setting. **An
hour was once spent here disproving a defect that turned out to be the
tester's own clock**. The timings were correct throughout.

**A report claims a defect in this module.** Two have been filed and **both
were wrong**: one was the clock above, and a later sweep's finding was right
about the symptom for entirely the wrong reason. All five settings work.
**That does not mean a new report is wrong. It means this module's history
makes "verify before believing" cheaper than usual.**

**A toast color falls back to a default you did not set.**
`ToastColorFallbackDriftTest` pins which fallback applies where. If the
computed color is not the one you stored, compare the two rather than
assuming the store failed.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
