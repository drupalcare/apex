<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Feature;

/**
 * Every APEX module, installed or not, with its declared features.
 *
 * Read from files on every call: the parent's own `apex.features.yml` and
 * each sub-module's `<module>.features.yml` beside its info file. A module
 * is listed when its info file says `package: APEX` (the parent always is).
 * Modules that are not installed are listed too, which the feature registry
 * (\Drupal\apex\Service\Feature\ApexFeatureRegistryInterface) cannot do:
 * their services are not in the container.
 *
 * A module without a manifest is still listed, with no features, so a missing
 * manifest is visible rather than a missing row.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FeatureIndexInterface {

  /**
   * The APEX modules, sorted by human name (the parent first).
   *
   * @return list<\Drupal\apex\Feature\ApexModuleFeatures>
   *   One entry per APEX module in the apex project.
   */
  public function modules(): array;

}
