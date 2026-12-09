<?php

declare(strict_types=1);

namespace Drupal\apex_region_backgrounds\Service\RegionBackground;

/**
 * Generates the per-region background override CSS file.
 *
 * Writes `public://apex/region-backgrounds.css` through
 * `\Drupal\apex\Service\Css\ApexCssFileManagerInterface`, which owns the
 * filename and busts the cache with core's query string. The file is
 * loaded after `apex_schemes` and `apex_color` CSS, so any variables it
 * emits override the scheme's values via plain source-order cascade.
 *
 * @package Drupal\apex_region_backgrounds\Service
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionBackgroundCssServiceInterface {

  /**
   * Attaches the generated CSS library to a render array.
   *
   * @param array<string, mixed> $attachments
   *   The render array to attach to.
   */
  public function attach(array &$attachments): void;

  /**
   * Regenerates the region backgrounds CSS file.
   *
   * @param bool $skipThemeCheck
   *   When TRUE, bypass the active-theme check. Used from admin /
   *   form contexts where the active theme is the admin theme but
   *   the CSS should be written for the default APEX theme.
   * @param string|null $themeName
   *   The theme to read settings from. NULL means auto-detect.
   *
   * @return bool
   *   TRUE on success, FALSE when nothing was written.
   */
  public function regenerate(
    bool $skipThemeCheck = FALSE,
    ?string $themeName = NULL,
  ): bool;

  /**
   * Deletes the generated CSS file.
   *
   * @return bool
   *   TRUE when deleted or already absent.
   */
  public function delete(): bool;

  /**
   * Returns the registrable stream URI of the generated CSS file.
   *
   * A `public://` URI, not a URL: core resolves it to a URL exactly once,
   * when it renders the asset (see
   * `\Drupal\apex\Service\Css\ApexCssFileManagerInterface`).
   *
   * @return string|null
   *   The stream URI of the current generation, e.g.
   *   'public://apex/region-backgrounds.css', or NULL when the
   *   file has not been written yet.
   */
  public function getCssAssetUri(): ?string;

}
