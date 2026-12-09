<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

/**
 * Whether a built pattern tree may be saved.
 *
 * The one difference between the pattern library and an editor's insert:
 * the library renders a tree that must never become rows, the insert hands a
 * tree to the host entity's normal save. One walk builds both.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
enum PatternBuildMode {

  // Library preview: temporary negative ids and isNew() TRUE on every
  // paragraph, refused on save by SampleSaveGuardHooks.
  case Preview;

  // Insert: plain new entities without ids, saved with the host entity.
  case Persist;

}
