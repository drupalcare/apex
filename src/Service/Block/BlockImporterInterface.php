<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Block;

/**
 * Copies another theme's block placements into an APEX theme.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BlockImporterInterface {

  /**
   * Whether blocks should be imported automatically from this theme.
   *
   * @param string $theme
   *   The site's default theme.
   *
   * @return bool
   *   TRUE for an installed contributed or custom theme that is not APEX.
   */
  public function isImportableSource(string $theme): bool;

  /**
   * Whether a theme already received an import.
   *
   * @param string $theme
   *   The APEX theme.
   *
   * @return bool
   *   TRUE when an import into this theme was already recorded.
   */
  public function hasImported(string $theme): bool;

  /**
   * Forgets a theme's import, so a reinstall imports again.
   *
   * @param string $theme
   *   The APEX theme being uninstalled.
   */
  public function forget(string $theme): void;

  /**
   * Copies the source theme's blocks into the target theme.
   *
   * Never throws: a block that cannot be copied is reported and skipped.
   *
   * @param string $sourceTheme
   *   The theme to copy blocks from.
   * @param string $targetTheme
   *   The APEX theme (or sub-theme) to copy blocks into.
   *
   * @return array{copied: list<string>, disabled: list<string>, skipped: list<string>, errors: list<string>, translations: int}
   *   What happened, one human-readable line per block.
   */
  public function import(string $sourceTheme, string $targetTheme): array;

}
