<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

/**
 * Builds the library sample of a foundation: a family of design tokens.
 *
 * One concern: turning a registry foundation into its token names and a
 * render array that shows each token. Which foundations exist is the
 * registry's; whether the page may be seen is the controller's.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FoundationSampleBuilderInterface {

  /**
   * The custom property names of a foundation, in display order.
   *
   * A css foundation lists its own names; the others derive them from their
   * owner (the regions file, the palette roles, the fluid scale constants).
   *
   * @param array<string, mixed> $foundation
   *   A registry foundation.
   *
   * @return list<string>
   *   Names such as `--apex-radius-md`.
   *
   * @throws \InvalidArgumentException
   *   When a name is not a valid `--apex-*` or `--r-*` custom property.
   */
  public function tokenNames(array $foundation): array;

  /**
   * Whether this site can show a foundation, and what is missing.
   *
   * @param array<string, mixed> $foundation
   *   A registry foundation.
   *
   * @return array{available: bool, missing_modules: list<string>, missing_bundles: list<string>}
   *   The same shape as the section availability.
   */
  public function availability(array $foundation): array;

  /**
   * The sample of a foundation as a render array.
   *
   * @param array<string, mixed> $foundation
   *   A registry foundation.
   * @param string|null $region
   *   The region a contrast foundation measures; NULL means `content`. Other
   *   foundations ignore it.
   *
   * @return array<string, mixed>
   *   A render array of apex_patterns_foundation.
   *
   * @throws \InvalidArgumentException
   *   When a name is not a valid custom property.
   * @throws \Exception
   *   When rendering a sample fails; the library reports it and goes on.
   */
  public function build(array $foundation, ?string $region = NULL): array;

}
