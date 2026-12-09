<?php

declare(strict_types=1);

namespace Drupal\apex_breadcrumb\Feature;

use Drupal\apex\Service\Feature\ApexFeatureProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Declares apex_breadcrumb to the APEX Feature Registry.
 *
 * Registers apex_breadcrumb settings keys and libraries with the
 * APEX Feature Registry for runtime sub-module awareness.
 *
 * @package Drupal\apex_breadcrumb\Feature
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexBreadcrumbFeatureProvider implements ApexFeatureProviderInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function getModuleName(): string {
    return 'apex_breadcrumb';
  }

  /**
   * {@inheritdoc}
   */
  public function getLabel(): string {
    return (string) $this->t('Breadcrumb Settings');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return (string) $this->t('Configure breadcrumb display options.');
  }

  /**
   * {@inheritdoc}
   */
  public function getSettingsKeys(): array {
    return [
      'breadcrumb__current_page_on',
      'breadcrumb__parents_on',
      'breadcrumb__scroll_on',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getLibraries(): array {
    // Exactly the libraries apex_breadcrumb.libraries.yml defines; Drupal
    // drops an unresolvable library silently.
    return [
      'apex_breadcrumb/breadcrumb-scroll',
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
   */
  public function getFormWeight(): int {
    return 50;
  }

}
