<?php

declare(strict_types=1);

namespace Drupal\apex_color_editor;

/**
 * Canonical owner of the module's single setting.
 *
 * The key is read by the schema hook (`ApexColorEditorConfigSchema`), the
 * checkbox subscriber (`ThemeSettingsSubscriber`), the feature provider and
 * the hooks; a typo in any of them fails silently, so all four read this
 * constant.
 *
 * The remaining copies cannot read PHP: `apex_theme.settings.yml` ships the
 * installed value (a different fact) and is pinned by
 * `ApexThemeFourthCopyDriftTest`.
 */
final class ApexColorEditorDefaults {

  /**
   * The theme-settings key that switches the live editor on.
   */
  public const TOGGLE = 'color_editor__on';

  /**
   * The value assumed when the key has never been written.
   *
   * On: the floating control shows only to users holding `administer themes`,
   * so visitors never see it. Owner decision 2026-10-01.
   */
  public const TOGGLE_DEFAULT = TRUE;

}
