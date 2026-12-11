<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;

/**
 * Declares apex_widgets to the APEX Feature Registry (rule 25).
 *
 * The parent hardcodes no sub-module names, so the registry is the only way
 * `apex` can learn the widgets are installed.
 *
 * @package Drupal\apex_widgets\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexWidgetsFeatureProvider implements ApexFeatureProviderInterface {

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_widgets';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return 'Widgets';
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return 'Content widgets an editor places on a page: a figure with its '
      . 'source, a before-and-after comparison, a definition list and an '
      . 'on-this-page navigation block.';
  }

  /**
   * {@inheritdoc}
   *
   * Empty and must stay empty: the widgets store their data in fields and
   * block configuration, never in theme settings (precedent:
   * ApexAiBridgeFeatureProvider::getSettingsKeys()).
   */
  public function getSettingsKeys(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   *
   * Pinned to apex_widgets.libraries.yml by
   * ApexWidgetsFeatureProviderTest, so a library cannot be added to one and
   * forgotten in the other.
   */
  public function getLibraries(): array {
    return [
      'apex_widgets/figure',
      'apex_widgets/definition-list',
      'apex_widgets/compare',
      'apex_widgets/on-this-page',
      'apex_widgets/on-this-page-spy',
      'apex_widgets/timeline',
      'apex_widgets/date-status',
      'apex_widgets/menu-pager',
      'apex_widgets/tones',
      'apex_widgets/links',
      'apex_widgets/steps',
      'apex_widgets/tier',
      'apex_widgets/bars',
      'apex_widgets/search',
      'apex_widgets/frame',
      'apex_widgets/date-strip',
      'apex_widgets/quote',
      'apex_widgets/date-tiles',
      'apex_widgets/opening-hours',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getDependencies(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   *
   * The module adds no section to the theme settings form; the weight only
   * places it among "advanced features" when the registry sorts providers.
   */
  public function getFormWeight(): int {
    return 90;
  }

}
