<?php

declare(strict_types=1);

namespace Drupal\apex_theme_settings\Service\Settings;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Builds the title of a top-level settings section.
 *
 * Shared by ThemeSettingsBuilder and RegionFormStructureBuilder.
 * AccordionIconRegistry owns the markup and the icon.
 *
 * @package Drupal\apex_theme_settings\Service\Settings
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class AccordionTitleBuilder implements AccordionTitleBuilderInterface {

  /**
   * {@inheritdoc}
   */
  public function build(
    string|TranslatableMarkup $label,
    string $iconId = '',
  ): MarkupInterface|string {
    return AccordionIconRegistry::buildTitle($label, $iconId);
  }

}
