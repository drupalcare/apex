<?php

declare(strict_types=1);

namespace Drupal\apex_layout\Service\Layout;

use Drupal\apex_layout\ApexLayoutDefaults;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Provides layout option definitions for APEX theme.
 *
 * @package Drupal\apex_layout\Service\Layout
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class LayoutOptionsProvider implements LayoutOptionsProviderInterface {

  /**
   * Constructs a LayoutOptionsProvider service.
   *
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly TranslationInterface $stringTranslation,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getTwoColumnOptions(): array {
    return [
      'apex-grid-1-1' => (string) $this->stringTranslation->translate('50%, 50%'),
      'apex-grid-2-1' => (string) $this->stringTranslation->translate('67%, 33%'),
      'apex-grid-3-1' => (string) $this->stringTranslation->translate('75%, 25%'),
      'apex-grid-4-1' => (string) $this->stringTranslation->translate('80%, 20%'),
      'apex-grid-1-2' => (string) $this->stringTranslation->translate('33%, 67%'),
      'apex-grid-1-3' => (string) $this->stringTranslation->translate('25%, 75%'),
      'apex-grid-1-4' => (string) $this->stringTranslation->translate('20%, 80%'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getThreeColumnOptions(): array {
    return [
      'apex-grid-1-1-1' => (string) $this->stringTranslation->translate('33.3%, 33.3%, 33.3%'),
      'apex-grid-1-2-1' => (string) $this->stringTranslation->translate('25%, 50%, 25%'),
      'apex-grid-1-3-1' => (string) $this->stringTranslation->translate('20%, 60%, 20%'),
      'apex-grid-1-4-1' => (string) $this->stringTranslation->translate('16.6%, 66.6%, 16.6%'),
      'apex-grid-2-1-1' => (string) $this->stringTranslation->translate('50%, 25%, 25%'),
      'apex-grid-1-1-2' => (string) $this->stringTranslation->translate('25%, 25%, 50%'),
      'apex-grid-3-1-1' => (string) $this->stringTranslation->translate('60%, 20%, 20%'),
      'apex-grid-1-1-3' => (string) $this->stringTranslation->translate('20%, 20%, 60%'),
      'apex-grid-4-1-1' => (string) $this->stringTranslation->translate('66.6%, 16.6%, 16.6%'),
      'apex-grid-1-1-4' => (string) $this->stringTranslation->translate('16.6%, 16.6%, 66.6%'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFourColumnOptions(): array {
    return [
      'apex-grid-1-1-1-1' => (string) $this->stringTranslation->translate('25%, 25%, 25%, 25%'),
      'apex-grid-1-2-2-1' => (string) $this->stringTranslation->translate('16.6%, 33.3%, 33.3%, 16.6%'),
      'apex-grid-2-1-1-2' => (string) $this->stringTranslation->translate('33.3%, 16.6%, 16.6%, 33.3%'),
      'apex-grid-1-2-1-2' => (string) $this->stringTranslation->translate('16.6%, 33.3%, 16.6%, 33.3%'),
      'apex-grid-2-1-1-1' => (string) $this->stringTranslation->translate('40%, 20%, 20%, 20%'),
      'apex-grid-1-1-1-2' => (string) $this->stringTranslation->translate('20%, 20%, 20%, 40%'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getMobileLayoutOptions(): array {
    return [
      'left_main_right' => (string) $this->stringTranslation->translate('Default Layout (Left, Main, Right)'),
      'main_left_right' => (string) $this->stringTranslation->translate('Main Content First, then Left and Right Sidebars'),
      'main_right_left' => (string) $this->stringTranslation->translate('Main Content First, then Right and Left Sidebars'),
      'left_right_main' => (string) $this->stringTranslation->translate('Left Sidebar First, then Right Sidebar and Main Content'),
      'right_left_main' => (string) $this->stringTranslation->translate('Right Sidebar First, then Left Sidebar and Main Content'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultLayout(string $region, int $columnCount): string {
    // Delegated so the static reset handler restores the form's default.
    return ApexLayoutDefaults::layoutFor($region, $columnCount);
  }

  /**
   * {@inheritdoc}
   */
  public function getSmartMainDefault(bool $hasFirstSidebar, bool $hasSecondSidebar): string {
    if (!$hasFirstSidebar && $hasSecondSidebar) {
      // Only right sidebar present, give it less space.
      return 'apex-grid-2-1';
    }

    if ($hasFirstSidebar && !$hasSecondSidebar) {
      // Only left sidebar present, give it less space.
      return 'apex-grid-1-2';
    }

    // Both sidebars present, equal distribution.
    return 'apex-grid-1-1';
  }

}
