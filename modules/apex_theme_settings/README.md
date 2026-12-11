# APEX Theme Settings

Provides theme settings management for APEX Theme and sub-themes.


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

APEX Theme Settings builds the APEX section of the theme settings form at
`/admin/appearance/settings/<theme>` and looks after the stored values. It acts
only for APEX and APEX-based themes
(`ApexThemeSettingsFormAlterHooks::formAlter()`).

It is the coordinator, not the owner of the settings. It builds the
`apex_settings` container, the region accordions and the shared tabs, then
dispatches `ApexThemeSettingsEvents::FORM_ALTER` so each feature module adds
its own section. Each module's keys, schema and defaults stay in that module.

What the module does:

- **Form assembly.** `ThemeSettingsBuilder` builds the base structure. Section
  order comes from the APEX feature registry, not from a list kept here.
- **Normalizing on save.** A submit handler casts keys ending in `_on` to
  booleans and keys ending in `_value` to int or float, so exported config is
  typed (`apex_theme_settings.module`).
- **Cleanup on save.** `SettingsOwnershipValidator` removes `<prefix>__*` keys
  that no enabled module owns. `ThemeSettingsResetService` resets a module's
  keys to their schema defaults when its `<prefix>__on` toggle is saved off.
- **Cleanup on uninstall.** `hook_modules_uninstalled` removes the keys the
  uninstalled modules owned, so re-enabling one starts from defaults.
- **Orphan report.** On cache rebuild the validator logs a warning for each
  unowned key. It does not change config.
- **Theme install.** When `apex_theme` is installed, the module imports the
  theme's `config/install` and `config/optional` records, skipping optional
  records whose dependencies are not met.
- **Writing from code.** `ThemeSettingsWriter` sets any APEX setting from
  Drush, a recipe, a migration or a tool, and returns what was applied and what
  was rejected and why.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `drupal:system`
- `drupal:block`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_theme_settings
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **2 settings** under `apex_theme.settings`. The full list with types, labels and defaults is `config/schema/apex_theme_settings.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage


### Add a section to the form (a sub-module)

Extend `Drupal\apex\EventSubscriber\ApexThemeSettingsSubscriberBase`,
implement `getPriority()` and `buildFormFields()`, and register the class as an
event subscriber. The base class subscribes to `FORM_ALTER` and skips themes
that have no APEX settings. For a new top-level section, call
`$event->registerSection($sectionKey, $moduleName)` so the coordinator can set
its `#weight` from the feature registry.

Do not use `hook_form_system_theme_settings_alter` for this. Declare the keys
in your module's config schema and claim them in its feature provider, or the
ownership validator treats them as orphans.


### Set a setting from code

```php
$result = \Drupal::service('apex_theme_settings.settings_writer')
  ->write(['preloader__on' => TRUE], 'apex_theme');
// $result['applied'] and $result['rejected'] (key => reason).
```

The writer checks that an installed module owns the key and that the value fits
the config schema. It does not check who is calling, so gate the caller.

For end-to-end usage and screenshots see the
[APEX documentation hub](https://apex.flashwebcenter.com).


## Troubleshooting

**A `Hidden` accordion appears in the theme settings form.** It should not, and
the reason is subtler than it looks. `getThemeRegions()` asks core for
`system_region_list($theme, REGIONS_VISIBLE)`, which **reads as though core has
already dropped anything hidden.** It has not: `system.module:321` shows the
exclusion is driven by a `regions_hidden:` key in the theme's info, and
`apex_theme.info.yml` declares no such key. It declares `hidden: 'Hidden'` as
an ordinary region. **So `REGIONS_VISIBLE` returns `hidden`, and this module's
own filter is the only thing removing it.**

**Do not delete that filter as duplication.** Two identifiers sharing the word
"hidden" are not the same mechanism. Deleting it today puts a `Hidden`
accordion in front of every site builder on all thirteen sites.
`ThemeSettingsFormPipelineTest` pins it.

**A fact appears in more places than the finding predicted.** Container
membership was reported as three copies and was **four**. When consolidating an
owner here, count by searching rather than by reading the report.

**The site logo's alt text disappeared.** It used to be filed under a region
that can vanish, so removing the region silently took the alt text with it.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
