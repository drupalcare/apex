<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Availability;

/**
 * Says whether a ready-made section can be used on this site.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternAvailabilityInterface {

  /**
   * Every paragraph type a pattern's tree uses, once each, in tree order.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return list<string>
   *   The paragraph type ids.
   */
  public function bundlesOf(array $pattern): array;

  /**
   * Whether the site has everything the pattern needs.
   *
   * A pattern is available when every paragraph type in its tree exists on the
   * site and every module its `requires.modules` names is enabled.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return array{available: bool, modules: list<string>, missing_bundles: list<string>, missing_modules: list<string>}
   *   `modules` is every module the pattern needs (the owner of each
   *   paragraph type plus `requires.modules`); `missing_bundles` the paragraph
   *   types the site lacks; `missing_modules` the modules to enable to get
   *   them (a paragraph type no module on the codebase ships is listed in
   *   `missing_bundles` only).
   */
  public function check(array $pattern): array;

  /**
   * Whether the pattern is left out of the library and the book.
   *
   * A pattern that names a module in `requires.modules` depends on a module
   * apex_patterns does not require (the price tiers need apex_widgets). Until
   * that module is enabled the pattern is not listed at all, so a site that
   * runs apex_patterns alone never sees it. Other unavailable patterns stay
   * listed and say what to enable.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   */
  public function hidden(array $pattern): bool;

  /**
   * The cache tags an availability answer depends on.
   *
   * @return list<string>
   *   The paragraph type list tag (a type added or removed) and the enabled
   *   modules tag (a required module switched on or off).
   */
  public function cacheTags(): array;

}
