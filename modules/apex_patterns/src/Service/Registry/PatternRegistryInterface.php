<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Registry;

/**
 * Reads the shipped registry of ready-made sections (patterns).
 *
 * One concern: what the registry file says. Whether a pattern can be used on
 * this site is PatternAvailabilityInterface's; how it is drawn is
 * WireframeBuilderInterface's.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternRegistryInterface {

  /**
   * The cache tag every registry-derived cache item and page carries.
   */
  public const CACHE_TAG = 'apex_patterns:registry';

  /**
   * The registry's own facts: name, version, status, updated.
   *
   * @return array<string, string>
   *   The meta block.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function meta(): array;

  /**
   * The naming and class conventions the registry follows.
   *
   * @return array<string, mixed>
   *   The conventions block.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function conventions(): array;

  /**
   * Every family, in registry order, keyed by family id.
   *
   * @return array<string, array<string, mixed>>
   *   The families.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function families(): array;

  /**
   * Every pattern, in registry order, keyed by pattern id.
   *
   * @return array<string, array<string, mixed>>
   *   The patterns.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function patterns(): array;

  /**
   * One pattern.
   *
   * @param string $id
   *   The pattern id, such as `pbp.hero.photo`.
   *
   * @return array<string, mixed>|null
   *   The pattern, or NULL when the id is not in the registry.
   */
  public function pattern(string $id): ?array;

  /**
   * The patterns of one family, in registry order.
   *
   * @param string $familyId
   *   The family id, such as `hero`.
   *
   * @return array<string, array<string, mixed>>
   *   The patterns keyed by id; empty for an unknown family.
   */
  public function patternsOfFamily(string $familyId): array;

  /**
   * Every grid shape, in registry order.
   *
   * @return array<string, array<string, mixed>>
   *   The shapes keyed by shape id.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function shapes(): array;

  /**
   * The library page's groups, ordered by their `order`, keyed by group id.
   *
   * @return array<string, array<string, mixed>>
   *   The groups, each with its `items` (pattern or component ids).
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function libraryGroups(): array;

  /**
   * Every component (a piece that is not a section), keyed by id.
   *
   * @return array<string, array<string, mixed>>
   *   The components, in registry order.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function components(): array;

  /**
   * Readable names of the variant and state slugs, keyed by slug.
   *
   * @return array<string, string>
   *   English source strings; translate them before display.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function labels(): array;

  /**
   * One component.
   *
   * @param string $id
   *   The component id, such as `pbp.button.primary`.
   *
   * @return array<string, mixed>|null
   *   The component, or NULL when the id is not in the registry.
   */
  public function component(string $id): ?array;

  /**
   * Every foundation (a family of design tokens), keyed by id.
   *
   * @return array<string, array<string, mixed>>
   *   The foundations, in registry order.
   *
   * @throws \RuntimeException
   *   When the registry file is missing or invalid.
   */
  public function foundations(): array;

  /**
   * One foundation.
   *
   * @param string $id
   *   The foundation id, such as `pbp.foundation.radius`.
   *
   * @return array<string, mixed>|null
   *   The foundation, or NULL when the id is not in the registry.
   */
  public function foundation(string $id): ?array;

}
