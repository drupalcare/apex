# APEX Block

Provides block title visibility controls for APEX theme, and a CSS classes field
on every block. Configure block titles to be visible, visually hidden (screen
readers only), or completely removed from HTML output, and add your own classes
to any block's wrapper.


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

APEX Block is part of the [APEX design
system](https://www.drupal.org/project/apex), a Drupal 11.3+ design system providing
region-aware tokens, runtime color schemes, accessibility, and editorial
controls.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
- `apex:apex_theme_settings`
- `drupal:block`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_block
```


## Configuration

Most APEX module settings live under the active theme's settings page
(`/admin/appearance/settings/<theme>`). Module-specific configuration UI, when
present, is reachable from the same path or from `/admin/config/apex/*`. See
module source for the full list of theme-settings keys this module owns.

<!-- APEX-DERIVED: settings -->
This module declares **3 settings** under `apex_apex_block.theme_settings`. The full list with types, labels and defaults is `config/schema/apex_block.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->

Each block's own choices (title visibility mode and title tag) are stored on
the block config entity as third-party settings,
`third_party_settings.apex_block.block__title_visibility` and
`third_party_settings.apex_block.block__title_tag`, and so are its CSS
classes, `third_party_settings.apex_block.block__classes`. Uninstalling the
module removes them from every block; the blocks themselves stay.

APEX Theme requires this module, so installing the theme installs it.


## Usage


### CSS classes

Every block form, in every theme, has a **CSS classes** field right under
Title. Type one or more class names separated by spaces, for example
`blog-author card`, and they are added to the block's outer wrapper. Each
name starts with a letter, an underscore or a hyphen and holds only letters,
numbers, hyphens and underscores; anything else is refused with a message
naming it. Extra spaces are removed before saving. An empty field adds no
class and stores nothing: there is no default and no generated class.

The rule for a valid class name belongs to the parent module's
`CssClassValidator`; this module calls it and does not keep its own copy.

See the [APEX documentation hub](https://apex.flashwebcenter.com) for end-to-end
usage, screenshots, and integration examples.


## Troubleshooting

**A block's title visibility offers a mode the page never renders.** The three
APEX modes map onto core's single `label_display` field, and the reverse
mapping used to exist in three places that disagreed about NULL. It has one
owner now, `BlockTitleVisibilityMigrator::visibilityFromLabelDisplay()`, and
`LabelDisplayMappingTest` pins both directions. **If a mode and the rendered
page disagree, check which copy of the mapping the form is reading.**

**A block's title visibility resets after saving something unrelated.** That
was a real defect: saving any block form silently deleted core's
`label_display`. It is fixed, and it is the reason this module has a
Functional test covering the render as well as the form: the mapping can be
correct in isolation while the save path destroys the value it maps.

**There are TWO block forms, not one.** A test or a fix applied to the one in
front of you leaves the other unchecked; that is exactly how the tag select
went unpinned. Check both before concluding a block-form change is covered.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the [APEX](https://www.drupal.org/project/apex) design
system.
