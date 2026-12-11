<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Config;

/**
 * Imports this module's optional config on a site that is already installed.
 *
 * New sites get config/optional at install; an existing site gets nothing
 * unless an update imports it. Used by apex_widgets.post_update.php.
 *
 * @package Drupal\apex_widgets\Service\Config
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface OptionalConfigImporterInterface {

  /**
   * Imports one named config item from config/optional if it is missing.
   *
   * @param string $configName
   *   The config name, for example
   *   `paragraphs.paragraphs_type.wg_links_bundle`.
   *
   * @return bool
   *   TRUE when the item was created, FALSE when it already existed or could
   *   not be imported (an unknown name or a non-entity config; logged).
   */
  public function importIfMissing(string $configName): bool;

}
