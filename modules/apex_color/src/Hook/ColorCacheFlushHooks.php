<?php

declare(strict_types=1);

namespace Drupal\apex_color\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Regenerates the region color stylesheet on cache rebuild.
 *
 * Kept apart from ApexColorHooks, and built with no constructor, the way
 * core's LocaleHooks implements hook_cache_flush(): core invokes this hook
 * with the container from before the rebuild (drupal_flush_all_caches() in
 * core/includes/common.inc). A hook class with injected services can fail to
 * build when services.yml changed since that container was compiled, and the
 * failure would stop the whole rebuild. So the service is looked up here and
 * skipped when it is missing or fails.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorCacheFlushHooks {

  /**
   * Implements hook_cache_flush().
   */
  #[Hook('cache_flush')]
  public function cacheFlush(): void {
    // Static lookups on purpose: see the class docblock.
    // phpcs:disable Apex.Objects.NoStaticServiceCall
    if (!\Drupal::hasService('apex_color.css_generator')) {
      return;
    }
    try {
      \Drupal::service('apex_color.css_generator')->regenerate(TRUE);
    }
    catch (\Exception) {
      // Skip; RegionColorCssService::attach() regenerates on the next request.
    }
    // phpcs:enable Apex.Objects.NoStaticServiceCall
  }

}
