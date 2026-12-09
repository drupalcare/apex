<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Availability;

/**
 * Says which module ships a paragraph type.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface BundleModuleResolverInterface {

  /**
   * The module whose shipped config defines a paragraph type.
   *
   * @param string $bundle
   *   The paragraph type id, such as `hero_bundle`.
   *
   * @return string|null
   *   The module machine name, or NULL when no module on this codebase ships
   *   that paragraph type.
   */
  public function moduleFor(string $bundle): ?string;

}
