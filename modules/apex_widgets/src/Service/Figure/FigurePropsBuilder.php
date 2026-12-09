<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Figure;

use Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem;
use Drupal\apex_widgets\Service\Date\WidgetDateInterface;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;

/**
 * Re-checks a figure's source at render time and formats its date.
 *
 * Defence at the trust boundary that matters, the `href`: the save-time
 * constraint (wg_figure_source) is skipped by any save that does not call
 * validate(), so the URL policy is applied again here and a failing URL
 * renders no link. The date is checked and shown by WidgetDate.
 *
 * @package Drupal\apex_widgets\Service\Figure
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FigurePropsBuilder implements FigurePropsBuilderInterface {

  /**
   * Constructs the builder.
   *
   * @param \Drupal\apex_widgets\Service\Url\UrlPolicyInterface $urlPolicy
   *   Decides which URLs may be linked to.
   * @param \Drupal\apex_widgets\Service\Date\WidgetDateInterface $widgetDate
   *   Checks and formats the source date.
   */
  public function __construct(
    private readonly UrlPolicyInterface $urlPolicy,
    private readonly WidgetDateInterface $widgetDate,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function props(ApexFigureItem $item): array {
    $props = $item->toProps();

    if ($props['source_url'] !== ''
      && !$this->urlPolicy->isAllowedExternal($props['source_url'])) {
      $props['source_url'] = '';
    }

    $props['source_date_label'] = $this->widgetDate->label($props['source_date']);
    if ($props['source_date_label'] === '') {
      $props['source_date'] = '';
    }

    return $props;
  }

}
