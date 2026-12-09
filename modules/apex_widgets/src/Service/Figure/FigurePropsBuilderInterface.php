<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Figure;

use Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem;

/**
 * Shapes a stored figure into the props a component may print.
 *
 * The one place a figure crosses from storage to markup, used by the figure
 * formatter and by the compare paragraph. ApexFigureItem::toProps() returns
 * what is STORED; this returns what is SAFE TO RENDER.
 *
 * @package Drupal\apex_widgets\Service\Figure
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface FigurePropsBuilderInterface {

  /**
   * The render props of one figure.
   *
   * @param \Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem $item
   *   The stored figure.
   *
   * @return array{value: string, prefix: string, unit: string, unit_is_word: bool, label: string, source_url: string, source_date: string, source_date_label: string}
   *   The props. `source_url` is '' unless it passes the URL policy now,
   *   whatever was stored: validation does not run on every save (sync,
   *   migration, programmatic saves). `source_date` stays ISO for the
   *   `datetime` attribute and is '' unless it is a real date;
   *   `source_date_label` is it formatted for the reader.
   */
  public function props(ApexFigureItem $item): array;

}
