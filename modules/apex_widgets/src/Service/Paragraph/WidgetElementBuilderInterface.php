<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Service\Paragraph;

use Drupal\paragraphs\ParagraphInterface;

/**
 * Turns a multi-field widget paragraph into its one component element.
 *
 * Used for the paragraph types whose widget spans several fields (spec,
 * compare): one component must see all of them at once, which separate
 * field formatters cannot do.
 *
 * @package Drupal\apex_widgets\Service\Paragraph
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface WidgetElementBuilderInterface {

  /**
   * Builds the component render element for a widget paragraph.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The paragraph, already in the language being rendered.
   *
   * @return array<string, mixed>
   *   A `#type: component` element carrying its cache metadata, or an
   *   element with cache metadata only when there is nothing to show (an
   *   unsupported bundle, no visible rows).
   */
  public function build(ParagraphInterface $paragraph): array;

}
