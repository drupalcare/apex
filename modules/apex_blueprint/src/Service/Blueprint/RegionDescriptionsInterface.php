<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Service\Blueprint;

/**
 * Owns the teaching prose for each region: what it is for, and examples.
 *
 * The one home for these strings. Both the admin blueprint
 * (`BlueprintRendererInterface`) and the public blueprint page
 * (`BlueprintModelInterface`) read them here; neither restates them.
 *
 * @package Drupal\apex_blueprint\Service\Blueprint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface RegionDescriptionsInterface {

  /**
   * Gets the purpose and examples of every described region.
   *
   * Keyed by canonical machine name (`apex.regions.yml`), so a region added
   * to the roster appears with no description rather than being omitted.
   *
   * @return array<string, array{purpose: \Drupal\Core\StringTranslation\TranslatableMarkup, examples: \Drupal\Core\StringTranslation\TranslatableMarkup}>
   *   Region machine name => its purpose and examples.
   */
  public function getDescriptions(): array;

}
