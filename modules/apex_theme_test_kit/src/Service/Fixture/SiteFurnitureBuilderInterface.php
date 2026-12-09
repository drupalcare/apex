<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

/**
 * Builds the site furniture a theme renders around the content.
 *
 * One concern: the things that are neither fields nor views but that every
 * page carries -- menus, breadcrumbs, comments. They are separate from the
 * content fixture because they fail independently: a site can have perfect
 * nodes and an unstyled three-level menu.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SiteFurnitureBuilderInterface {

  /**
   * The menu the kit owns.
   */
  public const string MENU = 'tk-sweep';

  /**
   * Builds a three-level menu.
   *
   * Three levels, because two is what every theme styles and three reveals
   * whether the submenu rules were written recursively.
   *
   * @return int
   *   The number of links that exist after the run.
   */
  public function buildMenu(): int;

  /**
   * Adds a comment field to the fixture bundle and posts a threaded set.
   *
   * @return array{field: bool, comments: int}
   *   Whether the field exists, and how many comments exist afterwards.
   */
  public function buildComments(): array;

  /**
   * Returns and clears the run log.
   *
   * @return list<string>
   *   One line per action taken or skipped.
   */
  public function takeLog(): array;

}
