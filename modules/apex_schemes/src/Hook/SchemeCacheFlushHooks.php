<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Clears scheme caches and rewrites the scheme stylesheets in use.
 *
 * Kept apart from ApexSchemesHooks, and built with no constructor, the way
 * core's LocaleHooks implements hook_cache_flush(): core invokes this hook
 * with the container from before the rebuild (drupal_flush_all_caches() in
 * core/includes/common.inc). A hook class with injected services can fail to
 * build when services.yml changed since that container was compiled, and the
 * failure would stop the whole rebuild. So each service is looked up here and
 * skipped when it is missing.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SchemeCacheFlushHooks {

  /**
   * Implements hook_cache_flush().
   */
  #[Hook('cache_flush')]
  public function cacheFlush(): void {
    // Static lookups on purpose: see the class docblock.
    // phpcs:disable Apex.Objects.NoStaticServiceCall
    if (\Drupal::hasService('cache_tags.invalidator')) {
      \Drupal::service('cache_tags.invalidator')->invalidateTags(['apex_color_schemes']);
    }

    // Scheme style sheets are generated files: a rebuild rewrites the ones in
    // use, which picks up engine code changes the file names cannot see. Only
    // the selections in use, never all 150 (SchemeStylesheetsInterface).
    if (\Drupal::hasService('apex_schemes.stylesheets')) {
      try {
        \Drupal::service('apex_schemes.stylesheets')->usedUris(TRUE);
      }
      catch (\Throwable $e) {
        \Drupal::logger('apex_schemes')->warning(
          'Regenerating scheme stylesheets on cache rebuild failed: @message',
          ['@message' => $e->getMessage()],
        );
      }
    }
    // phpcs:enable Apex.Objects.NoStaticServiceCall
  }

}
