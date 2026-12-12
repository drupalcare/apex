<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Library;

/**
 * Builds the library sample of one registry component.
 *
 * Nothing it builds is saved or submitted: bundle samples are unsaved
 * paragraphs from the sample tree builder, element samples are render arrays
 * that are never part of a real form.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ComponentSampleBuilderInterface {

  /**
   * The most variant samples shown under a component's base sample.
   */
  public const MAX_VARIANTS = 6;

  /**
   * A registry-pattern-shaped description used to check availability.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   *
   * @return array<string, mixed>
   *   A pattern-shaped array: a `tree` for a bundle component and the
   *   `requires.modules` the component names. Pass it to
   *   PatternAvailabilityInterface::check().
   */
  public function availabilityPattern(array $component): array;

  /**
   * Whether this site can show a component, and what to enable when not.
   *
   * Checks the modules and paragraph types the component names and, for a
   * block, SDC or layout, that the plugin exists. A plugin that is missing
   * with all modules enabled gives available FALSE and no module to enable.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   *
   * @return array{available: bool, modules: list<string>, missing_bundles: list<string>, missing_modules: list<string>}
   *   The shape of PatternAvailabilityInterface::check().
   */
  public function availability(array $component): array;

  /**
   * The classes applied to the component's base sample.
   *
   * @param array<string, mixed> $component
   *   A registry component.
   *
   * @return list<string>
   *   The family global class and, for a three-part id, its modifier; or the
   *   component's own `classes` as given.
   */
  public function classes(array $component): array;

  /**
   * The sample of one component, base first, then up to six variants.
   *
   * @param array<string, mixed> $component
   *   A registry component of any source.
   *
   * @return array<string, mixed>|null
   *   A render array with its cache metadata, or NULL when this component has
   *   no sample yet (the library keeps its "Sample coming" card).
   *
   * @throws \InvalidArgumentException
   *   When a bundle sample cannot be built on this site.
   * @throws \Exception
   *   When rendering a sample fails; the library reports it and goes on.
   */
  public function build(array $component): ?array;

}
