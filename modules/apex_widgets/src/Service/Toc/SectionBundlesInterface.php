<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Toc;

/**
 * Says which paragraph types carry the section id paragraphs_bundles writes.
 *
 * @package Drupal\apex_widgets\Service\Toc
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SectionBundlesInterface {

  /**
   * Whether paragraphs_bundles writes `pb-<slug>-<id>` on this type.
   *
   * @param string $bundle
   *   The paragraph type machine name.
   *
   * @return bool
   *   TRUE only for a type paragraphs_bundles manages.
   */
  public function writesSectionId(string $bundle): bool;

}
