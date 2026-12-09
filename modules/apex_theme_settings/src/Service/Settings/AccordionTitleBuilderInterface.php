<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Builds the title of a top-level settings section.
 *
 * AccordionIconRegistry owns the markup and the icon; this service is the
 * injectable seam the form builders depend on.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface AccordionTitleBuilderInterface {

  /**
   * Builds a section title: the icon tile, then the label.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The region or section label. Comes from region data, so it is already
   *   translated or is a plain machine-supplied string.
   * @param string $iconId
   *   The section key whose icon is shown. Empty means no icon.
   *
   * @return \Drupal\Component\Render\MarkupInterface|string
   *   Safe markup for the title.
   */
  public function build(
    string|TranslatableMarkup $label,
    string $iconId = '',
  ): MarkupInterface|string;

}
