<?php

declare(strict_types=1);

namespace Drupal\apex_color\Service\Color;

/**
 * Interface for region color CSS generation service.
 *
 * Generates, manages and attaches region-specific CSS custom properties.
 *
 * @package Drupal\apex_color\Service\Color
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionColorCssServiceInterface {

  /**
   * Attaches the region colors CSS library to page attachments.
   *
   * @param array<string, mixed> &$attachments
   *   The page attachments array to modify.
   */
  public function attach(array &$attachments): void;

  /**
   * Regenerates the region colors CSS file.
   *
   * Validates that the resolved theme name is APEX-based before generating.
   * If no colors are configured, returns FALSE without deleting the existing
   * file. File deletion is only performed by the explicit delete() method.
   *
   * @param bool $skipThemeCheck
   *   If TRUE, skip the active-theme APEX check (the theme name itself
   *   is still validated as APEX-based).
   * @param string|null $themeName
   *   The theme name to use for settings. If NULL, uses the active theme
   *   only when it is APEX-based. Non-APEX theme names are rejected.
   *
   * @return bool
   *   TRUE if regeneration succeeded, FALSE otherwise.
   */
  public function regenerate(bool $skipThemeCheck = FALSE, ?string $themeName = NULL): bool;

  /**
   * Deletes the region colors CSS file.
   *
   * @return bool
   *   TRUE if deletion succeeded or file didn't exist, FALSE on error.
   */
  public function delete(): bool;

  /**
   * Returns the registrable stream URI of the generated CSS file.
   *
   * A `public://` URI, not a URL: core resolves it to a URL once when it
   * renders the asset. See
   * `\Drupal\apex\Service\Css\ApexCssFileManagerInterface`.
   *
   * @return string|null
   *   The stream URI of the file, or NULL if it doesn't exist.
   */
  public function getCssAssetUri(): ?string;

}
