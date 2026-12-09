<?php

declare(strict_types=1);

namespace Drupal\apex\Feature;

/**
 * One feature of an APEX module, as its features manifest declares it.
 *
 * A feature is one thing a site builder gets: a setting to switch, a block to
 * place, a page to open. It is written by a person in the module's
 * `<module>.features.yml`; nothing here invents one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFeature {

  /**
   * Constructs an ApexFeature.
   *
   * @param string $id
   *   The machine id, unique in its manifest.
   * @param string $label
   *   The human name, in English (translated where it is shown).
   * @param string $description
   *   One sentence: what a site builder gets.
   * @param list<string> $settings
   *   The keys of the module's feature provider this feature switches.
   */
  public function __construct(
    public readonly string $id,
    public readonly string $label,
    public readonly string $description,
    public readonly array $settings = [],
  ) {}

}
