<?php

declare(strict_types=1);

namespace Drupal\apex_width\Service\Width;

use Drupal\node\NodeInterface;

/**
 * Resolves the node the current page shows, for the width cascade.
 *
 * One owner for "which node is this page", so the page cap
 * (ApexWidthHooks) and the resolved width (CascadingResolvedWidthProvider)
 * can never disagree about it.
 *
 * @package Drupal\apex_width\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface CurrentNodeResolverInterface {

  /**
   * Gets the node on the current route.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The upcast `node` route parameter, or the node a plain numeric ID
   *   loads to (a route without an entity param converter), or NULL.
   */
  public function getCurrentNode(): ?NodeInterface;

}
