<?php

declare(strict_types=1);

namespace Drupal\apex_widgets;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The visible label of each milestone state, the one place it is written.
 *
 * The widget's select and the timeline's printed state both read this, and
 * the keys come from ApexWidgetsDefaults::MILESTONE_STATES, so a state
 * cannot be offered without a label or labeled without being allowed.
 *
 * @package Drupal\apex_widgets
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class MilestoneStates {

  /**
   * Every allowed state with its label, in ApexWidgetsDefaults order.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Label keyed by state.
   */
  public static function options(): array {
    $options = [];
    foreach (ApexWidgetsDefaults::MILESTONE_STATES as $state) {
      $options[$state] = match ($state) {
        'open' => new TranslatableMarkup('Open'),
        'closed' => new TranslatableMarkup('Closed'),
        'done' => new TranslatableMarkup('Done'),
      };
    }
    return $options;
  }

}
