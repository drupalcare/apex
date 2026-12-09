<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

/**
 * Generates the fixture content a theme sweep renders.
 *
 * One concern: creating nodes. The structure they live in belongs to
 * FixtureBuilderInterface, and reporting belongs to the caller.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ContentBuilderInterface {

  /**
   * Creates the fixture nodes, skipping any that already exist.
   *
   * Idempotent: nodes are matched by title, so a second run adds nothing.
   *
   * @return array{created: list<string>, existing: list<string>}
   *   Titles created, and titles that were already present.
   */
  public function buildNodes(): array;

  /**
   * Returns and clears the run log.
   *
   * @return list<string>
   *   One line per action taken or skipped.
   */
  public function takeLog(): array;

}
