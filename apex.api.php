<?php

/**
 * @file
 * Hooks provided by the APEX module.
 */

declare(strict_types=1);

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Declares blocks that do the same job as a core block plugin.
 *
 * When an APEX theme is installed, blocks are copied from the site's previous
 * default theme. A source block whose core plugin is listed here is skipped
 * when the APEX theme already has one of its equivalents.
 *
 * @param array<string, list<string>> $equivalents
 *   Core block plugin ID => plugin IDs that do the same job.
 */
function hook_apex_block_import_equivalents_alter(array &$equivalents): void {
  $equivalents['search_form_block'][] = 'my_module_search_block';
}

/**
 * Adapts a block copied into an APEX theme before it is saved.
 *
 * @param array<string, mixed> $values
 *   The new block's config values; 'region' is the APEX region it lands in.
 */
function hook_apex_block_import_values_alter(array &$values): void {
  if (($values['plugin'] ?? '') === 'my_module_block') {
    $values['settings']['style'] = $values['region'] === 'sidebar_first' ? 'compact' : 'full';
  }
}

/**
 * @} End of "addtogroup hooks".
 */
