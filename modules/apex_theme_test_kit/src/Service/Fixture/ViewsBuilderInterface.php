<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

/**
 * Creates the views a theme sweep needs.
 *
 * One concern: views. Kept apart from the field fixture because the two fail
 * independently -- a site can have a perfect content type and no views at all.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ViewsBuilderInterface {

  /**
   * Creates the kit's views, skipping any that already exist.
   *
   * @return array{created: list<string>, existing: list<string>, skipped: array<string, string>}
   *   View ids created, already present, and skipped with the reason.
   */
  public function buildViews(): array;

  /**
   * Returns the paths the views are served at.
   *
   * @return array<string, string>
   *   View id keyed to its page path.
   */
  public function paths(): array;

  /**
   * Returns and clears the run log.
   *
   * @return list<string>
   *   One line per action taken or skipped.
   */
  public function takeLog(): array;

}
