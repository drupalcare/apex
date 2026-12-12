# APEX Color Editor

Provides the live region color editor UI for administrators.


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

APEX Color Editor is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `apex:apex_color`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_color_editor
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module builds its config schema in PHP rather than YAML — see `src/Hook/ApexColorEditorConfigSchema.php`, which declares it dynamically. The key count is therefore a runtime fact and is deliberately not restated here.
<!-- /APEX-DERIVED -->


## Usage

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**The editor button is missing, intermittently.** It used to be, and the cause
is worth knowing because the fix reads as a downgrade. The button was
**fetched over HTTP and injected by JavaScript**, copied from a pattern in
another project whose gate genuinely needed the browser. There, only the DOM
could answer whether the feature applied. **Here all three conditions are a
permission, a config flag and the active theme, every one of them known
server-side**, and `preprocessPage()` was already answering them one render
earlier in the same request. So the copy inherited a round trip, a race guard
and a silent failure path and got nothing for them.

It is now rendered by `hook_page_bottom()`, which core prints from
`html.html.twig`, so it reaches every theme without a theme-side edit. **If
the button goes missing again, check the permission and the theme, not the
network tab.**

**The panel's colors do not match what the page shows.** Five defects of
exactly that shape were fixed: the editor's state disagreeing with the page
or with the server. `ColorEditorApiContractTest` and
`ColorEditorAttachmentPipelineTest` pin the contract. Reload before reporting;
if it survives a reload, it is a bug.

**A save appears to do nothing.** The style sheet URL is cache-busted on save
for exactly this reason. If the old colors persist, check that the returned
URL changed rather than clearing your browser cache.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
